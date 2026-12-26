<?php
/**
 * Cli: wp performant-bis status (SPEC F8).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Cli;
use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Signups;
use Performant\BackInStock\Status;

/**
 * Covers the rows the command prints and the exit severity per level. WP-CLI is not loaded here,
 * so the command's own printing and exit are checked in the dev stack.
 */
class CliTest extends LifecycleTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'test-secret' );
		update_option( 'perfbis_settings', array( 'sending' => 1 ) );
		delete_option( 'perfbis_log' );
		delete_option( 'perfbis_state' );
	}

	public function tear_down() {
		remove_all_filters( 'perfbis_cron_disabled' );
		parent::tear_down();
	}

	/**
	 * Adds rows, the first $due of them in the due state.
	 *
	 * @param int $waiting Rows left waiting.
	 * @param int $due     Rows set to due.
	 */
	private function add_signups( int $waiting, int $due ): void {
		global $wpdb;
		for ( $i = 1; $i <= $waiting + $due; $i++ ) {
			Signups::add( 11, 11, "person{$i}@example.com", 1 );
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = %s ORDER BY id LIMIT %d', Signups::table(), 'due', $due ) ); // phpcs:ignore WordPress.DB -- a test.
	}

	/**
	 * The rows as field => value.
	 *
	 * @return array<string, string>
	 */
	private function fields(): array {
		$out = array();
		foreach ( Cli::rows( Status::counts(), Status::header() ) as $row ) {
			$out[ $row['field'] ] = $row['value'];
		}
		return $out;
	}

	public function test_the_rows_give_the_same_counts_as_status(): void {
		$this->add_signups( 3, 2 );
		$fields = $this->fields();
		$counts = Status::counts();

		$this->assertSame( '3', $fields['waiting'] );
		$this->assertSame( '2', $fields['due'] );
		$this->assertSame( (string) $counts['waiting'], $fields['waiting'] );
		$this->assertSame( (string) $counts['due'], $fields['due'] );
		$this->assertSame( (string) $counts['sending'], $fields['sending_now'] );
		$this->assertSame( (string) $counts['sent_30d'], $fields['sent_30d'] );
		$this->assertSame( (string) $counts['failed_30d'], $fields['failed_30d'] );
	}

	public function test_the_rows_survive_a_json_round_trip_with_those_fields(): void {
		$this->add_signups( 3, 2 );
		$decoded = json_decode( wp_json_encode( Cli::rows( Status::counts(), Status::header() ) ), true );

		$this->assertIsArray( $decoded );
		$by_field = array();
		foreach ( $decoded as $row ) {
			$by_field[ $row['field'] ] = $row['value'];
		}
		$this->assertSame( '3', $by_field['waiting'] );
		$this->assertSame( '2', $by_field['due'] );
	}

	public function test_three_failures_in_a_row_is_an_error(): void {
		update_option(
			'perfbis_state',
			array(
				'failures_in_row' => 3,
				'last_error'      => 'SMTP connect() failed',
			)
		);
		$header = Status::header();

		$this->assertSame( 'red', $header['level'] );
		$this->assertSame( 'error', Cli::severity( $header['level'] ) );
		$this->assertSame( 'SMTP connect() failed', $this->fields()['cause'] );
	}

	public function test_amber_is_a_warning_and_ok_or_off_are_success(): void {
		$this->assertSame( 'warning', Cli::severity( 'amber' ) );
		$this->assertSame( 'success', Cli::severity( 'green' ) );
		$this->assertSame( 'success', Cli::severity( 'grey' ) );
	}

	public function test_no_address_appears_in_the_output(): void {
		$this->add_signups( 1, 1 );
		update_option(
			'perfbis_state',
			array(
				'failures_in_row' => 3,
				'last_error'      => 'SMTP connect() failed',
			)
		);
		$output = wp_json_encode( Cli::rows( Status::counts(), Status::header() ) );

		$this->assertStringNotContainsString( '@', $output );
		$this->assertStringNotContainsString( 'person1', $output );
	}

	public function test_last_run_is_never_until_the_sender_has_run(): void {
		$this->assertSame( 'never', $this->fields()['last_run'] );

		update_option( 'perfbis_state', array( 'last_run' => 1767225600 ) );
		$this->assertSame( '2026-01-01T00:00:00Z', $this->fields()['last_run'] );
	}
}
