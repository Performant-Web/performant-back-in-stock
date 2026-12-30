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

	/**
	 * Products made by add_arrival_lines(), as blog id => post ids. Their rows are committed by
	 * LifecycleTestCase::clean_up()'s DROP TABLE, so they are deleted here first.
	 *
	 * @var array<int, int[]>
	 */
	private array $arrival_posts = array();

	public function tear_down() {
		global $wpdb;
		foreach ( $this->arrival_posts as $blog => $posts ) {
			if ( is_multisite() ) {
				switch_to_blog( $blog );
			}
			// Direct deletes: wp_delete_post() would fire WooCommerce hooks on sites without its tables.
			foreach ( $posts as $post ) {
				$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $post ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test's clean-up.
				$wpdb->delete( $wpdb->posts, array( 'ID' => $post ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test's clean-up.
			}
			if ( is_multisite() ) {
				restore_current_blog();
			}
		}
		$this->arrival_posts = array();
		parent::tear_down();
	}

	public function test_uninstall_removes_everything() {
		$this->install_with_extras();
		$this->add_arrival_lines();

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->our_options() );
		$this->assertFalse( $this->table_exists() );
		$this->assertSame( 0, $this->pending_actions() );
		$this->assertSame( 0, $this->arrival_lines() );
	}

	public function test_keep_data_keeps_the_expected_back_lines() {
		$this->install_with_extras();
		$this->add_arrival_lines();
		update_option( 'perfbis_keep_data', '1', false );

		Lifecycle::uninstall();

		$this->assertSame( 2, $this->arrival_lines() );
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
			$this->add_arrival_lines();
			restore_current_blog();
		}
		// The second site keeps its data; the others do not.
		switch_to_blog( $sites[1] );
		update_option( 'perfbis_keep_data', '1', false );
		restore_current_blog();

		Lifecycle::uninstall();

		foreach ( $sites as $index => $site ) {
			switch_to_blog( $site );
			$table  = $this->table_exists();
			$option = $this->our_options();
			$lines  = $this->arrival_lines();
			restore_current_blog();
			if ( 1 === $index ) {
				$this->assertTrue( $table, "table kept on site {$site}" );
				$this->assertSame( 2, $lines, "expected-back lines kept on site {$site}" );
				continue;
			}
			$this->assertFalse( $table, "table on site {$site}" );
			$this->assertSame( array(), $option, "options on site {$site}" );
			$this->assertSame( 0, $lines, "expected-back lines on site {$site}" );
		}
	}

	/**
	 * A simple product and a variation, each with an expected-back line, on the current site.
	 */
	private function add_arrival_lines(): void {
		$product   = self::factory()->post->create( array( 'post_type' => 'product' ) );
		$variation = self::factory()->post->create(
			array(
				'post_type'   => 'product_variation',
				'post_parent' => $product,
			)
		);
		update_post_meta( $product, '_perfbis_arrival', 'Back on Monday' );
		update_post_meta( $variation, '_perfbis_arrival', 'Back on Friday' );
		$this->arrival_posts[ get_current_blog_id() ] = array_merge( $this->arrival_posts[ get_current_blog_id() ] ?? array(), array( $product, $variation ) );
	}

	/**
	 * Expected-back lines stored on the current site.
	 */
	private function arrival_lines(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", '_perfbis_arrival' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test.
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
