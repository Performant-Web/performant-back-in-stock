<?php
/**
 * Form\Guard (SPEC F3, §6 rule 9, §9).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Form\Guard;
use Performant\BackInStock\Settings;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WC_Product_Grouped;

require_once __DIR__ . '/LabType.php';

/**
 * Covers the guard's checks.
 */
class GuardTest extends LifecycleTestCase {

	public function set_up() {
		parent::set_up();
		update_option( 'perfbis_secret', 'test-secret' );
		update_option( Settings::OPTION, array( 'sending' => true ) );
		delete_transient( Guard::HOUR_KEY );
	}

	private function simple( string $stock = 'outofstock', string $status = 'publish' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Thing' );
		$product->set_status( $status );
		$product->set_manage_stock( false );
		$product->set_stock_status( $stock );
		$product->save();
		return $product;
	}

	private function variation( string $parent_status = 'publish' ): WC_Product_Variation {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Var' );
		$parent->set_status( $parent_status );
		$parent->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_status( 'publish' );
		$variation->set_manage_stock( false );
		$variation->set_stock_status( 'outofstock' );
		$variation->save();
		return $variation;
	}

	public function test_signature_days() {
		$today = intdiv( time(), DAY_IN_SECONDS );
		$this->assertTrue( Guard::signature_ok( 7, Guard::signature( 7 ) ) );
		$this->assertTrue( Guard::signature_ok( 7, Guard::signature( 7, $today - 1 ) ) );
		$this->assertFalse( Guard::signature_ok( 7, Guard::signature( 7, $today - 2 ) ) );
		$this->assertFalse( Guard::signature_ok( 8, Guard::signature( 7 ) ) );
		$this->assertFalse( Guard::signature_ok( 7, '' ) );
		$this->assertFalse( Guard::signature_ok( 7, str_repeat( 'a1', 32 ) ) );
	}

	public function test_is_bot() {
		$this->assertTrue( Guard::is_bot( array( 'perfbis_field' => 'x' ) ) );
		$this->assertFalse( Guard::is_bot( array() ) );
		$this->assertFalse( Guard::is_bot( array( 'perfbis_field' => '' ) ) );
		$this->assertFalse( Guard::is_bot( array( 'perfbis_field' => '  ' ) ) );
	}

	public function test_offerable_products() {
		$this->assertNotNull( Guard::offerable( $this->simple()->get_id() ) );
		$variation = $this->variation();
		$this->assertSame( $variation->get_id(), Guard::offerable( $variation->get_id() )->get_id() );
	}

	public function test_types() {
		$default = array( 'simple', 'variation' );
		$this->assertSame( $default, Guard::types() );
		foreach ( array( 'x', array(), array( 0, '' ) ) as $bad ) {
			$filter = fn() => $bad;
			add_filter( 'perfbis_product_types', $filter );
			$this->assertSame( $default, Guard::types() );
			remove_filter( 'perfbis_product_types', $filter );
		}
		$add = fn( $types ) => array_merge( $types, array( ' perfbis_lab_type ', 'perfbis_lab_type', 'variable', 'grouped', 'external' ) );
		add_filter( 'perfbis_product_types', $add );
		$this->assertSame( array( 'simple', 'variation', 'perfbis_lab_type' ), Guard::types() );
		remove_filter( 'perfbis_product_types', $add );
	}

	public function test_lab_type_offerable_only_when_listed() {
		LabType::register();
		$id = LabType::make()->get_id();
		$this->assertNull( Guard::offerable( $id ) );
		$add = fn( $types ) => array_merge( $types, array( LabType::TYPE ) );
		add_filter( 'perfbis_product_types', $add );
		$this->assertNotNull( Guard::offerable( $id ) );
		remove_filter( 'perfbis_product_types', $add );
	}

	public function test_signature_is_for_one_child() {
		$a = $this->simple()->get_id();
		$e = $this->simple()->get_id();
		$this->assertFalse( Guard::signature_ok( $a, Guard::signature( $e ) ) );
		$this->assertTrue( Guard::signature_ok( $a, Guard::signature( $a ) ) );
	}

	public function test_not_offerable() {
		$id = $this->simple()->get_id();
		$this->assertNull( Guard::offerable( $this->simple( 'instock' )->get_id() ) );
		$this->assertNull( Guard::offerable( $this->simple( 'onbackorder' )->get_id() ) );
		$this->assertNull( Guard::offerable( $this->simple( 'outofstock', 'private' )->get_id() ) );
		$this->assertNull( Guard::offerable( $this->variation( 'draft' )->get_id() ) );
		$this->assertNull( Guard::offerable( 0 ) );
		$this->assertNull( Guard::offerable( self::factory()->post->create() ) );

		$variable = new WC_Product_Variable();
		$variable->set_stock_status( 'outofstock' );
		$variable->save();
		$this->assertNull( Guard::offerable( $variable->get_id() ) );
		$grouped = new WC_Product_Grouped();
		$grouped->save();
		$this->assertNull( Guard::offerable( $grouped->get_id() ) );

		add_filter( 'perfbis_show_form', '__return_false' );
		$this->assertNull( Guard::offerable( $id ) );
		remove_filter( 'perfbis_show_form', '__return_false' );

		update_option( Settings::OPTION, array( 'sending' => false ) );
		$this->assertNull( Guard::offerable( $id ) );
	}

	public function test_within_limits() {
		$ok = array(
			'exists'  => false,
			'product' => 999,
			'total'   => 49999,
			'address' => 4,
		);
		$this->assertTrue( Guard::within_limits( $ok, 119 ) );
		$this->assertFalse( Guard::within_limits( array_merge( $ok, array( 'product' => 1000 ) ), 0 ) );
		$this->assertFalse( Guard::within_limits( array_merge( $ok, array( 'total' => 50000 ) ), 0 ) );
		$this->assertFalse( Guard::within_limits( array_merge( $ok, array( 'address' => 5 ) ), 0 ) );
		$this->assertFalse( Guard::within_limits( $ok, 120 ) );
	}

	/**
	 * A filter result with one good and two bad values.
	 */
	public function odd_limits(): array {
		return array(
			'per_product' => 2,
			'total'       => 0,
			'per_address' => 'x',
		);
	}

	public function test_limits_filter() {
		$set = array( $this, 'odd_limits' );
		add_filter( 'perfbis_limits', $set );
		$limits = Guard::limits();
		remove_filter( 'perfbis_limits', $set );
		$this->assertSame( 2, $limits['per_product'] );
		$this->assertSame( 50000, $limits['total'] );
		$this->assertSame( 5, $limits['per_address'] );
		$this->assertSame( 120, $limits['per_hour'] );

		add_filter( 'perfbis_limits', $set );
		$counts = array(
			'exists'  => false,
			'product' => 2,
			'total'   => 2,
			'address' => 0,
		);
		$this->assertFalse( Guard::within_limits( $counts, 0 ) );
		remove_filter( 'perfbis_limits', $set );
	}

	public function test_hour_count() {
		$this->assertSame( 0, Guard::hour_count() );
		Guard::count_signup();
		Guard::count_signup();
		$this->assertSame( 2, Guard::hour_count() );
		$old = array(
			'hour'  => gmdate( 'YmdH', time() - HOUR_IN_SECONDS ),
			'count' => 9,
		);
		set_transient( Guard::HOUR_KEY, $old, HOUR_IN_SECONDS );
		$this->assertSame( 0, Guard::hour_count() );
		Guard::count_signup();
		$this->assertSame( 1, Guard::hour_count() );
	}
}
