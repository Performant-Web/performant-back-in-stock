<?php
/**
 * The daily expiry: deletes signups older than 12 months (SPEC F5, §6 3, §10, §14).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Jobs;

use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Signups;

/**
 * Handles the perfbis_expire action, which Lifecycle schedules daily. Runs whatever the sending switch says.
 */
final class ExpireJob {

	const HOOK           = 'perfbis_expire';
	const BATCH          = 1000;
	const BUDGET_SECONDS = 20;

	/**
	 * Hook the job to its action.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
	}

	/**
	 * One run: batches of 1,000 until a batch is short or the time budget is spent. The budget is a
	 * parameter so a test can spend none of it.
	 *
	 * @param int $budget_seconds Seconds after which no new batch starts.
	 */
	public static function run( int $budget_seconds = self::BUDGET_SECONDS ): void {
		$cutoff   = gmdate( 'Y-m-d H:i:s', strtotime( '-12 months', time() ) );
		$deadline = microtime( true ) + $budget_seconds;
		$total    = 0;
		do {
			$deleted = Signups::delete_older_than( $cutoff, self::BATCH );
			$total  += $deleted;
		} while ( self::BATCH === $deleted && microtime( true ) < $deadline );

		if ( $total > 0 ) {
			Log::add( 'expired', 0, $total, 'older than 12 months' );
		}
		if ( self::BATCH === $deleted ) {
			self::schedule_again();
		}
	}

	/**
	 * Run again in a minute for the rows left over, unless a run is already pending sooner.
	 */
	private static function schedule_again(): void {
		if ( ! function_exists( 'as_schedule_single_action' ) || ! function_exists( 'as_next_scheduled_action' ) ) {
			return;
		}
		$when = time() + 60;
		$next = as_next_scheduled_action( self::HOOK, null, Lifecycle::GROUP );
		if ( is_int( $next ) && $next <= $when ) {
			return;
		}
		as_schedule_single_action( $when, self::HOOK, array(), Lifecycle::GROUP );
	}
}
