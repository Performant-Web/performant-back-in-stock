<?php
/**
 * Shared set-up for the Lifecycle and uninstall tests.
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\StockWatcher;
use WP_UnitTestCase;

/**
 * Creates real tables (the suite's temporary tables are invisible to SHOW TABLES) and cleans up by hand:
 * CREATE and DROP TABLE commit the test's transaction, so the rollback can't undo them.
 */
abstract class LifecycleTestCase extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		StockWatcher::forget_request_state(); // Each test is a new request.
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce (Action Scheduler).' );
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->clean_up();
	}

	public function tear_down() {
		$this->clean_up();
		parent::tear_down();
	}

	/**
	 * Remove everything of ours on the current site.
	 */
	protected function clean_up(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table_name() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- test clean-up of our own table.
		foreach ( Lifecycle::OPTIONS as $option ) {
			delete_option( $option );
		}
		delete_option( 'perfbis_state' );
		delete_transient( 'perfbis_hour' );
		as_unschedule_all_actions( '', array(), Lifecycle::GROUP );
	}

	/**
	 * Whether our table exists on the current site.
	 */
	protected function table_exists(): bool {
		global $wpdb;
		$table = Lifecycle::table_name();
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test.
	}

	/**
	 * Number of pending perfbis_expire actions of our group.
	 */
	protected function pending_actions(): int {
		return count(
			as_get_scheduled_actions(
				array(
					'group'    => Lifecycle::GROUP,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => -1,
				),
				'ids'
			)
		);
	}
}
