<?php
/**
 * Form\Renderer (SPEC F1, §6 rules 4, 5 and 10, §10).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Form\Guard;
use Performant\BackInStock\Form\Handler;
use Performant\BackInStock\Form\Renderer;
use Performant\BackInStock\Settings;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Covers what the product summary prints.
 */
class RendererTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		update_option( 'perfbis_secret', 'test-secret' );
		update_option( Settings::OPTION, array( 'sending' => true ) );
		Renderer::reset();
		unset( $_GET['perfbis'] );
	}

	public function tear_down() {
		unset( $_GET['perfbis'] );
		$GLOBALS['product'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's global.
		wp_reset_postdata();
		parent::tear_down();
	}

	private function simple( string $stock = 'outofstock' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Thing' );
		$product->set_status( 'publish' );
		$product->set_manage_stock( false );
		$product->set_stock_status( $stock );
		$product->save();
		return $product;
	}

	/**
	 * Output of the product summary hook for the product, as on its page.
	 *
	 * @param WC_Product_Simple $product Product.
	 */
	private function summary( WC_Product_Simple $product ): string {
		$GLOBALS['post'] = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the page's loop.
		setup_postdata( $GLOBALS['post'] );
		$GLOBALS['product'] = wc_get_product( $product->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's global.
		Renderer::reset();
		ob_start();
		do_action( 'woocommerce_single_product_summary' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's hook, as its template fires it.
		return (string) ob_get_clean();
	}

	/**
	 * Value of the email field.
	 *
	 * @param string $html Output.
	 */
	private function email_value( string $html ): string {
		$this->assertSame( 1, preg_match( '/<input type="email"[^>]*value="([^"]*)"/', $html, $m ) );
		return html_entity_decode( $m[1] );
	}

	public function test_form_on_sold_out_simple_product() {
		$product = $this->simple();
		$html    = $this->summary( $product );
		$this->assertSame( 1, substr_count( $html, 'class="perfbis-form"' ) );
		$this->assertStringContainsString( 'name="perfbis_email"', $html );
		$this->assertStringContainsString( esc_html( Settings::defaults()['consent_line'] ), $html );
		$this->assertStringContainsString( 'Notify me', $html );
		$this->assertStringContainsString( 'Email address', $html );
		$this->assertStringContainsString( 'value="' . Handler::ACTION . '"', $html );
		$this->assertSame( 1, preg_match( '/name="perfbis_sig" value="([^"]+)"/', $html, $m ) );
		$this->assertTrue( Guard::signature_ok( $product->get_id(), $m[1] ) );
		$this->assertSame( 1, substr_count( $html, 'id="perfbis-css"' ) );
		$this->assertStringNotContainsString( '<script', substr( $html, strpos( $html, 'perfbis' ) ) );
	}

	public function test_nothing_when_not_offerable() {
		$this->assertStringNotContainsString( 'perfbis', $this->summary( $this->simple( 'instock' ) ) );
		$this->assertStringNotContainsString( 'perfbis', $this->summary( $this->simple( 'onbackorder' ) ) );

		$sold_out = $this->simple();
		add_filter( 'perfbis_show_form', '__return_false' );
		$this->assertStringNotContainsString( 'perfbis', $this->summary( $sold_out ) );
		remove_filter( 'perfbis_show_form', '__return_false' );

		update_option( Settings::OPTION, array( 'sending' => false ) );
		$this->assertStringNotContainsString( 'perfbis', $this->summary( $sold_out ) );
	}

	public function test_prefill() {
		$product = $this->simple();
		$this->assertSame( '', $this->email_value( $this->summary( $product ) ) );

		$customer = self::factory()->user->create( array( 'role' => 'customer' ) );
		update_user_meta( $customer, 'billing_email', 'c@example.com' );
		wp_set_current_user( $customer );
		$this->assertSame( 'c@example.com', $this->email_value( $this->summary( $product ) ) );

		$empty = self::factory()->user->create(
			array(
				'role'       => 'customer',
				'user_email' => 'account@example.com',
			)
		);
		wp_set_current_user( $empty );
		$this->assertSame( '', $this->email_value( $this->summary( $product ) ) );
	}

	public function test_result_message() {
		$product         = $this->simple();
		$_GET['perfbis'] = 'limit';
		$html            = $this->summary( $product );
		$this->assertStringContainsString( '<p class="perfbis-message" role="status">' . esc_html( Handler::message( 'limit' ) ) . '</p>', $html );

		$_GET['perfbis'] = 'bogus';
		$html            = $this->summary( $product );
		$this->assertStringNotContainsString( 'class="perfbis-message"', $html );
		$this->assertSame( 1, substr_count( $html, 'class="perfbis-form"' ) );

		$_GET['perfbis'] = 'not_sold_out';
		$html            = $this->summary( $this->simple( 'instock' ) );
		$this->assertStringContainsString( 'role="status"', $html );
		$this->assertStringNotContainsString( 'class="perfbis-form"', $html );
	}

	public function test_budget() {
		$product = $this->simple();
		$this->summary( $product );
		$ours = 0;
		add_filter(
			'query',
			function ( $sql ) use ( &$ours ) {
				foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
					if ( isset( $frame['file'] ) && false !== strpos( $frame['file'], '/src/' ) && false === strpos( $frame['file'], '/tests/' ) && false !== strpos( $frame['file'], 'performant-back-in-stock' ) ) {
						++$ours;
						break;
					}
				}
				return $sql;
			}
		);
		$html = $this->summary( $product );
		$this->assertStringContainsString( 'perfbis-form', $html );
		$this->assertSame( 0, $ours );
		$this->assertLessThanOrEqual( 2048, strlen( (string) gzencode( Renderer::CSS ) ) );
	}
}
