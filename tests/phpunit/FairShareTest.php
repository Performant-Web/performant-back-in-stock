<?php
/**
 * FairShare (SPEC F12).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\FairShare;
use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Signups;
use WC_Product_Simple;

/**
 * Covers how many of the waiting rows become due on a return, and which.
 */
class FairShareTest extends LifecycleTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'test-secret' );
		update_option( 'perfbis_settings', array( 'fair_sending' => 1 ) );
	}

	/**
	 * A product object that reports the given stock, whatever WooCommerce would accept on save.
	 *
	 * @param bool  $managed  Whether stock is managed.
	 * @param mixed $quantity What get_stock_quantity() returns.
	 */
	private function stub( bool $managed, $quantity ): WC_Product_Simple {
		return new class( $managed, $quantity ) extends WC_Product_Simple {
			/**
			 * Whether stock is managed.
			 *
			 * @var bool
			 */
			private bool $managed;
			/**
			 * The reported quantity.
			 *
			 * @var mixed
			 */
			private $quantity;
			public function __construct( bool $managed, $quantity ) {
				parent::__construct();
				$this->managed  = $managed;
				$this->quantity = $quantity;
			}
			public function managing_stock() {
				return $this->managed;
			}
			public function get_stock_quantity( $context = 'view' ) {
				return $this->quantity;
			}
		};
	}

	private function pid(): int {
		static $n = 7000;
		return ++$n;
	}

	private function waiting( int $id, int $n = 10, bool $same_time = false ): void {
		global $wpdb;
		for ( $i = 0; $i < $n; $i++ ) {
			Signups::add( $id, $id, "p{$id}n{$i}@example.com", 1 );
		}
		// Oldest last by insertion, so the order is by consent time and not by id.
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE product_id = %d ORDER BY id', Signups::table(), $id ) ); // phpcs:ignore WordPress.DB -- a test.
		foreach ( $rows as $i => $row ) {
			$time = gmdate( 'Y-m-d H:i:s', 1700000000 + ( $same_time ? 0 : $i * 60 ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET consent_at = %s WHERE id = %d', Signups::table(), $time, $row ) ); // phpcs:ignore WordPress.DB -- a test.
		}
	}

	/**
	 * Waiting rows' state by index in id order.
	 *
	 * @param int $id Product ID.
	 * @return string[]
	 */
	private function states( int $id ): array {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( 'SELECT state FROM %i WHERE product_id = %d ORDER BY id', Signups::table(), $id ) ); // phpcs:ignore WordPress.DB -- a test.
	}

	public function test_oldest_rows_by_consent_time_become_due() {
		global $wpdb;
		$id = $this->pid();
		$this->waiting( $id );
		// Make the first inserted row the newest: consent order differs from id order.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET consent_at = %s ORDER BY id LIMIT 1', Signups::table(), '2030-01-01 00:00:00' ) ); // phpcs:ignore WordPress.DB -- a test.
		$this->assertSame( 4, FairShare::make_due( $id, $this->stub( true, 4 ) ) );
		$this->assertSame(
			array( 'waiting', 'due', 'due', 'due', 'due', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting' ),
			$this->states( $id )
		);
	}

	public function test_same_consent_time_goes_by_id() {
		$id = $this->pid();
		$this->waiting( $id, 10, true );
		FairShare::make_due( $id, $this->stub( true, 4 ) );
		$this->assertSame(
			array( 'due', 'due', 'due', 'due', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting', 'waiting' ),
			$this->states( $id )
		);
	}

	public function test_unmanaged_or_odd_quantity_makes_everyone_due() {
		$cases = array(
			'unmanaged' => $this->stub( false, 4 ),
			'null'      => $this->stub( true, null ),
			'zero'      => $this->stub( true, 0 ),
			'negative'  => $this->stub( true, -2 ),
			'fraction'  => $this->stub( true, 2.5 ),
		);
		foreach ( $cases as $name => $product ) {
			$id = $this->pid();
			$this->waiting( $id );
			FairShare::make_due( $id, $product );
			$this->assertSame( array( 'due' ), array_unique( $this->states( $id ) ), $name );
		}
	}

	public function test_setting_off_makes_everyone_due() {
		update_option( 'perfbis_settings', array( 'fair_sending' => 0 ) );
		$id = $this->pid();
		$this->waiting( $id );
		FairShare::make_due( $id, $this->stub( true, 4 ) );
		$this->assertSame( array( 'due' ), array_unique( $this->states( $id ) ) );
	}

	public function test_second_return_takes_the_next_oldest_waiting_rows() {
		$id = $this->pid();
		$this->waiting( $id );
		FairShare::make_due( $id, $this->stub( true, 4 ) );
		FairShare::make_due( $id, $this->stub( true, 3 ) );
		$this->assertSame(
			array( 'due', 'due', 'due', 'due', 'due', 'due', 'due', 'waiting', 'waiting', 'waiting' ),
			$this->states( $id )
		);
	}
}
