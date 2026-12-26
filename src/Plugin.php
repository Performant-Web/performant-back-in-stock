<?php
/**
 * Plugin entry point.
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// After Action Scheduler's own init (priority 1), so the expiry job can be scheduled.
		add_action( 'init', array( Lifecycle::class, 'maybe_upgrade' ), 20 );

		Form\Handler::register();
		if ( ! is_admin() ) {
			Form\Renderer::register();
		}

		StockWatcher::register();

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfbis_loaded' );
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFBIS_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFBIS_FILE, true );
		}
	}
}
