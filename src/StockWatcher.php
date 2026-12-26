<?php
/**
 * Restock: waiting rows become due and one sender run is scheduled (SPEC F4, §9).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock;

/**
 * Listens to WooCommerce's stock-status hooks. Sends nothing and makes no HTTP request.
 */
final class StockWatcher {

	const HOOK  = 'perfbis_send';
	const GROUP = 'performant-back-in-stock';

	/**
	 * Hook up the two stock-status actions.
	 */
	public static function register(): void {
		add_action( 'woocommerce_product_set_stock_status', array( self::class, 'on_status' ), 10, 3 );
		add_action( 'woocommerce_variation_set_stock_status', array( self::class, 'on_status' ), 10, 3 );
	}

	/**
	 * A stock status was set. Only `instock` on a published product acts.
	 *
	 * @param int        $product_id Product or variation ID.
	 * @param string     $status     New stock status.
	 * @param mixed|null $product    The product object.
	 */
	public static function on_status( $product_id, $status, $product = null ): void {
		if ( 'instock' !== $status || ! self::is_published( (int) $product_id, $product ) ) {
			return;
		}
		if ( FairShare::make_due( (int) $product_id, $product ) > 0 ) {
			self::schedule_send();
		}
	}

	/**
	 * Schedule one run of the sender, unless one is already pending.
	 */
	public static function schedule_send(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::HOOK, null, self::GROUP ) ) {
			as_enqueue_async_action( self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Whether the product, and for a variation its parent, is published.
	 *
	 * @param int   $product_id Product or variation ID.
	 * @param mixed $product    The product object, when the hook passed one.
	 */
	private static function is_published( int $product_id, $product ): bool {
		if ( ! $product instanceof \WC_Product ) {
			return 'publish' === get_post_status( $product_id );
		}
		if ( 'publish' !== $product->get_status() ) {
			return false;
		}
		$parent_id = $product->get_parent_id();
		return $parent_id <= 0 || 'publish' === get_post_status( $parent_id );
	}
}
