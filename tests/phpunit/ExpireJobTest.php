<?php
/**
 * Jobs\ExpireJob (SPEC F5, §6 3, §9, §10, §14).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Jobs\ExpireJob;
use Performant\BackInStock\Jobs\Log;
use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Signups;

/**
 * Covers one run of the daily expiry.
 */
class ExpireJobTest extends LifecycleTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'test-secret' );
		delete_option( 'perfbis_log' );
	}

	/**
	 * Insert a row with a given consent time and state, straight into the table.
	 *
	 * @param string $consent_at Mysql time, UTC.
	 * @param string $state      waiting, due or sending.
	 * @param string $tag        Makes the address and key unique.
	 */
	private function insert( string $consent_at, string $state, string $tag ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test seeds our own table.
			Signups::table(),
			array(
				'product_id'      => 7,
				'parent_id'       => 7,
				'email'           => "{$tag}@example.com",
				'email_key'       => hash( 'sha256', $tag ),
				'state'           => $state,
				'tries'           => 0,
				'consent_at'      => $consent_at,
				'consent_version' => 1,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%d' )
		);
	}

	/**
	 * Insert $n old waiting rows in one statement, for the batch tests.
	 *
	 * @param int $n Rows to add.
	 */
	private function insert_many_old( int $n ): void {
		global $wpdb;
		$old = gmdate( 'Y-m-d H:i:s', strtotime( '-13 months' ) );
		for ( $start = 0; $start < $n; $start += 500 ) {
			$values = array();
			$end    = min( $n, $start + 500 );
			for ( $i = $start; $i < $end; $i++ ) {
				$values[] = $wpdb->prepare( '(%d, %d, %s, %s, %s, 0, %s, 1)', 7, 7, "bulk{$i}@example.com", hash( 'sha256', "bulk{$i}" ), 'waiting', $old ); // phpcs:ignore WordPress.DB.PreparedSQL -- placeholders are in each piece.
			}
			$wpdb->query( 'INSERT INTO ' . Signups::table() . ' (product_id, parent_id, email, email_key, state, tries, consent_at, consent_version) VALUES ' . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- built from prepared pieces.
		}
	}

	private function remaining(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Signups::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- a test count.
	}

	/**
	 * Pending one-off perfbis_expire actions (the daily one is recurring).
	 *
	 * @return array<int, int> Unix times.
	 */
	private function pending_single_times(): array {
		$actions = as_get_scheduled_actions(
			array(
				'hook'     => 'perfbis_expire',
				'group'    => Lifecycle::GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => -1,
			)
		);
		$times   = array();
		foreach ( $actions as $action ) {
			if ( ! $action->get_schedule()->is_recurring() ) {
				$times[] = $action->get_schedule()->get_date()->getTimestamp();
			}
		}
		return $times;
	}

	public function test_deletes_only_rows_older_than_twelve_months() {
		$this->insert( gmdate( 'Y-m-d H:i:s', strtotime( '-13 months' ) ), 'waiting', 'old-waiting' );
		$this->insert( gmdate( 'Y-m-d H:i:s', strtotime( '-13 months' ) ), 'due', 'old-due' );
		$this->insert( gmdate( 'Y-m-d H:i:s', strtotime( '-13 months' ) ), 'sending', 'old-sending' );
		$this->insert( gmdate( 'Y-m-d H:i:s', strtotime( '-11 months' ) ), 'waiting', 'young-waiting' );

		ExpireJob::run();

		global $wpdb;
		$left = $wpdb->get_col( 'SELECT email FROM ' . Signups::table() . ' ORDER BY id' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- a test read.
		$this->assertSame( array( 'old-sending@example.com', 'young-waiting@example.com' ), $left );
	}

	public function test_2500_old_rows_go_in_one_run_and_log_one_entry_without_an_address() {
		$this->insert_many_old( 2500 );
		$this->insert( gmdate( 'Y-m-d H:i:s' ), 'waiting', 'recent' );

		ExpireJob::run();

		$this->assertSame( 1, $this->remaining() );
		$entries = array_values(
			array_filter(
				Log::recent( 10 ),
				static function ( $entry ) {
					return 'expired' === $entry['event'];
				}
			)
		);
		$this->assertCount( 1, $entries );
		$this->assertSame( 2500, $entries[0]['count'] );
		$this->assertSame( 0, $entries[0]['product_id'] );
		$this->assertStringNotContainsString( '@', wp_json_encode( Log::recent( 10 ) ) );
	}

	public function test_out_of_time_after_one_batch_schedules_one_single_run() {
		$this->insert_many_old( 2500 );

		ExpireJob::run( 0 );

		$this->assertSame( 1500, $this->remaining() );
		$times = $this->pending_single_times();
		$this->assertCount( 1, $times );
		$this->assertEqualsWithDelta( time() + 60, $times[0], 5 );
	}

	public function test_nothing_old_deletes_nothing_and_logs_nothing() {
		$this->insert( gmdate( 'Y-m-d H:i:s' ), 'waiting', 'recent' );

		ExpireJob::run();

		$this->assertSame( 1, $this->remaining() );
		$this->assertSame( array(), Log::recent( 10 ) );
	}
}
