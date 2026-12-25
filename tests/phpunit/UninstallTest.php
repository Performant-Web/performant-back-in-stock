<?php
/**
 * Uninstall (SPEC §14, §9 Data, §11).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Lifecycle;

require_once __DIR__ . '/LifecycleTestCase.php';

/**
 * Covers Lifecycle::uninstall(), which uninstall.php calls.
 */
class UninstallTest extends LifecycleTestCase {

	public function test_uninstall_removes_everything() {
		$this->install_with_extras();

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->our_options() );
		$this->assertFalse( $this->table_exists() );
		$this->assertSame( 0, $this->pending_actions() );
	}

	public function test_keep_data_keeps_the_table_settings_and_key() {
		global $wpdb;
		$this->install_with_extras();
		update_option( 'perfbis_keep_data', '1', false );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test row.
			Lifecycle::table_name(),
			array(
				'product_id'      => 5,
				'parent_id'       => 5,
				'email'           => 'shopper@example.com',
				'email_key'       => str_repeat( 'a', 64 ),
				'consent_at'      => '2026-12-25 00:00:00',
				'consent_version' => 1,
			)
		);

		Lifecycle::uninstall();

		$this->assertTrue( $this->table_exists() );
		$this->assertSame( '1', (string) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- a test.
		$kept = array(
			'perfbis_consent_history',
			'perfbis_db_version',
			'perfbis_keep_data',
			'perfbis_log',
			'perfbis_secret',
			'perfbis_settings',
			'woocommerce_perfbis_back_in_stock_settings',
		);
		$this->assertSame( $kept, $this->our_options() );
		$this->assertSame( 0, $this->pending_actions() );
	}

	public function test_uninstall_cleans_every_site_of_a_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only (the multisite run of bin/check).' );
		}
		$sites = array( get_current_blog_id() );
		for ( $i = 0; $i < 2; $i++ ) {
			$sites[] = self::factory()->blog->create();
		}
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			Lifecycle::create_table();
			Lifecycle::add_options();
			update_option( 'perfbis_db_version', Lifecycle::DB_VERSION );
			restore_current_blog();
		}

		Lifecycle::uninstall();

		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$table  = $this->table_exists();
			$option = $this->our_options();
			restore_current_blog();
			$this->assertFalse( $table, "table on site {$site}" );
			$this->assertSame( array(), $option, "options on site {$site}" );
		}
	}

	/**
	 * Activate, then add every option and the transient the uninstall must handle.
	 */
	private function install_with_extras(): void {
		Lifecycle::activate();
		update_option( 'perfbis_state', array( 'last_error' => '' ), false );
		update_option( 'perfbis_consent_history', array(), false );
		update_option( 'perfbis_log', array(), false );
		update_option( 'woocommerce_perfbis_back_in_stock_settings', array(), false );
		set_transient( 'perfbis_hour', 1, HOUR_IN_SECONDS );
		$this->assertSame( 1, $this->pending_actions() );
	}

	/**
	 * Our options and transients still stored on the current site, sorted.
	 *
	 * @return string[]
	 */
	private function our_options(): array {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", '%' . $wpdb->esc_like( 'perfbis' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test.
		sort( $names );
		return $names;
	}
}
