<?php
/**
 * WordPress's privacy tools for the signups: exporter, eraser, suggested policy text (SPEC F7, §13).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock;

/**
 * Looks rows up by the address's key, never by the address itself.
 */
final class Privacy {

	const KEY      = 'performant-back-in-stock';
	const GROUP_ID = 'perfbis-signups';
	const PER_PAGE = 100;

	/**
	 * Hook into WordPress's privacy tools.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'add_eraser' ) );
		add_action( 'admin_init', array( self::class, 'add_policy_text' ) );
	}

	/**
	 * Add our exporter.
	 *
	 * @param array<string, mixed> $exporters Registered exporters.
	 * @return array<string, mixed>
	 */
	public static function add_exporter( $exporters ) {
		$exporters[ self::KEY ] = array(
			'exporter_friendly_name' => __( 'Back in stock requests', 'performant-back-in-stock' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Add our eraser.
	 *
	 * @param array<string, mixed> $erasers Registered erasers.
	 * @return array<string, mixed>
	 */
	public static function add_eraser( $erasers ) {
		$erasers[ self::KEY ] = array(
			'eraser_friendly_name' => __( 'Back in stock requests', 'performant-back-in-stock' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * One page of an address's requests, one item per row.
	 *
	 * @param string $email Address asked for.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$rows = Signups::for_address( Signups::email_key( (string) $email ), self::PER_PAGE, ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE );
		$data = array();
		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => self::GROUP_ID,
				'group_label' => __( 'Back in stock requests', 'performant-back-in-stock' ),
				'item_id'     => 'perfbis-signup-' . (int) $row['product_id'],
				'data'        => self::item( $row ),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * Delete every request of an address.
	 *
	 * @param string $email Address asked for.
	 * @param int    $page  Page; one query removes everything, so there is one page.
	 * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );
		$removed = Signups::delete_for_address( Signups::email_key( (string) $email ) );
		if ( $removed > 0 ) {
			Jobs\Log::add( 'removed', 0, $removed, 'privacy eraser' );
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggest our text for the site's privacy policy.
	 */
	public static function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( 'Performant Back in Stock', wp_kses_post( wpautop( self::policy_text(), false ) ) );
	}

	/**
	 * The suggested policy text (SPEC §13).
	 */
	public static function policy_text(): string {
		return __( 'When you ask to be told that a sold-out product is back in stock, we store your email address, the product, the time you asked and the consent line you saw. We use the address only to send you one message when the product is back. We delete it when that message is sent, after three failed attempts to send it, after 12 months, or when you ask us to. We don\'t use it for anything else and don\'t share it.', 'performant-back-in-stock' );
	}

	/**
	 * The exported fields of a row.
	 *
	 * @param array<string, string> $row A row from Signups::for_address().
	 * @return array<int, array{name: string, value: string}>
	 */
	private static function item( array $row ): array {
		$line = Settings::consent_line_for( (int) $row['consent_version'] );
		$when = get_date_from_gmt( $row['consent_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
		return array(
			array(
				'name'  => __( 'Product', 'performant-back-in-stock' ),
				'value' => self::product_name( (int) $row['product_id'] ),
			),
			array(
				'name'  => __( 'Requested on', 'performant-back-in-stock' ),
				'value' => $when,
			),
			array(
				'name'  => __( 'Consent line shown', 'performant-back-in-stock' ),
				'value' => '' === $line ? __( 'Not kept', 'performant-back-in-stock' ) : $line,
			),
			array(
				'name'  => __( 'Email', 'performant-back-in-stock' ),
				'value' => (string) $row['email'],
			),
		);
	}

	/**
	 * A product's or variation's name, or a note that it was deleted.
	 *
	 * @param int $product_id Product or variation ID.
	 */
	private static function product_name( int $product_id ): string {
		$post = get_post( $product_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			/* translators: %d: product ID. */
			return sprintf( __( 'Deleted product #%d', 'performant-back-in-stock' ), $product_id );
		}
		return wp_strip_all_tags( get_the_title( $post ) );
	}
}
