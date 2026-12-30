<?php
/**
 * The form on a sold-out simple product, in classic templates (SPEC F1, §6 rules 4, 5 and 10, §10).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Form;

use Performant\BackInStock\Admin\Arrival;
use Performant\BackInStock\Settings;
use WC_Customer;
use WC_Product;
use WC_Product_Variation;

/**
 * Prints one form, its inline CSS and the handler's result message under the stock line.
 * No script, no stylesheet file, no query of ours: settings are autoloaded and the product is loaded.
 */
final class Renderer {

	const CODES = array( 'thanks', 'invalid', 'not_sold_out', 'limit', 'retry' );

	const CSS = '.perfbis-form{margin:1em 0}'
		. '.perfbis-form label{display:block;margin-bottom:.25em}'
		. '.perfbis-form input[type=email]{width:100%;max-width:24em;box-sizing:border-box}'
		. '.perfbis-consent{font-size:.875em;margin:.5em 0}'
		. '.perfbis-message{margin:1em 0;font-weight:600}'
		. '.perfbis-grouped fieldset{border:0;margin:0;padding:0}'
		. '.perfbis-hp{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);clip-path:inset(50%);white-space:nowrap;margin:-1px;padding:0;border:0}';

	/**
	 * Whether the inline CSS was printed on this page.
	 *
	 * @var bool
	 */
	private static bool $css_printed = false;

	/**
	 * Whether the variation filter added a form on this page (the page then needs the CSS).
	 *
	 * @var bool
	 */
	private static bool $variation_form = false;

	/**
	 * Whether the form, or its message, was already drawn on this page (classic hook and block filter both run).
	 *
	 * @var bool
	 */
	private static bool $drawn = false;

	/**
	 * Hook the form right after WooCommerce's add-to-cart block (priority 30), which prints the stock line.
	 */
	public static function register(): void {
		add_action( 'woocommerce_single_product_summary', array( self::class, 'render' ), 31 );
		add_filter( 'render_block_woocommerce/add-to-cart-form', array( self::class, 'block' ), 10 );
		add_filter( 'woocommerce_available_variation', array( self::class, 'variation' ), 10, 3 );
	}

	/**
	 * Print the form, the message, or nothing.
	 */
	public static function render(): void {
		global $product;
		if ( $product instanceof WC_Product ) {
			self::draw( $product );
		}
	}

	/**
	 * Append the form to WooCommerce's add-to-cart-form block in the single-product block template (SPEC §15 question 2).
	 * The block's own variation data already carries the variations' forms (see variation()).
	 *
	 * @param mixed $content The block's HTML.
	 * @return mixed
	 */
	public static function block( $content ) {
		if ( ! is_string( $content ) ) {
			return $content;
		}
		global $product;
		$current = $product instanceof WC_Product || ! function_exists( 'wc_get_product' ) ? $product : wc_get_product( get_the_ID() );
		if ( ! $current instanceof WC_Product ) {
			return $content;
		}
		ob_start();
		self::draw( $current );
		return $content . ob_get_clean();
	}

	/**
	 * Print the form, the message, or nothing, once per page.
	 *
	 * @param WC_Product $product The page's product.
	 */
	private static function draw( WC_Product $product ): void {
		if ( self::$drawn ) {
			return;
		}
		$message     = Handler::message( self::code() );
		self::$drawn = true;
		if ( $product->is_type( 'variable' ) ) {
			// The variations' forms came with the add-to-cart block (priority 30), so the flag is set by now.
			if ( self::$variation_form || '' !== $message ) {
				self::css();
				self::message( $message );
			}
			if ( self::$variation_form || self::loads_by_ajax( $product ) ) {
				// WooCommerce puts the variation's message inside its own <form>, where a nested <form> is dropped
				// by the browser; so the fields there point at this one by their form attribute.
				echo '<form id="perfbis-vform" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"></form>';
			}
			return;
		}
		if ( $product->is_type( 'grouped' ) ) {
			$html = Grouped::html( $product, $message );
			if ( '' === $html ) {
				self::$drawn = false;
				return;
			}
			self::css();
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
			return;
		}
		$listed   = ! $product->is_type( 'variation' ) && in_array( $product->get_type(), Guard::types(), true );
		$offered  = $listed ? Guard::offerable( $product->get_id() ) : null;
		$has_form = null !== $offered;
		$line     = self::arrival( $product );
		if ( ! $has_form && '' === $message && '' === $line ) {
			self::$drawn = false;
			return;
		}

		echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		if ( ! $has_form && '' === $message ) {
			return;
		}
		self::css();
		if ( ! $has_form ) {
			self::message( $message );
			return;
		}
		self::form( $offered->get_id(), $message );
	}

	/**
	 * Add the form to a sold-out variation's availability message, which WooCommerce's own script shows
	 * once the shopper has chosen it (SPEC F2). Anything else is returned unchanged.
	 *
	 * @param mixed $data      The variation's data for WooCommerce's script.
	 * @param mixed $product   The variable product.
	 * @param mixed $variation The variation.
	 * @return mixed
	 */
	public static function variation( $data, $product, $variation ) {
		unset( $product );
		if ( ! is_array( $data ) || ! $variation instanceof WC_Product_Variation ) {
			return $data;
		}
		$html    = is_string( $data['availability_html'] ?? null ) ? $data['availability_html'] : '';
		$line    = self::arrival( $variation ); // @phpstan-ignore argument.type (WooCommerce has no stubs here.)
		$offered = Guard::offerable( $variation->get_id() );
		if ( null === $offered ) {
			if ( '' !== $line ) {
				$data['availability_html'] = $html . $line;
			}
			return $data;
		}
		$ajax = wp_doing_ajax();
		if ( ! $ajax ) {
			self::$variation_form = true;
		}
		// Loaded by AJAX, the page never prints the CSS, so the markup brings its own.
		$style = $ajax ? '<style id="perfbis-css">' . self::CSS . '</style>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant of ours.

		$data['availability_html'] = $html . $line . $style . self::form_html( $offered->get_id(), '', true );
		return $data;
	}

	/**
	 * The owner's "Expected back" line for a sold-out product of a listed type, or '' (SPEC F14).
	 * Read from the product already loaded: no query.
	 *
	 * @param WC_Product $product Product or variation.
	 */
	public static function arrival( WC_Product $product ): string {
		if ( 'outofstock' !== $product->get_stock_status() || ! in_array( $product->get_type(), Guard::types(), true ) ) {
			return '';
		}
		$value = $product->get_meta( Arrival::META );
		return is_string( $value ) && '' !== $value ? '<p class="perfbis-arrival">' . esc_html( $value ) . '</p>' : '';
	}

	/**
	 * Whether WooCommerce loads this product's variations one at a time by AJAX.
	 *
	 * @param WC_Product $product Variable product.
	 */
	private static function loads_by_ajax( WC_Product $product ): bool {
		return count( $product->get_children() ) > (int) apply_filters( 'woocommerce_ajax_variation_threshold', 30, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's filter.
	}

	/**
	 * The result code from the redirect, when it is one of the handler's.
	 */
	private static function code(): string {
		// Only compared with a fixed list; a read-only display of the handler's result, so no nonce.
		$code = isset( $_GET['perfbis'] ) && is_string( $_GET['perfbis'] ) ? sanitize_key( wp_unslash( $_GET['perfbis'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $code, self::CODES, true ) ? $code : '';
	}

	/**
	 * Print the result message.
	 *
	 * @param string $message Text from Handler::message(); never contains the address.
	 */
	private static function message( string $message ): void {
		if ( '' !== $message ) {
			echo '<p class="perfbis-message" role="status">' . esc_html( $message ) . '</p>';
		}
	}

	/**
	 * Print the form.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $message    Result message, or ''.
	 */
	private static function form( int $product_id, string $message ): void {
		echo self::form_html( $product_id, $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}

	/**
	 * The form markup, shared by the simple product and the variation.
	 *
	 * @param int    $product_id Product or variation ID.
	 * @param string $message    Result message, or ''.
	 * @param bool   $variation  True inside a variation's message: no <form> of its own, fields point at #perfbis-vform.
	 */
	private static function form_html( int $product_id, string $message, bool $variation = false ): string {
		$f = $variation ? ' form="perfbis-vform"' : '';
		ob_start();
		?>
		<?php if ( $variation ) : ?>
		<div class="perfbis-form">
		<?php else : ?>
		<form id="perfbis-form" class="perfbis-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php endif; ?>
			<?php self::message( $message ); ?>
			<input<?php echo $f; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant. ?> type="hidden" name="action" value="<?php echo esc_attr( Handler::ACTION ); ?>">
			<input<?php echo $f; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant. ?> type="hidden" name="perfbis_product" value="<?php echo esc_attr( (string) $product_id ); ?>">
			<input<?php echo $f; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant. ?> type="hidden" name="perfbis_sig" value="<?php echo esc_attr( Guard::signature( $product_id ) ); ?>">
			<div class="perfbis-hp" aria-hidden="true">
				<label for="perfbis-field"><?php esc_html_e( 'Leave this field empty', 'performant-back-in-stock' ); ?></label>
				<input<?php echo $f; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant. ?> type="text" id="perfbis-field" name="<?php echo esc_attr( Guard::FIELD ); ?>" value="" tabindex="-1" autocomplete="off">
			</div>
			<label for="perfbis-email"><?php esc_html_e( 'Email address', 'performant-back-in-stock' ); ?></label>
			<input<?php echo $f; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant. ?> type="email" id="perfbis-email" name="perfbis_email" value="<?php echo esc_attr( self::prefill() ); ?>" required autocomplete="email">
			<p class="perfbis-consent"><?php echo esc_html( Settings::consent_line() ); ?></p>
			<button<?php echo $f; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant. ?> type="submit" class="button"><?php echo esc_html( Settings::button_label() ); ?></button>
		<?php echo $variation ? '</div>' : '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant. ?>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The logged-in shopper's billing email, else '' (SPEC F1, §6 rule 4). Never the account email.
	 */
	public static function prefill(): string {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return '';
		}
		$customer = function_exists( 'WC' ) ? WC()->customer : null;
		if ( $customer instanceof WC_Customer && $customer->get_id() === $user_id ) {
			return (string) $customer->get_billing_email();
		}
		return (string) get_user_meta( $user_id, 'billing_email', true );
	}

	/**
	 * Print the inline CSS once per page. Inherits the theme's fonts and its .button.
	 */
	private static function css(): void {
		if ( self::$css_printed ) {
			return;
		}
		self::$css_printed = true;
		echo '<style id="perfbis-css">' . self::CSS . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a constant of ours.
	}

	/**
	 * Forget what this page printed: for a new page in the same process (tests).
	 */
	public static function reset(): void {
		self::$css_printed    = false;
		self::$variation_form = false;
		self::$drawn          = false;
	}
}
