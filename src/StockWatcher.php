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
	 * This request has already made sure a run is due or running.
	 *
	 * @var bool
	 */
	private static bool $run_covered = false;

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
	 * Make sure a run of the sender is due now. A run already due, or running, covers it; a
	 * later retry does not, because rows that just became due would wait up to an hour for it.
	 */
	public static function schedule_send(): void {
		if ( ! function_exists( 'as_enqueue_async_action' ) || self::$run_covered ) {
			return;
		}
		if ( ! self::run_due_or_running() ) {
			as_enqueue_async_action( self::HOOK, array(), self::GROUP );
		}
		// A run due now cannot start or finish inside this request, so one lookup per request
		// is enough; an import of many products would otherwise repeat it for each one.
		self::$run_covered = true;
	}

	/**
	 * Whether a run is due now or running. Action Scheduler reports both as `true`, and a
	 * pending run due later as its timestamp.
	 */
	private static function run_due_or_running(): bool {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return true;
		}
		$next = as_next_scheduled_action( self::HOOK, null, self::GROUP );
		return true === $next || ( is_int( $next ) && $next <= time() );
	}

	/**
	 * Forget the per-request lookup. Only the test suite calls this; a request never needs it.
	 */
	public static function forget_request_state(): void {
		self::$run_covered = false;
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
