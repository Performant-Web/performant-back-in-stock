<?php
/**
 * Form\Grouped (SPEC F10, §10).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Admin\Arrival;
use Performant\BackInStock\Form\Grouped;
use Performant\BackInStock\Form\Guard;
use Performant\BackInStock\Form\Renderer;
use Performant\BackInStock\Settings;
use WC_Product_Grouped;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Covers the forms under a grouped product's table.
 */
class GroupedTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Grouped' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		update_option( 'perfbis_secret', 'test-secret' );
		update_option( Settings::OPTION, array( 'sending' => true ) );
		Renderer::reset();
		unset( $_GET['perfbis'] );
	}

	public function tear_down() {
		$GLOBALS['product'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's global.
		wp_reset_postdata();
		parent::tear_down();
	}

	private function child( string $name, string $stock = 'outofstock', string $status = 'publish' ): int {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( $status );
		$product->set_manage_stock( false );
		$product->set_stock_status( $stock );
		return $product->save();
	}

	private function group( array $children ): WC_Product_Grouped {
		$group = new WC_Product_Grouped();
		$group->set_name( 'Group' );
		$group->set_status( 'publish' );
		$group->set_children( $children );
		$group->save();
		return wc_get_product( $group->get_id() );
	}

	private function summary( WC_Product_Grouped $group ): string {
		$GLOBALS['post'] = get_post( $group->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- the page's loop.
		setup_postdata( $GLOBALS['post'] );
		$GLOBALS['product'] = wc_get_product( $group->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's global.
		Renderer::reset();
		ob_start();
		do_action( 'woocommerce_single_product_summary' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's hook.
		return (string) ob_get_clean();
	}

	public function test_forms_for_sold_out_children_only() {
		$a     = $this->child( 'Child A' );
		$b     = $this->child( 'Child B', 'instock' );
		$c     = $this->child( 'Child C', 'outofstock', 'private' );
		$d     = $this->child( 'Child D', 'onbackorder' );
		$e     = $this->child( 'Child E' );
		$group = $this->group( array( $a, $b, $c, $d, $e ) );
		$this->summary( $group ); // Warm WooCommerce's caches.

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
		$html = $this->summary( $group );
		$this->assertSame( 1, substr_count( $html, 'id="perfbis-css"' ) );
		$this->assertSame( 0, $ours, 'No query of ours.' );
		$html = substr( $html, (int) strpos( $html, 'id="perfbis-form"' ) ); // WooCommerce's own table names every child.

		$this->assertSame( 2, substr_count( $html, 'class="perfbis-form"' ) );
		$this->assertSame( 1, substr_count( $html, 'id="perfbis-form"' ) );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertLessThan( strpos( $html, 'Child E' ), strpos( $html, 'Child A' ) );
		foreach ( array( 'B', 'C', 'D' ) as $name ) {
			$this->assertStringNotContainsString( 'Child ' . $name, $html );
		}
		foreach ( array( $a, $e ) as $id ) {
			$this->assertStringContainsString( 'name="perfbis_product" value="' . $id . '"', $html );
			$this->assertStringContainsString( 'name="perfbis_sig" value="' . Guard::signature( $id ) . '"', $html );
			$this->assertStringContainsString( 'id="perfbis-email-' . $id . '"', $html );
			$this->assertStringContainsString( 'for="perfbis-email-' . $id . '"', $html );
			$this->assertStringContainsString( 'id="perfbis-field-' . $id . '"', $html );
		}
		$this->assertSame( 2, substr_count( $html, 'name="perfbis_group" value="' . $group->get_id() . '"' ) );
		$this->assertSame( 2, substr_count( $html, '<legend>' ) );
	}

	public function test_limit() {
		$ids = array();
		for ( $i = 1; $i <= 12; $i++ ) {
			$ids[] = $this->child( 'Child ' . $i );
		}
		$group = $this->group( $ids );
		$this->assertSame( 10, substr_count( $this->summary( $group ), 'class="perfbis-form"' ) );
		$this->assertStringNotContainsString( 'value="' . $ids[10] . '"', $this->summary( $group ) );

		$three = fn() => 3;
		add_filter( 'perfbis_group_form_limit', $three );
		$html  = $this->summary( $group );
		$this->assertSame( 3, substr_count( $html, 'class="perfbis-form"' ) );
		$this->assertStringContainsString( 'name="perfbis_product" value="' . $ids[2] . '"', $html );
		$this->assertStringNotContainsString( 'name="perfbis_product" value="' . $ids[3] . '"', $html );
		remove_filter( 'perfbis_group_form_limit', $three );

		foreach ( array( 0, 'x' ) as $bad ) {
			$filter = fn() => $bad;
			add_filter( 'perfbis_group_form_limit', $filter );
			$this->assertSame( 10, Grouped::limit() );
			$this->assertSame( 10, substr_count( $this->summary( $group ), 'class="perfbis-form"' ) );
			remove_filter( 'perfbis_group_form_limit', $filter );
		}
	}

	public function test_nothing_to_show() {
		$in_stock = $this->group( array( $this->child( 'In', 'instock' ), $this->child( 'In 2', 'instock' ) ) );
		$this->assertStringNotContainsString( 'perfbis', $this->summary( $in_stock ) );
		$this->assertStringNotContainsString( 'perfbis', $this->summary( $this->group( array() ) ) );

		$out = $this->group( array( $this->child( 'Out' ) ) );
		$this->assertStringContainsString( 'perfbis-form', $this->summary( $out ) );
		update_option( Settings::OPTION, array( 'sending' => false ) );
		$html = $this->summary( $out );
		$this->assertStringNotContainsString( 'perfbis', $html );
	}

	public function test_arrival_line_inside_the_child_fieldset() {
		$a = $this->child( 'Child A' );
		$b = $this->child( 'Child B' );
		update_post_meta( $a, Arrival::META, 'Mid-March' );
		$html = $this->summary( $this->group( array( $a, $b ) ) );
		$html = substr( $html, (int) strpos( $html, 'id="perfbis-form"' ) );
		$this->assertSame( 1, substr_count( $html, 'perfbis-arrival' ) );
		$this->assertMatchesRegularExpression( '#<legend>Child A</legend>\s*<p class="perfbis-arrival">Mid-March</p>#', $html );
	}
}
