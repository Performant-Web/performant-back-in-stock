<?php
/**
 * The form's checks: signed field, hidden field, offerable product, limits (SPEC F3, §6 rule 9, §9).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Form;

use Performant\BackInStock\Settings;
use WC_Product;

/**
 * Pure checks the handler and the renderer call. It reads no request and prints nothing.
 * No address is passed to a filter or stored here.
 */
final class Guard {

	const FIELD     = 'perfbis_field';
	const HOUR_KEY  = 'perfbis_hour';
	const LIMIT_MAP = array(
		'per_product' => 1000,
		'total'       => 50000,
		'per_address' => 5,
		'per_hour'    => 120,
	);

	/**
	 * HMAC of the product ID and the day. Not a nonce, so a cached page keeps working.
	 *
	 * @param int      $product_id Product or variation ID.
	 * @param int|null $day        UTC day number; today when null.
	 */
	public static function signature( int $product_id, ?int $day = null ): string {
		if ( null === $day ) {
			$day = intdiv( time(), DAY_IN_SECONDS );
		}
		return hash_hmac( 'sha256', $product_id . '|' . $day, (string) get_option( 'perfbis_secret', '' ) );
	}

	/**
	 * Whether the signature is today's or yesterday's for this product.
	 *
	 * @param int    $product_id Product or variation ID.
	 * @param string $sig        The posted value.
	 */
	public static function signature_ok( int $product_id, string $sig ): bool {
		$today = intdiv( time(), DAY_IN_SECONDS );
		$ok    = false;
		foreach ( array( $today, $today - 1 ) as $day ) {
			if ( hash_equals( self::signature( $product_id, $day ), $sig ) ) {
				$ok = true;
			}
		}
		return $ok;
	}

	/**
	 * Whether the hidden field was filled in.
	 *
	 * @param array<string, mixed> $post The posted values.
	 */
	public static function is_bot( array $post ): bool {
		if ( ! isset( $post[ self::FIELD ] ) ) {
			return false;
		}
		$value = $post[ self::FIELD ];
		return ! is_scalar( $value ) || '' !== trim( (string) $value );
	}

	/**
	 * The product when we may take a request for it, else null (SPEC §7).
	 *
	 * @param int $id Product or variation ID.
	 */
	public static function offerable( int $id ): ?WC_Product {
		if ( $id <= 0 || ! Settings::sending_on() || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$product = wc_get_product( $id );
		if ( ! $product instanceof WC_Product || ! in_array( $product->get_type(), self::types(), true ) ) {
			return null;
		}
		if ( 'outofstock' !== $product->get_stock_status() || 'publish' !== get_post_status( $product->get_id() ) ) {
			return null;
		}
		if ( $product->is_type( 'variation' ) && 'publish' !== get_post_status( $product->get_parent_id() ) ) {
			return null;
		}
		return apply_filters( 'perfbis_show_form', true, $product ) ? $product : null;
	}

	/**
	 * The product types we take requests for: the filtered list, never variable, grouped or external.
	 * Those have no stock status to watch or cannot be bought on the store (SPEC F11).
	 *
	 * @return string[]
	 */
	public static function types(): array {
		$default  = array( 'simple', 'variation' );
		$filtered = apply_filters( 'perfbis_product_types', $default );
		if ( ! is_array( $filtered ) ) {
			return $default;
		}
		$types = array();
		foreach ( $filtered as $type ) {
			if ( is_string( $type ) && '' !== trim( $type ) ) {
				$types[] = trim( $type );
			}
		}
		$types = array_values( array_diff( array_unique( $types ), array( 'variable', 'grouped', 'external' ) ) );
		return array() === $types ? $default : $types;
	}

	/**
	 * The four limits, filterable; a bad value falls back to its default.
	 *
	 * @return array{per_product: int, total: int, per_address: int, per_hour: int}
	 */
	public static function limits(): array {
		$filtered = apply_filters( 'perfbis_limits', self::LIMIT_MAP );
		$filtered = is_array( $filtered ) ? $filtered : array();
		$limits   = array();
		foreach ( self::LIMIT_MAP as $name => $default ) {
			$value = 0;
			if ( isset( $filtered[ $name ] ) && is_numeric( $filtered[ $name ] ) ) {
				$value = (int) $filtered[ $name ];
			}
			$limits[ $name ] = $value > 0 ? $value : $default;
		}
		return $limits;
	}

	/**
	 * Whether one more signup fits under every limit.
	 *
	 * @param array<string, mixed> $counts     Result of Signups::guard_counts().
	 * @param int                  $hour_count Result of hour_count().
	 */
	public static function within_limits( array $counts, int $hour_count ): bool {
		$limits = self::limits();
		return (int) ( $counts['product'] ?? 0 ) < $limits['per_product']
			&& (int) ( $counts['total'] ?? 0 ) < $limits['total']
			&& (int) ( $counts['address'] ?? 0 ) < $limits['per_address']
			&& $hour_count < $limits['per_hour'];
	}

	/**
	 * New signups stored in the current hour.
	 */
	public static function hour_count(): int {
		$stored = get_transient( self::HOUR_KEY );
		if ( is_array( $stored ) && ( $stored['hour'] ?? '' ) === gmdate( 'YmdH' ) ) {
			return max( 0, (int) ( $stored['count'] ?? 0 ) );
		}
		return 0;
	}

	/**
	 * Count one stored new row in this hour.
	 */
	public static function count_signup(): void {
		set_transient(
			self::HOUR_KEY,
			array(
				'hour'  => gmdate( 'YmdH' ),
				'count' => self::hour_count() + 1,
			),
			HOUR_IN_SECONDS
		);
	}
}
