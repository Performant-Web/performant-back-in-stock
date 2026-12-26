<?php
/**
 * Status (SPEC F6, F8).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Signups;
use Performant\BackInStock\Status;

/**
 * Covers the header's five levels and the Site Health section.
 */
class StatusTest extends LifecycleTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'test-secret' );
		update_option( 'perfbis_settings', array( 'sending' => 1 ) );
		delete_option( 'perfbis_log' );
	}

	public function tear_down() {
		remove_all_filters( 'perfbis_cron_disabled' );
		parent::tear_down();
	}

	private function due_row( int $age_seconds ): void {
		global $wpdb;
		Signups::add( 11, 11, 'late@example.com', 1 );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = %s, next_try_at = %s', Signups::table(), 'due', gmdate( 'Y-m-d H:i:s', time() - $age_seconds ) ) ); // phpcs:ignore WordPress.DB -- a test.
	}

	public function test_failing_three_times_is_red_with_the_error(): void {
		update_option(
			'perfbis_state',
			array(
				'failures_in_row' => 3,
				'last_error'      => 'SMTP connect() failed',
			)
		);
		$header = Status::header();
		$this->assertSame( 'red', $header['level'] );
		$this->assertSame( 'SMTP connect() failed', $header['cause'] );
		$this->assertStringContainsString( 'press Send now', $header['fix'] );
	}

	public function test_a_missing_table_is_red(): void {
		$this->clean_up();
		$header = Status::header();
		$this->assertSame( 'red', $header['level'] );
		$this->assertSame( 'The requests table is missing', $header['title'] );
		$this->assertSame( 'Deactivate and activate the plugin.', $header['fix'] );
	}

	public function test_late_rows_and_a_silent_cron_are_amber(): void {
		$this->due_row( 1200 );
		add_filter( 'perfbis_cron_disabled', '__return_false' );
		update_option( 'perfbis_state', array( 'last_run' => time() - 1200 ) );
		$header = Status::header();
		$this->assertSame( 'amber', $header['level'] );
		$this->assertStringContainsString( 'may be blocked by the host', $header['cause'] );
	}

	public function test_amber_names_a_disabled_wp_cron(): void {
		$this->due_row( 1200 );
		add_filter( 'perfbis_cron_disabled', '__return_true' );
		$header = Status::header();
		$this->assertSame( 'amber', $header['level'] );
		$this->assertSame( 'WP-Cron is turned off (DISABLE_WP_CRON) and nothing else runs it.', $header['cause'] );
	}

	public function test_a_recent_run_is_not_amber(): void {
		$this->due_row( 1200 );
		update_option( 'perfbis_state', array( 'last_run' => time() - 60 ) );
		$this->assertSame( 'green', Status::header()['level'] );
	}

	public function test_sending_off_is_grey(): void {
		update_option( 'perfbis_settings', array( 'sending' => 0 ) );
		$header = Status::header();
		$this->assertSame( 'grey', $header['level'] );
		$this->assertSame( 'Turn on Send messages below.', $header['fix'] );
	}

	public function test_normal_is_green(): void {
		Signups::add( 11, 11, 'a@example.com', 1 );
		$header = Status::header();
		$this->assertSame( 'green', $header['level'] );
		$this->assertStringContainsString( '1 waiting', $header['cause'] );
		$this->assertStringContainsString( 'No run yet', $header['cause'] );
	}

	public function test_site_health_has_nine_fields_in_two_queries(): void {
		global $wpdb;
		Signups::add( 11, 11, 'a@example.com', 1 );
		get_option( 'perfbis_state' );
		get_option( 'perfbis_log' );
		$before = $wpdb->num_queries;
		$info   = Status::debug_information( array() );
		$cost   = $wpdb->num_queries - $before;

		$section = $info['performant-back-in-stock'];
		$this->assertSame( 'Performant Back in Stock', $section['label'] );
		$this->assertCount( 9, $section['fields'] );
		$this->assertLessThanOrEqual( 2, $cost );
		$this->assertSame( 'Fair sending', $section['fields']['fair_sending']['label'] );
		$this->assertStringNotContainsString( '@', wp_json_encode( $section ) );
	}
}
