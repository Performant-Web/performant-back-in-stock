<?php
/**
 * Status::diagnostics() (SPEC F8, §6 7).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Signups;
use Performant\BackInStock\Status;

/**
 * Covers what Copy diagnostics holds and what it never does.
 */
class DiagnosticsTest extends LifecycleTestCase {

	public function test_it_has_the_facts_and_no_address_secret_or_consent_text(): void {
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'super-secret-key-value' );
		update_option(
			'perfbis_settings',
			array(
				'sending'      => 1,
				'consent_line' => 'Unique consent wording xyz',
			)
		);
		Signups::add( 11, 11, 'a@example.com', 1 );
		update_option( 'perfbis_state', array( 'last_error' => 'cannot reach b@example.com' ) );
		\Performant\BackInStock\Jobs\Log::add( 'failed', 11, 1, 'rejected c@example.com' );
		Lifecycle::schedule_expiry();

		$text = Status::diagnostics();

		$this->assertStringContainsString( PERFBIS_VERSION, $text );
		$this->assertStringContainsString( 'Waiting: 1', $text );
		$this->assertStringContainsString( 'perfbis_send', $text );
		$this->assertStringContainsString( 'perfbis_expire', $text );
		$this->assertStringContainsString( 'Fair sending: off', $text );
		\Performant\BackInStock\Settings::save( array( 'fair_sending' => true ) );
		$this->assertStringContainsString( 'Fair sending: on', Status::diagnostics() );
		$this->assertStringNotContainsString( '@', $text );
		$this->assertStringNotContainsString( 'super-secret-key-value', $text );
		$this->assertStringNotContainsString( 'Unique consent wording xyz', $text );
	}
}
