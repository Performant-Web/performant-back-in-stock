<?php
/**
 * Admin\Arrival: the "Expected back" field and its saves (SPEC F14).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Admin\Arrival;
use WC_Product_Simple;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers the rendering, sanitising, permissions and cost of the field.
 */
class ArrivalTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		require_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		$user = self::factory()->user->create_and_get( array( 'role' => 'shop_manager' ) );
		// The test database may not carry WooCommerce's roles; give this user what a shop manager has.
		foreach ( array( 'edit_products', 'edit_others_products', 'edit_published_products', 'edit_private_products' ) as $cap ) {
			$user->add_cap( $cap );
		}
		wp_set_current_user( $user->ID );
	}

	public function tear_down() {
		unset( $_POST['perfbis_arrival'] );
		parent::tear_down();
	}

	private function product(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'P' );
		$product->save();
		return $product;
	}

	private function variation(): WC_Product_Variation {
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $this->product()->get_id() );
		$variation->save();
		return $variation;
	}

	public function test_product_field_is_printed() {
		$GLOBALS['post'] = get_post( $this->product()->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		update_post_meta( $GLOBALS['post']->ID, Arrival::META, 'June' );
		ob_start();
		Arrival::render_product();
		$html = (string) ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'name="perfbis_arrival"' ) );
		$this->assertStringContainsString( 'Expected back', $html );
		$this->assertStringContainsString( 'maxlength="80"', $html );
		$this->assertStringContainsString( 'value="June"', $html );
		$this->assertStringContainsString( 'hide_if_variable', $html );
	}

	public function test_variation_field_is_printed() {
		$variation = $this->variation();
		update_post_meta( $variation->get_id(), Arrival::META, 'May' );
		ob_start();
		Arrival::render_variation( 0, array(), get_post( $variation->get_id() ) );
		$html = (string) ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'name="perfbis_arrival[0]"' ) );
		$this->assertStringContainsString( 'value="May"', $html );
		$this->assertStringContainsString( 'maxlength="80"', $html );
	}

	/**
	 * Both kinds of object, with a way to save and to set the POST.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function kinds(): array {
		return array(
			'product'   => array( 'product' ),
			'variation' => array( 'variation' ),
		);
	}

	private function save( string $kind, $item, ?string $value ): void {
		if ( null !== $value ) {
			$_POST['perfbis_arrival'] = wp_slash( 'product' === $kind ? $value : array( 3 => $value ) );
		}
		if ( 'product' === $kind ) {
			Arrival::save_product( $item );
		} else {
			Arrival::save_variation( $item, 3 );
		}
	}

	/**
	 * Runs for a product and for a variation.
	 *
	 * @dataProvider kinds
	 * @param string $kind product or variation.
	 */
	public function test_saving_sanitises_trims_and_deletes( string $kind ) {
		$item = 'product' === $kind ? $this->product() : $this->variation();

		$this->save( $kind, $item, '<b>Late</b> March' );
		$this->assertSame( 'Late March', $item->get_meta( Arrival::META ) );

		$this->save( $kind, $item, str_repeat( 'é', 100 ) );
		$this->assertSame( str_repeat( 'é', 80 ), $item->get_meta( Arrival::META ) );

		unset( $_POST['perfbis_arrival'] );
		$this->save( $kind, $item, null );
		$this->assertSame( str_repeat( 'é', 80 ), $item->get_meta( Arrival::META ), 'No field, no change.' );

		$this->save( $kind, $item, '' );
		$this->assertSame( '', $item->get_meta( Arrival::META ) );
		$this->assertFalse( metadata_exists( 'post', $item->get_id(), Arrival::META ) || $item->meta_exists( Arrival::META ) );
	}

	/**
	 * Runs for a product and for a variation.
	 *
	 * @dataProvider kinds
	 * @param string $kind product or variation.
	 */
	public function test_user_without_edit_product_stores_nothing( string $kind ) {
		$item = 'product' === $kind ? $this->product() : $this->variation();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->save( $kind, $item, 'Soon' );
		$this->assertSame( '', $item->get_meta( Arrival::META ) );
	}

	/**
	 * Runs for a product and for a variation.
	 *
	 * @dataProvider kinds
	 * @param string $kind product or variation.
	 */
	public function test_saving_runs_no_queries_of_its_own( string $kind ) {
		global $wpdb;
		$item = 'product' === $kind ? $this->product() : $this->variation();
		$item->get_meta_data();
		// WooCommerce has loaded the product and the user by the time its save hooks run.
		current_user_can( 'edit_product', $item->get_parent_id() ? $item->get_parent_id() : $item->get_id() ); // phpcs:ignore WordPress.WP.Capabilities.Unknown
		$before = $wpdb->num_queries;
		$this->save( $kind, $item, 'Soon' );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	/**
	 * WooCommerce hides woocommerce_variation_options_inventory unless the variation manages stock (the
	 * show_if_variation_manage_stock wrapper), so the field must hang on the pricing hook, which sits outside it.
	 */
	public function test_variation_field_is_hooked_outside_the_stock_wrapper() {
		Arrival::register();
		$callback = array( Arrival::class, 'render_variation' );
		$this->assertNotFalse( has_action( 'woocommerce_variation_options_pricing', $callback ) );
		$this->assertFalse( has_action( 'woocommerce_variation_options_inventory', $callback ) );
		remove_action( 'woocommerce_variation_options_pricing', $callback, 10 );
		remove_action( 'woocommerce_product_options_stock_status', array( Arrival::class, 'render_product' ), 10 );
		remove_action( 'woocommerce_variation_options_inventory', $callback, 10 );
		remove_action( 'woocommerce_admin_process_product_object', array( Arrival::class, 'save_product' ), 10 );
		remove_action( 'woocommerce_admin_process_variation_object', array( Arrival::class, 'save_variation' ), 10 );
	}

	public function test_front_end_does_not_load_the_class() {
		$this->assertFalse( is_admin() );
		// Plugin::boot() ran with is_admin() false, so nothing registered the admin hooks.
		$this->assertFalse( has_action( 'woocommerce_admin_process_product_object', array( Arrival::class, 'save_product' ) ) );
	}
}
