<?php
/**
 * StockWatcher (SPEC F4, §10).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Settings;
use Performant\BackInStock\Signups;
use Performant\BackInStock\StockWatcher;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * Covers what a stock-status change does to waiting rows.
 */
class StockWatcherTest extends LifecycleTestCase {

	/**
	 * Calls to mail or HTTP.
	 *
	 * @var int
	 */
	private int $outbound = 0;

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'test-secret' );
		as_unschedule_all_actions( StockWatcher::HOOK, null, StockWatcher::GROUP );
		$this->outbound = 0;
		$count          = function () {
			++$this->outbound;
			return true;
		};
		add_filter( 'pre_wp_mail', $count );
		add_filter( 'pre_http_request', $count );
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

	private function variations( string $owner_status = 'publish' ): array {
		$owner = new WC_Product_Variable();
		$owner->set_name( 'Var' );
		$owner->set_status( $owner_status );
		$owner->save();
		$out = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $owner->get_id() );
			$v->set_manage_stock( false );
			$v->set_stock_status( 'outofstock' );
			$v->save();
			$out[] = $v;
		}
		return array( $owner, $out );
	}

	private function waiting( int $id, int $owner, int $n = 3 ): void {
		for ( $i = 0; $i < $n; $i++ ) {
			Signups::add( $id, $owner, "p{$id}n{$i}@example.com", 1 );
		}
	}

	private function states( int $id ): array {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( 'SELECT state FROM %i WHERE product_id = %d', Signups::table(), $id ) ); // phpcs:ignore WordPress.DB -- a test.
	}

	private function pending(): int {
		$args = array(
			'hook'   => StockWatcher::HOOK,
			'group'  => StockWatcher::GROUP,
			'status' => \ActionScheduler_Store::STATUS_PENDING,
		);
		return count( as_get_scheduled_actions( $args, 'ids' ) );
	}

	public function test_simple_product_rows_become_due() {
		global $wpdb;
		$p = $this->simple();
		$this->waiting( $p->get_id(), $p->get_id() );
		wc_update_product_stock_status( $p->get_id(), 'instock' );
		$this->assertSame( array( 'due', 'due', 'due' ), $this->states( $p->get_id() ) );
		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE next_try_at IS NULL', Signups::table() ) ) ); // phpcs:ignore WordPress.DB -- a test.
		$this->assertSame( 1, $this->pending() );
		$this->assertSame( 0, $this->outbound );
	}

	public function test_variation_rows_only_for_that_variation() {
		list( $owner, $vars ) = $this->variations();
		$this->waiting( $vars[0]->get_id(), $owner->get_id() );
		$this->waiting( $vars[1]->get_id(), $owner->get_id(), 1 );
		wc_update_product_stock_status( $vars[0]->get_id(), 'instock' );
		$this->assertSame( array( 'due', 'due', 'due' ), $this->states( $vars[0]->get_id() ) );
		$this->assertSame( array( 'waiting' ), $this->states( $vars[1]->get_id() ) );
		$this->assertSame( 1, $this->pending() );
		$this->assertSame( 0, $this->outbound );
	}

	public function test_other_statuses_do_nothing() {
		$p = $this->simple( 'instock' );
		$this->waiting( $p->get_id(), $p->get_id() );
		wc_update_product_stock_status( $p->get_id(), 'onbackorder' );
		wc_update_product_stock_status( $p->get_id(), 'outofstock' );
		$this->assertSame( array( 'waiting', 'waiting', 'waiting' ), $this->states( $p->get_id() ) );
		$this->assertSame( 0, $this->pending() );
	}

	public function test_private_product_and_draft_parent_keep_rows_waiting() {
		$p = $this->simple( 'outofstock', 'private' );
		$this->waiting( $p->get_id(), $p->get_id(), 1 );
		wc_update_product_stock_status( $p->get_id(), 'instock' );
		$this->assertSame( array( 'waiting' ), $this->states( $p->get_id() ) );

		list( $owner, $vars ) = $this->variations( 'draft' );
		$this->waiting( $vars[0]->get_id(), $owner->get_id(), 1 );
		wc_update_product_stock_status( $vars[0]->get_id(), 'instock' );
		$this->assertSame( array( 'waiting' ), $this->states( $vars[0]->get_id() ) );
		$this->assertSame( 0, $this->pending() );
	}

	public function test_twice_leaves_one_action_and_no_rows_schedules_nothing() {
		$p = $this->simple();
		$this->waiting( $p->get_id(), $p->get_id(), 1 );
		wc_update_product_stock_status( $p->get_id(), 'instock' );
		wc_update_product_stock_status( $p->get_id(), 'instock' );
		$this->assertSame( 1, $this->pending() );

		as_unschedule_all_actions( StockWatcher::HOOK, null, StockWatcher::GROUP );
		$q = $this->simple();
		wc_update_product_stock_status( $q->get_id(), 'instock' );
		$this->assertSame( 0, $this->pending() );
	}

	private function run_due_now(): bool {
		$next = as_next_scheduled_action( StockWatcher::HOOK, null, StockWatcher::GROUP );
		return true === $next || ( is_int( $next ) && $next <= time() );
	}

	public function test_future_retry_pending_does_not_stop_a_run_now() {
		as_schedule_single_action( time() + HOUR_IN_SECONDS, StockWatcher::HOOK, array(), StockWatcher::GROUP );
		StockWatcher::schedule_send();
		$this->assertTrue( $this->run_due_now() );
		$this->assertSame( 2, $this->pending() );
	}

	public function test_run_due_now_or_earlier_is_not_duplicated() {
		as_schedule_single_action( time(), StockWatcher::HOOK, array(), StockWatcher::GROUP );
		StockWatcher::schedule_send();
		$this->assertSame( 1, $this->pending() );
	}

	public function test_restock_with_future_retry_pending_makes_a_run_due_now_and_sends_nothing() {
		as_schedule_single_action( time() + HOUR_IN_SECONDS, StockWatcher::HOOK, array(), StockWatcher::GROUP );
		$p = $this->simple();
		$this->waiting( $p->get_id(), $p->get_id(), 2 );
		wc_update_product_stock_status( $p->get_id(), 'instock' );
		$this->assertSame( array( 'due', 'due' ), $this->states( $p->get_id() ) );
		$this->assertTrue( $this->run_due_now() );
		$this->assertSame( 2, $this->pending() );
		$this->assertSame( 0, $this->outbound );
	}

	public function test_import_of_50_products_costs_two_queries_each() {
		$ids = array();
		for ( $i = 0; $i < 50; $i++ ) {
			$p = $this->simple();
			$this->waiting( $p->get_id(), $p->get_id(), 1 );
			$ids[] = $p->get_id();
		}
		StockWatcher::schedule_send(); // The first product of an import creates the action once; the rest find it.
		$ours  = 0;
		$count = function ( $sql ) use ( &$ours ) {
			// The test site runs Action Scheduler's migration store, which also asks the legacy posts store.
			if ( str_contains( $sql, "post_type='scheduled-action'" ) ) {
				return $sql;
			}
			foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
				if ( isset( $frame['file'] ) && str_starts_with( $frame['file'], PERFBIS_DIR . '/src/' ) ) {
					++$ours;
					break;
				}
			}
			return $sql;
		};
		Settings::get(); // The first read of a missing option asks the database once.
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id ); // Loaded before counting, as in an import.
			add_filter( 'query', $count );
			do_action( 'woocommerce_product_set_stock_status', $id, 'instock', $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's hook.
			remove_filter( 'query', $count );
		}
		$this->assertLessThanOrEqual( 100, $ours );
		$this->assertSame( 1, $this->pending() );
	}

	public function test_fair_sending_costs_two_queries_and_sends_nothing() {
		update_option( 'perfbis_settings', array( 'fair_sending' => 1 ) );
		$p = $this->simple();
		$p->set_manage_stock( true );
		$p->set_stock_quantity( 4 );
		$p->save();
		update_post_meta( $p->get_id(), '_stock_status', 'outofstock' ); // Saving 4 units made it instock; it is returning now.
		$this->waiting( $p->get_id(), $p->get_id(), 10 );
		$product = wc_get_product( $p->get_id() );
		StockWatcher::schedule_send(); // The action is created once; the rest find it.
		$ours  = 0;
		$seen  = array();
		$count = function ( $sql ) use ( &$ours, &$seen ) {
			// Our two queries; Action Scheduler's own "is a run pending?" lookup is F4's and is not counted.
			if ( str_contains( $sql, 'actionscheduler_' ) || str_contains( $sql, "post_type='scheduled-action'" ) ) {
				return $sql;
			}
			foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
				if ( isset( $frame['file'] ) && str_starts_with( $frame['file'], PERFBIS_DIR . '/src/' ) ) {
					++$ours;
					$seen[] = $sql;
					break;
				}
			}
			return $sql;
		};
		add_filter( 'query', $count );
		do_action( 'woocommerce_product_set_stock_status', $p->get_id(), 'instock', $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's hook.
		remove_filter( 'query', $count );
		$this->assertLessThanOrEqual( 2, $ours, implode( "\n", $seen ) );
		$this->assertCount( 4, array_filter( $this->states( $p->get_id() ), fn( $s ) => 'due' === $s ) );
		$this->assertSame( 0, $this->outbound );
	}
}
