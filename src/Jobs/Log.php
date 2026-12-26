<?php
/**
 * The event log (CORE C6): counts and reasons, never an address.
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Jobs;

/**
 * A short list in the option perfbis_log, kept 30 days and at most 1,000 entries.
 */
final class Log {

	const OPTION   = 'perfbis_log';
	const MAX_AGE  = 2592000; // 30 days.
	const MAX_ROWS = 1000;

	/**
	 * Add an entry, dropping what is too old or beyond the cap.
	 *
	 * @param string $event      sent, failed, expired, returned or removed.
	 * @param int    $product_id Product or variation ID.
	 * @param int    $count      How many rows.
	 * @param string $reason     Why. Must not hold an address.
	 */
	public static function add( string $event, int $product_id, int $count = 1, string $reason = '' ): void {
		$entries   = (array) get_option( self::OPTION, array() );
		$entries[] = array(
			'time'       => time(),
			'event'      => $event,
			'product_id' => $product_id,
			'count'      => $count,
			'reason'     => self::scrub( $reason ),
		);
		$oldest    = time() - self::MAX_AGE;
		$entries   = array_values(
			array_filter(
				$entries,
				static function ( $entry ) use ( $oldest ) {
					return is_array( $entry ) && (int) ( $entry['time'] ?? 0 ) >= $oldest;
				}
			)
		);
		update_option( self::OPTION, array_slice( $entries, -self::MAX_ROWS ), false );
	}

	/**
	 * The newest entries, newest first.
	 *
	 * @param int $n How many.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( int $n ): array {
		$entries = array_values( array_filter( (array) get_option( self::OPTION, array() ), 'is_array' ) );
		return array_slice( array_reverse( $entries ), 0, max( 0, $n ) );
	}

	/**
	 * Replace any word holding an @ with [address].
	 *
	 * @param string $text Text that may hold an address.
	 */
	public static function scrub( string $text ): string {
		return (string) preg_replace( '/\S*@\S*/', '[address]', $text );
	}
}
