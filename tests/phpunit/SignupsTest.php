<?php
/**
 * Signups: address key, insert without duplicates, the guard's counts (SPEC F3, §6, §9).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Signups;

/**
 * Covers the signup side of Signups.
 */
class SignupsTest extends LifecycleTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'test-secret' );
	}

	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Signups::table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB -- a test.
	}

	public function test_add_stores_one_row() {
		$this->assertTrue( Signups::add( 12, 10, 'a@example.com', 3 ) );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( '12', $rows[0]['product_id'] );
		$this->assertSame( '10', $rows[0]['parent_id'] );
		$this->assertSame( 'a@example.com', $rows[0]['email'] );
		$this->assertSame( Signups::email_key( 'a@example.com' ), $rows[0]['email_key'] );
		$this->assertSame( 'waiting', $rows[0]['state'] );
		$this->assertSame( '0', $rows[0]['tries'] );
		$this->assertSame( '3', $rows[0]['consent_version'] );
		$this->assertLessThanOrEqual( 1, abs( time() - strtotime( $rows[0]['consent_at'] . ' UTC' ) ) );
	}

	public function test_duplicates_add_nothing() {
		$this->assertTrue( Signups::add( 5, 5, 'A@Example.com', 1 ) );
		$this->assertFalse( Signups::add( 5, 5, 'A@Example.com', 1 ) );
		$this->assertFalse( Signups::add( 5, 5, 'a@example.com', 1 ) );
		$this->assertCount( 1, $this->rows() );
	}

	public function test_other_product_or_address_makes_a_row() {
		$this->assertTrue( Signups::add( 5, 5, 'a@example.com', 1 ) );
		$this->assertTrue( Signups::add( 6, 6, 'a@example.com', 1 ) );
		$this->assertTrue( Signups::add( 5, 5, 'b@example.com', 1 ) );
		$this->assertCount( 3, $this->rows() );
	}

	public function test_email_key() {
		$key = Signups::email_key( 'a@example.com' );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $key );
		$this->assertSame( $key, Signups::email_key( '  A@EXAMPLE.com ' ) );
		update_option( 'perfbis_secret', 'other-secret' );
		$this->assertNotSame( $key, Signups::email_key( 'a@example.com' ) );
		Signups::add( 5, 5, 'a@example.com', 1 );
		foreach ( $this->rows() as $row ) {
			$this->assertStringNotContainsString( 'example', $row['email_key'] );
		}
	}

	public function test_guard_counts_in_one_query() {
		global $wpdb;
		foreach ( array( 1, 2, 3 ) as $product ) {
			foreach ( array( 'a', 'b', 'c', 'd' ) as $name ) {
				Signups::add( $product, $product, $name . '@example.com', 1 );
			}
		}
		$before = $wpdb->num_queries;
		$counts = Signups::guard_counts( 2, Signups::email_key( 'b@example.com' ) );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame(
			array(
				'exists'  => true,
				'product' => 4,
				'total'   => 12,
				'address' => 3,
			),
			$counts
		);
		$none = Signups::guard_counts( 9, Signups::email_key( 'z@example.com' ) );
		$this->assertSame(
			array(
				'exists'  => false,
				'product' => 0,
				'total'   => 12,
				'address' => 0,
			),
			$none
		);
	}

	public function test_plus_sign_is_kept() {
		$this->assertTrue( Signups::add( 5, 5, 'a+b@example.com', 1 ) );
		$this->assertSame( 'a+b@example.com', $this->rows()[0]['email'] );
		$this->assertSame( Signups::email_key( 'a+b@example.com' ), $this->rows()[0]['email_key'] );
	}

	public function test_missing_table() {
		$this->clean_up();
		$this->assertFalse( Signups::add( 5, 5, 'a@example.com', 1 ) );
		$this->assertSame(
			array(
				'exists'  => false,
				'product' => 0,
				'total'   => 0,
				'address' => 0,
			),
			Signups::guard_counts( 5, Signups::email_key( 'a@example.com' ) )
		);
	}

	public function test_make_due_is_one_query_and_counts_changes() {
		global $wpdb;
		Signups::add( 7, 7, 'a@example.com', 1 );
		Signups::add( 7, 7, 'b@example.com', 1 );
		Signups::add( 8, 8, 'a@example.com', 1 );
		$before = $wpdb->num_queries;
		$this->assertSame( 2, Signups::make_due( 7 ) );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( 0, Signups::make_due( 7 ) );
		$states = wp_list_pluck( $this->rows(), 'state', 'product_id' );
		$this->assertSame( 'due', $states['7'] );
		$this->assertSame( 'waiting', $states['8'] );
	}
}
