<?php
/**
 * The signup endpoint: admin-post.php?action=perfbis_signup (SPEC F3, §6, §9).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Form;

use Performant\BackInStock\Settings;
use Performant\BackInStock\Signups;
use WC_Product;

/**
 * Runs the checks in order, stores at most one row, and redirects back with a result code only.
 * The address is never put in the URL, a cookie or a log.
 */
final class Handler {

	const ACTION = 'perfbis_signup';

	/**
	 * Hook the endpoint for guests and logged-in users.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Text for a result code.
	 *
	 * @param string $code One of thanks, invalid, not_sold_out, limit, retry.
	 */
	public static function message( string $code ): string {
		switch ( $code ) {
			case 'thanks':
				return __( 'Thank you. We will email you once when it is back.', 'performant-back-in-stock' );
			case 'invalid':
				return __( 'Please enter a valid email address.', 'performant-back-in-stock' );
			case 'not_sold_out':
				return __( 'This product is not sold out.', 'performant-back-in-stock' );
			case 'limit':
				return __( "We can't take more requests for this right now.", 'performant-back-in-stock' );
			case 'retry':
				return __( 'Please try again.', 'performant-back-in-stock' );
		}
		return '';
	}

	/**
	 * Handle the POST, then redirect.
	 */
	public static function handle(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html( self::message( 'not_sold_out' ) ), '', array( 'response' => 405 ) );
		}

		// No nonce on purpose: a cached page would hold a stale one; the signed field replaces it (SPEC §9).
		$post       = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$product_id = isset( $post['perfbis_product'] ) && is_scalar( $post['perfbis_product'] ) ? absint( $post['perfbis_product'] ) : 0;
		$product    = $product_id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
		if ( ! $product instanceof WC_Product ) {
			wp_die( esc_html( self::message( 'not_sold_out' ) ), '', array( 'response' => 400 ) );
		}
		$parent_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		$group_id  = self::group_id( $post, $product_id );
		$url       = get_permalink( $group_id > 0 ? $group_id : $parent_id );
		$url       = $url ? $url : home_url( '/' );

		self::redirect( $url, self::code( $post, $product_id, $parent_id ) );
	}

	/**
	 * The grouped product's ID when the post names a published group that holds this child, else 0.
	 * It only chooses the page the shopper returns to; it is not signed.
	 *
	 * @param array<string, mixed> $post       Posted values.
	 * @param int                  $product_id Posted child ID.
	 */
	private static function group_id( array $post, int $product_id ): int {
		$group_id = isset( $post['perfbis_group'] ) && is_scalar( $post['perfbis_group'] ) ? absint( $post['perfbis_group'] ) : 0;
		if ( $group_id <= 0 || 'publish' !== get_post_status( $group_id ) ) {
			return 0;
		}
		$group = function_exists( 'wc_get_product' ) ? wc_get_product( $group_id ) : false;
		return $group instanceof WC_Product && $group->is_type( 'grouped' ) && in_array( $product_id, $group->get_children(), true ) ? $group_id : 0;
	}

	/**
	 * The checks, first "no" wins; stores the row on success.
	 *
	 * @param array<string, mixed> $post       Posted values.
	 * @param int                  $product_id Product or variation ID.
	 * @param int                  $parent_id  Product ID.
	 * @return string Result code.
	 */
	private static function code( array $post, int $product_id, int $parent_id ): string {
		if ( Guard::is_bot( $post ) ) {
			return 'thanks';
		}
		$sig = isset( $post['perfbis_sig'] ) && is_string( $post['perfbis_sig'] ) ? $post['perfbis_sig'] : '';
		if ( ! Guard::signature_ok( $product_id, $sig ) ) {
			return 'retry';
		}
		if ( null === Guard::offerable( $product_id ) ) {
			return 'not_sold_out';
		}
		$raw   = isset( $post['perfbis_email'] ) && is_string( $post['perfbis_email'] ) ? $post['perfbis_email'] : '';
		$typed = trim( wp_unslash( $raw ) );
		$email = sanitize_email( $typed );
		// sanitize_email() silently drops non-ASCII characters; refuse rather than store a different address.
		if ( '' === $email || $email !== $typed || strlen( $email ) > 190 || ! is_email( $email ) ) {
			return 'invalid';
		}
		$counts = Signups::guard_counts( $product_id, Signups::email_key( $email ) );
		if ( $counts['exists'] ) {
			return 'thanks';
		}
		if ( ! Guard::within_limits( $counts, Guard::hour_count() ) ) {
			return 'limit';
		}
		if ( Signups::add( $product_id, $parent_id, $email, Settings::consent_version() ) ) {
			Guard::count_signup();
			/**
			 * Fires after a new signup is stored. Carries no address.
			 *
			 * @param int $product_id Product or variation ID.
			 * @param int $parent_id  Product ID.
			 */
			do_action( 'perfbis_signup_added', $product_id, $parent_id );
		}
		return 'thanks';
	}

	/**
	 * Send the shopper back to the product with the code only.
	 *
	 * @param string $url  Product permalink.
	 * @param string $code Result code.
	 */
	private static function redirect( string $url, string $code ): void {
		wp_safe_redirect( add_query_arg( 'perfbis', $code, $url ) . '#perfbis-form', 303 );
		exit;
	}
}
