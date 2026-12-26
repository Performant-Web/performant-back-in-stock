<?php
/**
 * Fair sending: on a return, only as many waiting rows as units in stock become due (SPEC F12).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock;

/**
 * Decides how many of a returned product's waiting rows become due, and which (the oldest).
 */
final class FairShare {

	/**
	 * Make rows due for a product that is back in stock.
	 *
	 * @param int        $product_id Product or variation ID.
	 * @param mixed|null $product    The product object, when the hook passed one.
	 * @return int Rows made due.
	 */
	public static function make_due( int $product_id, $product = null ): int {
		if ( ! Settings::fair_sending() ) {
			return Signups::make_due( $product_id );
		}
		if ( ! $product instanceof \WC_Product && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
		}
		$units = $product instanceof \WC_Product ? self::units( $product ) : null;
		return null === $units ? Signups::make_due( $product_id ) : Signups::make_due_oldest( $product_id, $units );
	}

	/**
	 * The units in stock when stock is managed and a whole number above 0; otherwise null (everyone).
	 *
	 * @param \WC_Product $product The product or variation.
	 */
	private static function units( \WC_Product $product ): ?int {
		if ( ! $product->managing_stock() ) {
			return null;
		}
		$quantity = $product->get_stock_quantity();
		if ( ! is_numeric( $quantity ) || (float) $quantity <= 0 || floor( (float) $quantity ) !== (float) $quantity ) {
			return null;
		}
		return (int) $quantity;
	}
}
