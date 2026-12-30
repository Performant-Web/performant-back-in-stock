<?php
/**
 * Form\Renderer (SPEC F1, §6 rules 4, 5 and 10, §10).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Admin\Arrival;
use Performant\BackInStock\Form\Guard;
use Performant\BackInStock\Form\Handler;
use Performant\BackInStock\Form\Renderer;
use Performant\BackInStock\Settings;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

require_once __DIR__ . '/LabType.php';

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
	 * @param WC_Product_Simple|WC_Product_Variable $product Product.
	 * @param bool                                  $reset   Forget what an earlier page printed.
	 */
	private function summary( $product, bool $reset = true ): string {
		$GLOBALS['post'] = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the page's loop.
		setup_postdata( $GLOBALS['post'] );
		$GLOBALS['product'] = wc_get_product( $product->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's global.
		if ( $reset ) {
			Renderer::reset();
		}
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

	/**
	 * Positive control: the sold-out product prints exactly one form. Without it, the negative checks below
	 * would also pass with the renderer switched off.
	 *
	 * @param WC_Product_Simple $sold_out Sold-out product.
	 */
	private function assertFormPrinted( WC_Product_Simple $sold_out ): void {
		$this->assertSame( 1, substr_count( $this->summary( $sold_out ), 'class="perfbis-form"' ) );
	}

	public function test_nothing_when_not_offerable() {
		$sold_out = $this->simple();
		$this->assertFormPrinted( $sold_out );
		$this->assertStringNotContainsString( 'perfbis', $this->summary( $this->simple( 'instock' ) ) );

		$this->assertFormPrinted( $sold_out );
		$this->assertStringNotContainsString( 'perfbis', $this->summary( $this->simple( 'onbackorder' ) ) );

		$this->assertFormPrinted( $sold_out );
		add_filter( 'perfbis_show_form', '__return_false' );
		$this->assertStringNotContainsString( 'perfbis', $this->summary( $sold_out ) );
		remove_filter( 'perfbis_show_form', '__return_false' );

		$this->assertFormPrinted( $sold_out );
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

	/**
	 * On a right-to-left page the scrollable area runs to the left, so a hidden field
	 * pushed far left can widen the page. The field is hidden by clipping, with no side offset.
	 */
	public function test_hidden_field_css_has_no_side_offset() {
		$this->assertMatchesRegularExpression( '/\.perfbis-hp\{([^}]*)\}/', Renderer::CSS );
		preg_match( '/\.perfbis-hp\{([^}]*)\}/', Renderer::CSS, $rule );
		$body = $rule[1];
		preg_match_all( '/(?:^|;)\s*(left|right|margin-left|margin-right)\s*:\s*([^;]+)/', $body, $sides, PREG_SET_ORDER );
		foreach ( $sides as $side ) {
			$this->assertMatchesRegularExpression( '/^0(px)?(\s*!important)?$/', trim( $side[2] ), $side[1] . ' must not be offset' );
		}
		$this->assertStringContainsString( 'clip', $body );
	}

	/**
	 * A published variable product with one variation per stock status given.
	 *
	 * @param string[] $statuses Stock statuses.
	 * @return array{0: WC_Product_Variable, 1: int[]} The product and its variation IDs.
	 */
	private function variable( array $statuses ): array {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array_keys( $statuses ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$product_obj = new WC_Product_Variable();
		$product_obj->set_name( 'Shirt' );
		$product_obj->set_status( 'publish' );
		$product_obj->set_attributes( array( $attribute ) );
		$product_obj->save();
		$ids = array();
		foreach ( $statuses as $size => $status ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $product_obj->get_id() );
			$variation->set_attributes( array( 'size' => (string) $size ) );
			$variation->set_status( 'publish' );
			$variation->set_manage_stock( false );
			$variation->set_stock_status( $status );
			$variation->save();
			$ids[] = $variation->get_id();
		}
		return array( wc_get_product( $product_obj->get_id() ), $ids );
	}

	private function variation_data( int $id, WC_Product_Variable $product_obj ): array {
		$variation = wc_get_product( $id );
		return apply_filters( 'woocommerce_available_variation', array( 'availability_html' => '<p>x</p>' ), $product_obj, $variation ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's filter.
	}

	public function test_variation_form() {
		$made        = $this->variable(
			array(
				'a' => 'outofstock',
				'b' => 'instock',
				'c' => 'onbackorder',
			)
		);
		$product_obj = $made[0];
		$ids         = $made[1];

		$html = $this->variation_data( $ids[0], $product_obj )['availability_html'];
		$this->assertStringStartsWith( '<p>x</p>', $html );
		$this->assertSame( 1, substr_count( $html, 'class="perfbis-form"' ) );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertStringContainsString( 'name="perfbis_product" value="' . $ids[0] . '"', $html );
		$this->assertSame( 1, preg_match( '/name="perfbis_sig" value="([^"]+)"/', $html, $m ) );
		$this->assertTrue( Guard::signature_ok( $ids[0], $m[1] ) );
		$this->assertStringNotContainsString( '<style', $html );

		foreach ( array( $ids[1], $ids[2] ) as $id ) {
			$this->assertSame( array( 'availability_html' => '<p>x</p>' ), $this->variation_data( $id, $product_obj ) );
		}
	}

	/**
	 * Output of the summary hook for a variable product, with the add-to-cart block's filter run at priority 30.
	 *
	 * @param WC_Product_Variable $product_obj Product.
	 * @param int[]               $ids    Its variations.
	 */
	private function variable_summary( WC_Product_Variable $product_obj, array $ids ): string {
		Renderer::reset();
		$run = function () use ( $product_obj, $ids ) {
			foreach ( $ids as $id ) {
				$this->variation_data( $id, $product_obj );
			}
		};
		add_action( 'woocommerce_single_product_summary', $run, 30 );
		$html = $this->summary( $product_obj, false );
		remove_action( 'woocommerce_single_product_summary', $run, 30 );
		return $html;
	}

	public function test_variable_page_css() {
		$made        = $this->variable(
			array(
				'a' => 'outofstock',
				'b' => 'instock',
			)
		);
		$product_obj = $made[0];
		$ids         = $made[1];

		$html = $this->variable_summary( $product_obj, $ids );

		$this->assertSame( 1, substr_count( $html, 'id="perfbis-css"' ) );
		$this->assertStringNotContainsString( 'class="perfbis-form"', $html );
		$this->assertSame( 1, substr_count( $html, '<form id="perfbis-vform"' ) );

		$made        = $this->variable( array( 'a' => 'instock' ) );
		$product_obj = $made[0];
		$ids         = $made[1];
		$this->assertStringNotContainsString( 'perfbis', $this->variable_summary( $product_obj, $ids ) );

		$_GET['perfbis'] = 'thanks';
		$html            = $this->variable_summary( $product_obj, $ids );
		$this->assertStringContainsString( 'class="perfbis-message"', $html );
		$this->assertSame( 1, substr_count( $html, 'id="perfbis-css"' ) );
	}

	public function test_variation_loaded_by_ajax_brings_its_style() {
		$made        = $this->variable( array( 'a' => 'outofstock' ) );
		$product_obj = $made[0];
		$ids         = $made[1];
		add_filter( 'wp_doing_ajax', '__return_true' );

		$html = $this->variation_data( $ids[0], $product_obj )['availability_html'];
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertSame( 1, substr_count( $html, 'id="perfbis-css"' ) );
		$this->assertSame( 1, substr_count( $html, 'class="perfbis-form"' ) );
	}

	/**
	 * SPEC §15 question 3: a variation's signature in a cached page is good the next day, not two days on.
	 */
	public function test_variation_signature_from_cached_page() {
		list( , $ids ) = $this->variable( array( 'a' => 'outofstock' ) );
		$today         = intdiv( time(), DAY_IN_SECONDS );
		$this->assertTrue( Guard::signature_ok( $ids[0], Guard::signature( $ids[0], $today - 1 ) ) );
		$this->assertFalse( Guard::signature_ok( $ids[0], Guard::signature( $ids[0], $today - 2 ) ) );
	}

	/**
	 * Output of the add-to-cart-form block for the product, as the single-product block template prints it.
	 *
	 * @param WC_Product_Simple $product Product.
	 */
	private function block( WC_Product_Simple $product ): string {
		$GLOBALS['post'] = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the page's loop.
		setup_postdata( $GLOBALS['post'] );
		$GLOBALS['product'] = wc_get_product( $product->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's global.
		return do_blocks( '<!-- wp:woocommerce/add-to-cart-form /-->' );
	}

	/**
	 * SPEC §15 question 2: the render filter of the add-to-cart-form block places the form.
	 */
	public function test_form_in_block_template() {
		Renderer::reset();
		$html = $this->block( $this->simple() );
		$this->assertSame( 1, substr_count( $html, 'class="perfbis-form"' ) );
		$this->assertSame( 1, substr_count( $html, 'id="perfbis-css"' ) );

		Renderer::reset();
		$this->assertStringNotContainsString( 'perfbis', $this->block( $this->simple( 'instock' ) ) );
	}

	public function test_one_form_when_classic_hook_and_block_both_run() {
		$product = $this->simple();
		$html    = $this->block( $product );
		ob_start();
		do_action( 'woocommerce_single_product_summary' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's hook.
		$html .= ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'class="perfbis-form"' ) );

		Renderer::reset();
		ob_start();
		do_action( 'woocommerce_single_product_summary' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's hook.
		$html = ob_get_clean() . $this->block( $product );
		$this->assertSame( 1, substr_count( $html, 'class="perfbis-form"' ) );
	}

	public function test_listed_type_gets_the_form_once() {
		LabType::register();
		$product = LabType::make();
		$this->assertStringNotContainsString( 'perfbis', $this->summary( $product ) );
		$this->assertStringNotContainsString( 'perfbis', $this->block( $product ) );

		$add  = fn( $types ) => array_merge( $types, array( LabType::TYPE ) );
		add_filter( 'perfbis_product_types', $add );
		$html = $this->summary( $product );
		$this->assertSame( 1, substr_count( $html, 'class="perfbis-form"' ) );
		$this->assertStringContainsString( 'value="' . $product->get_id() . '"', $html );
		Renderer::reset();
		$this->assertSame( 1, substr_count( $this->block( $product ), 'class="perfbis-form"' ) );
		remove_filter( 'perfbis_product_types', $add );
	}

	public function test_in_stock_listed_type_prints_nothing_and_runs_no_query() {
		LabType::register();
		$product = LabType::make( 'instock' );
		global $wpdb;
		$this->summary( $product ); // Warm WooCommerce's own caches.
		$before = $wpdb->num_queries;
		$this->summary( $product );
		$unlisted = $wpdb->num_queries - $before;

		$add    = fn( $types ) => array_merge( $types, array( LabType::TYPE ) );
		add_filter( 'perfbis_product_types', $add );
		$before = $wpdb->num_queries;
		$html   = $this->summary( $product );
		$this->assertStringNotContainsString( 'perfbis', $html );
		$this->assertSame( $unlisted, $wpdb->num_queries - $before, 'No query of ours.' );
		remove_filter( 'perfbis_product_types', $add );
	}

	private function with_line( WC_Product_Simple $product, string $text ): WC_Product_Simple {
		$product->update_meta_data( Arrival::META, $text );
		$product->save();
		return $product;
	}

	public function test_arrival_line_before_the_form_once() {
		$product = $this->with_line( $this->simple(), 'Mid-March' );
		$html    = $this->summary( $product );
		$this->assertSame( 1, substr_count( $html, '<p class="perfbis-arrival">Mid-March</p>' ) );
		$this->assertLessThan( strpos( $html, 'class="perfbis-form"' ), strpos( $html, 'perfbis-arrival' ) );

		Renderer::reset();
		$html = $this->block( $product );
		ob_start();
		do_action( 'woocommerce_single_product_summary' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's hook.
		$html .= ob_get_clean();
		$this->assertSame( 1, substr_count( $html, 'perfbis-arrival' ) );
	}

	public function test_arrival_line_is_escaped() {
		$html = $this->summary( $this->with_line( $this->simple(), '<script>x</script>' ) );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringNotContainsString( '<script>x', $html );
	}

	public function test_arrival_line_only_when_sold_out_and_filled() {
		$this->assertStringNotContainsString( 'perfbis-arrival', $this->summary( $this->simple() ) );
		foreach ( array( 'instock', 'onbackorder' ) as $stock ) {
			$this->assertStringNotContainsString( 'perfbis-arrival', $this->summary( $this->with_line( $this->simple( $stock ), 'Soon' ) ) );
		}
	}

	public function test_arrival_line_shows_with_sending_off() {
		update_option( Settings::OPTION, array( 'sending' => false ) );
		$html = $this->summary( $this->with_line( $this->simple(), 'Soon' ) );
		$this->assertSame( 1, substr_count( $html, 'perfbis-arrival' ) );
		$this->assertStringNotContainsString( 'perfbis-form', $html );
	}

	public function test_arrival_line_in_variation_message() {
		$made = $this->variable(
			array(
				'a' => 'outofstock',
				'b' => 'instock',
			)
		);
		foreach ( $made[1] as $id ) {
			update_post_meta( $id, Arrival::META, 'June' );
		}
		$html = $this->variation_data( $made[1][0], $made[0] )['availability_html'];
		$line = strpos( $html, '<p class="perfbis-arrival">June</p>' );
		$this->assertGreaterThan( strpos( $html, '<p>x</p>' ), $line );
		$this->assertLessThan( strpos( $html, 'class="perfbis-form"' ), $line );
		$this->assertSame( array( 'availability_html' => '<p>x</p>' ), $this->variation_data( $made[1][1], $made[0] ) );
	}

	public function test_arrival_line_adds_no_query() {
		$plain = $this->simple();
		$line  = $this->with_line( $this->simple(), 'Soon' );
		$this->summary( $plain );
		$this->summary( $line );
		$count = function ( $product ): int {
			$ours = 0;
			$cb   = function ( $sql ) use ( &$ours ) {
				foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
					if ( isset( $frame['file'] ) && false !== strpos( $frame['file'], '/src/' ) && false === strpos( $frame['file'], '/tests/' ) && false !== strpos( $frame['file'], 'performant-back-in-stock' ) ) {
						++$ours;
						break;
					}
				}
				return $sql;
			};
			add_filter( 'query', $cb );
			$this->summary( $product );
			remove_filter( 'query', $cb );
			return $ours;
		};
		$this->assertSame( $count( $plain ), $count( $line ) );
	}
}
