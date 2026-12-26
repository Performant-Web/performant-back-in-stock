<?php
/**
 * Lifecycle: activation, upgrade and deactivation (SPEC §14).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Signups;

require_once __DIR__ . '/LifecycleTestCase.php';

/**
 * Covers Lifecycle::activate(), maybe_upgrade() and deactivate().
 */
class LifecycleTest extends LifecycleTestCase {

	public function test_activate_creates_the_table_options_and_schedule() {
		Lifecycle::activate();

		$this->assertTrue( $this->table_exists() );
		$this->assertSame(
			array( 'PRIMARY', 'product_email', 'state_next', 'parent_state', 'email_key', 'consent_at' ),
			$this->index_names()
		);
		$this->assertSame( 1, (int) get_option( 'perfbis_db_version' ) );
		$this->assertTrue( $this->is_autoloaded( 'perfbis_db_version' ) );

		$settings = get_option( 'perfbis_settings' );
		$this->assertFalse( $settings['sending'] );
		$this->assertSame( 'Use my email once, to tell me when this is back in stock. It is deleted after that.', $settings['consent_line'] );
		$this->assertSame( 'Notify me', $settings['button_label'] );
		$this->assertSame( 1, $settings['consent_version'] );
		$this->assertTrue( $this->is_autoloaded( 'perfbis_settings' ) );

		$this->assertSame( 64, strlen( (string) get_option( 'perfbis_secret' ) ) );
		$this->assertFalse( $this->is_autoloaded( 'perfbis_secret' ) );
		$this->assertSame( '0', (string) get_option( 'perfbis_keep_data' ) );

		$this->assertSame( 1, $this->pending_actions() );
	}

	public function test_a_second_activation_changes_nothing() {
		Lifecycle::activate();
		$secret   = get_option( 'perfbis_secret' );
		$settings = get_option( 'perfbis_settings' );

		Lifecycle::activate();

		$this->assertSame( $secret, get_option( 'perfbis_secret' ) );
		$this->assertSame( $settings, get_option( 'perfbis_settings' ) );
		$this->assertSame( 1, $this->pending_actions() );
	}

	public function test_maybe_upgrade_installs_when_the_version_is_missing() {
		Lifecycle::activate();
		delete_option( 'perfbis_db_version' );

		Lifecycle::maybe_upgrade();

		$this->assertSame( 1, (int) get_option( 'perfbis_db_version' ) );
	}

	public function test_maybe_upgrade_costs_no_query_when_current() {
		global $wpdb;
		Lifecycle::activate();
		get_option( 'perfbis_db_version' );

		$before = $wpdb->num_queries;
		Lifecycle::maybe_upgrade();

		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_deactivate_unschedules_and_keeps_data() {
		Lifecycle::activate();

		Lifecycle::deactivate();

		$this->assertSame( 0, $this->pending_actions() );
		$this->assertTrue( $this->table_exists() );
		$this->assertSame( 1, (int) get_option( 'perfbis_db_version' ) );
		$this->assertNotFalse( get_option( 'perfbis_secret' ) );
		$this->assertNotFalse( get_option( 'perfbis_settings' ) );
	}

	public function test_a_new_site_of_a_network_installs_on_its_first_request() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (the multisite run of bin/check).' );
		}
		$site = $this->new_site();
		switch_to_blog( $site );
		try {
			$this->assertFalse( $this->table_exists() );
			$this->assertFalse( get_option( 'perfbis_db_version' ) );

			$this->first_request_on_site();
			Lifecycle::maybe_upgrade();

			$this->assertTrue( $this->table_exists() );
			$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( 'perfbis_db_version' ) );
			$this->assertFalse( get_option( 'perfbis_settings' )['sending'] );
			$this->assertSame( 64, strlen( (string) get_option( 'perfbis_secret' ) ) );
			$this->assertSame( 1, $this->pending_actions() );
		} finally {
			$this->remove_site( $site );
		}
	}

	public function test_a_second_request_on_a_new_site_makes_no_query_to_our_table() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (the multisite run of bin/check).' );
		}
		$site = $this->new_site();
		switch_to_blog( $site );
		try {
			$this->first_request_on_site();
			Lifecycle::maybe_upgrade();
			$table   = Lifecycle::table_name();
			$queries = 0;
			$count   = static function ( $query ) use ( &$queries, $table ) {
				if ( false !== strpos( $query, $table ) ) {
					++$queries;
				}
				return $query;
			};

			add_filter( 'query', $count );
			Lifecycle::maybe_upgrade();
			remove_filter( 'query', $count );

			$this->assertSame( 0, $queries );
		} finally {
			$this->remove_site( $site );
		}
	}

	public function test_sites_of_a_network_keep_separate_rows_and_secrets() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (the multisite run of bin/check).' );
		}
		Lifecycle::activate();
		$main_secret = get_option( 'perfbis_secret' );
		$site        = $this->new_site();
		switch_to_blog( $site );
		try {
			$this->first_request_on_site();
			Lifecycle::maybe_upgrade();
			Signups::add( 1, 0, 'shopper@example.test', 1 );
			$this->assertSame( 1, $this->row_count() );
			$new_secret = get_option( 'perfbis_secret' );
		} finally {
			$this->remove_site( $site );
		}

		$this->assertNotSame( $main_secret, $new_secret );
		$this->assertSame( 0, $this->row_count() );
	}

	/**
	 * Action Scheduler creates its own tables for a site on that site's first request, before our init
	 * hook runs. A switched blog doesn't get that, so the test does it here.
	 */
	private function first_request_on_site(): void {
		( new \ActionScheduler_StoreSchema() )->register_tables();
	}

	/**
	 * Create a site of the network, with no install run yet.
	 */
	private function new_site(): int {
		return (int) self::factory()->blog->create();
	}

	/**
	 * Drop what the install created on the switched site (dbDelta commits, so the rollback can't),
	 * then restore the blog and delete the site.
	 *
	 * @param int $site Site ID.
	 */
	private function remove_site( int $site ): void {
		$this->clean_up();
		restore_current_blog();
		wp_delete_site( $site );
	}

	/**
	 * Rows in our signups table on the current site.
	 */
	private function row_count(): int {
		global $wpdb;
		$table = Lifecycle::table_name();
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test reading our own table.
	}

	/**
	 * Names of the table's indexes, once each, in order.
	 *
	 * @return string[]
	 */
	private function index_names(): array {
		global $wpdb;
		$table = Lifecycle::table_name();
		$rows  = $wpdb->get_results( "SHOW INDEX FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a test reading our own table.
		return array_values( array_unique( wp_list_pluck( $rows, 'Key_name' ) ) );
	}

	/**
	 * Whether an option is set to autoload.
	 *
	 * @param string $name Option name.
	 */
	private function is_autoloaded( string $name ): bool {
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the stored flag, not the cache.
		return in_array( $autoload, wp_autoload_values_to_autoload(), true );
	}
}
