<?php
/**
 * Lifecycle: activation, upgrade and deactivation (SPEC §14).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Lifecycle;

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
