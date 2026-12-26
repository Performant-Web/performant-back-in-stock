<?php
/**
 * Jobs\SendJob (SPEC F5, §6 1, 2, 3, 7, 12, §10).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Jobs\Log;
use Performant\BackInStock\Jobs\SendJob;
use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Signups;
use Performant\BackInStock\StockWatcher;
use WC_Product_Simple;

/**
 * Covers one sender run.
 */
class SendJobTest extends LifecycleTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'test-secret' );
		update_option( 'perfbis_settings', array( 'sending' => 1 ) );
		delete_option( 'perfbis_log' );
		as_unschedule_all_actions( StockWatcher::HOOK, null, StockWatcher::GROUP );
		reset_phpmailer_instance();
	}

	public function tear_down() {
		reset_phpmailer_instance();
		parent::tear_down();
	}

	private function product( string $stock = 'instock' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Thing' );
		$product->set_status( 'publish' );
		$product->set_manage_stock( false );
		$product->set_stock_status( $stock );
		$product->save();
		return $product;
	}

	private function due( int $id, int $n, int $owner = 0 ): array {
		global $wpdb;
		$emails = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$emails[] = "p{$id}n{$i}@example.com";
			Signups::add( $id, $owner ? $owner : $id, end( $emails ), 1 );
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = %s, next_try_at = %s WHERE product_id = %d', Signups::table(), 'due', gmdate( 'Y-m-d H:i:s', time() - 5 ), $id ) ); // phpcs:ignore WordPress.DB -- a test.
		return $emails;
	}

	private function rows(): array {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . Signups::table() . ' ORDER BY id', ARRAY_A ); // phpcs:ignore WordPress.DB -- a test.
	}

	private function sent(): int {
		return count( tests_retrieve_phpmailer_instance()->mock_sent );
	}

	private function make_mail_fail(): void {
		add_filter( 'pre_wp_mail', '__return_false' );
	}

	private function pending_times(): array {
		$actions = as_get_scheduled_actions(
			array(
				'hook'   => StockWatcher::HOOK,
				'group'  => StockWatcher::GROUP,
				'status' => \ActionScheduler_Store::STATUS_PENDING,
			)
		);
		return array_map(
			static function ( $a ) {
				return $a->get_schedule()->get_date()->getTimestamp();
			},
			array_values( $actions )
		);
	}

	private function backdate(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET next_try_at = %s WHERE state = %s', Signups::table(), gmdate( 'Y-m-d H:i:s', time() - 5 ), 'due' ) ); // phpcs:ignore WordPress.DB -- a test.
	}

	public function test_twenty_per_run_and_next_run_in_a_minute() {
		$p = $this->product();
		$this->due( $p->get_id(), 25 );
		SendJob::run();
		$this->assertSame( 20, $this->sent() );
		$this->assertCount( 5, $this->rows() );
		$times = $this->pending_times();
		$this->assertCount( 1, $times );
		$this->assertEqualsWithDelta( time() + 60, $times[0], 5 );
	}

	public function test_hundred_rows_take_five_runs() {
		$p = $this->product();
		$this->due( $p->get_id(), 100 );
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertCount( 100 - 20 * $i, $this->rows() );
			SendJob::run();
		}
		$this->assertCount( 0, $this->rows() );
		$this->assertSame( 100, $this->sent() );
	}

	public function test_out_of_stock_rows_go_back_to_waiting() {
		$p = $this->product();
		$this->due( $p->get_id(), 3 );
		$p->set_stock_status( 'outofstock' );
		$p->save();
		SendJob::run();
		$this->assertSame( 0, $this->sent() );
		$this->assertSame( array( 'waiting', 'waiting', 'waiting' ), wp_list_pluck( $this->rows(), 'state' ) );
		$this->assertSame( 'returned', Log::recent( 1 )[0]['event'] );
	}

	public function test_failures_retry_after_an_hour_then_a_day_then_expire() {
		$p = $this->product();
		$this->due( $p->get_id(), 1 );
		$this->make_mail_fail();

		SendJob::run();
		$row = $this->rows()[0];
		$this->assertSame( '1', $row['tries'] );
		$this->assertEqualsWithDelta( time() + HOUR_IN_SECONDS, strtotime( $row['next_try_at'] . ' UTC' ), 5 );
		$this->assertEqualsWithDelta( time() + HOUR_IN_SECONDS, $this->pending_times()[0], 5 );

		$this->backdate();
		SendJob::run();
		$row = $this->rows()[0];
		$this->assertSame( '2', $row['tries'] );
		$this->assertEqualsWithDelta( time() + DAY_IN_SECONDS, strtotime( $row['next_try_at'] . ' UTC' ), 5 );

		$this->backdate();
		SendJob::run();
		$this->assertCount( 0, $this->rows() );
		$events = wp_list_pluck( Log::recent( 10 ), 'event' );
		$this->assertSame( 3, count( array_keys( $events, 'failed', true ) ) );
		$this->assertSame( 1, count( array_keys( $events, 'expired', true ) ) );
		$this->assertStringNotContainsString( '@', wp_json_encode( get_option( 'perfbis_log' ) ) );
		$this->assertSame( 3, get_option( 'perfbis_state' )['failures_in_row'] );
	}

	public function test_stale_claim_is_sent_once_and_fresh_claim_is_left() {
		global $wpdb;
		$p = $this->product();
		$this->due( $p->get_id(), 2 );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = %s, claimed_at = %s WHERE id = (SELECT id FROM (SELECT MIN(id) AS id FROM %i) t)', Signups::table(), 'sending', gmdate( 'Y-m-d H:i:s', time() - 660 ), Signups::table() ) ); // phpcs:ignore WordPress.DB -- a test.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = %s, claimed_at = %s WHERE id = (SELECT id FROM (SELECT MAX(id) AS id FROM %i) t)', Signups::table(), 'sending', gmdate( 'Y-m-d H:i:s', time() - 300 ), Signups::table() ) ); // phpcs:ignore WordPress.DB -- a test.
		SendJob::run();
		$this->assertSame( 1, $this->sent() );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'sending', $rows[0]['state'] );
	}

	public function test_two_claims_of_one_row_yield_one() {
		$p = $this->product();
		$this->due( $p->get_id(), 1 );
		$this->assertNotNull( Signups::claim_next() );
		$this->assertNull( Signups::claim_next() );
		SendJob::run();
		$this->assertSame( 0, $this->sent() );
	}

	public function test_deleted_product_deletes_row_and_sending_off_changes_nothing() {
		$p  = $this->product();
		$id = $p->get_id();
		$this->due( $id, 2 );
		update_option( 'perfbis_settings', array( 'sending' => 0 ) );
		$before = $this->rows();
		SendJob::run();
		$this->assertSame( $before, $this->rows() );
		$this->assertSame( 0, $this->sent() );

		update_option( 'perfbis_settings', array( 'sending' => 1 ) );
		$p->delete( true );
		SendJob::run();
		$this->assertCount( 0, $this->rows() );
		$this->assertSame( 0, $this->sent() );
	}

	public function test_recipients_are_rows_and_no_address_is_kept() {
		$p      = $this->product();
		$emails = $this->due( $p->get_id(), 4 );
		SendJob::run();
		$mocks = tests_retrieve_phpmailer_instance()->mock_sent;
		$this->assertCount( 4, $mocks );
		foreach ( $mocks as $mail ) {
			$this->assertCount( 1, $mail['to'] );
			$this->assertContains( $mail['to'][0][0], $emails );
		}
		$this->assertCount( 0, $this->rows() );
		$stored = wp_json_encode( array( get_option( 'perfbis_log' ), get_option( 'perfbis_state' ) ) );
		$this->assertStringNotContainsString( '@', $stored );
	}

	public function test_idle_run_is_one_query_and_no_write() {
		$queries = array();
		$count   = static function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};
		add_filter( 'query', $count );
		SendJob::run();
		remove_filter( 'query', $count );
		$this->assertCount( 1, $queries );
		$this->assertStringStartsWith( 'SELECT', $queries[0] );
	}

	public function test_fair_sending_sends_each_address_once_over_two_returns() {
		update_option(
			'perfbis_settings',
			array(
				'sending'      => 1,
				'fair_sending' => 1,
			)
		);
		$p = $this->product( 'outofstock' );
		$p->set_manage_stock( true );
		$p->set_stock_quantity( 4 );
		$p->save();
		update_post_meta( $p->get_id(), '_stock_status', 'outofstock' ); // Saving 4 units made it instock; it is returning now.
		for ( $i = 0; $i < 10; $i++ ) {
			Signups::add( $p->get_id(), $p->get_id(), "fair{$i}@example.com", 1 );
		}
		wc_update_product_stock_status( $p->get_id(), 'instock' );
		SendJob::run();
		$this->assertSame( 4, $this->sent() );

		update_post_meta( $p->get_id(), '_stock_status', 'outofstock' );
		update_post_meta( $p->get_id(), '_stock', 6 );
		wc_update_product_stock_status( $p->get_id(), 'instock' );
		SendJob::run();
		$this->assertSame( 10, $this->sent() );
		$to = array();
		foreach ( tests_retrieve_phpmailer_instance()->mock_sent as $mail ) {
			$to[] = $mail['to'][0][0];
		}
		$this->assertCount( 10, array_unique( $to ) );
	}
}
