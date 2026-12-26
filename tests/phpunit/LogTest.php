<?php
/**
 * Jobs\Log (CORE C6).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Jobs\Log;
use WP_UnitTestCase;

/**
 * Covers the event log's age, cap and order.
 */
class LogTest extends WP_UnitTestCase {

	public function test_old_entries_are_dropped() {
		update_option(
			Log::OPTION,
			array(
				array(
					'time'       => time() - 31 * DAY_IN_SECONDS,
					'event'      => 'sent',
					'product_id' => 1,
					'count'      => 1,
					'reason'     => '',
				),
			)
		);
		Log::add( 'sent', 2 );
		$all = Log::recent( 10 );
		$this->assertCount( 1, $all );
		$this->assertSame( 2, $all[0]['product_id'] );
	}

	public function test_cap_is_one_thousand() {
		for ( $i = 0; $i < 1005; $i++ ) {
			Log::add( 'sent', $i );
		}
		$this->assertCount( 1000, (array) get_option( Log::OPTION ) );
		$this->assertSame( 1004, Log::recent( 1 )[0]['product_id'] );
	}

	public function test_recent_is_newest_first() {
		for ( $i = 0; $i < 30; $i++ ) {
			Log::add( 'sent', $i );
		}
		$ids = wp_list_pluck( Log::recent( 20 ), 'product_id' );
		$this->assertCount( 20, $ids );
		$this->assertSame( 29, $ids[0] );
		$this->assertSame( 10, $ids[19] );
	}

	public function test_reason_never_holds_an_address() {
		Log::add( 'failed', 1, 1, 'Could not send to a@example.com now' );
		$this->assertSame( 'Could not send to [address] now', Log::recent( 1 )[0]['reason'] );
	}
}
