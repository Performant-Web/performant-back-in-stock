<?php
/**
 * One bounded run of the sender (SPEC F5, §6, §10).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Jobs;

use Performant\BackInStock\Mail\BackInStockEmail;
use Performant\BackInStock\Settings;
use Performant\BackInStock\Signups;
use Performant\BackInStock\StockWatcher;

/**
 * Handles the perfbis_send action: claims up to 20 due rows, sends each once, deletes or retries.
 */
final class SendJob {

	const BUDGET_SECONDS = 20;

	/**
	 * The last mail failure's message, scrubbed, while a send is in progress.
	 *
	 * @var string
	 */
	private static string $failure = '';

	/**
	 * Hook the job to its action.
	 */
	public static function register(): void {
		add_action( StockWatcher::HOOK, array( self::class, 'run' ) );
	}

	/**
	 * One run: at most the batch size, at most 20 seconds.
	 */
	public static function run(): void {
		if ( ! Settings::sending_on() || 0 === Signups::due_count( true ) ) {
			return; // Idle: one query, no write.
		}
		Signups::release_stale();

		$limit    = max( 1, min( 20, (int) apply_filters( 'perfbis_batch_size', 20 ) ) );
		$deadline = microtime( true ) + self::BUDGET_SECONDS;
		$email    = null;
		$state    = (array) get_option( 'perfbis_state', array() );
		for ( $i = 0; $i < $limit; $i++ ) {
			if ( microtime( true ) >= $deadline ) {
				break;
			}
			$row = Signups::claim_next();
			if ( null === $row ) {
				break;
			}
			$product = wc_get_product( $row['product_id'] );
			$event   = self::unsendable( $product );
			if ( null !== $event || ! $product instanceof \WC_Product ) {
				self::skip( $row, $event ?? 'expired' );
				continue;
			}
			$email = $email ?? new BackInStockEmail();
			$state = self::send_one( $email, $product, $row, $state );
		}

		$state['last_run'] = time();
		update_option( 'perfbis_state', $state, false );
		self::schedule_next();
	}

	/**
	 * Why a product can't be sent for now: 'expired' when it is gone, 'returned' when it is not in stock
	 * and published; null when it can be sent.
	 *
	 * @param mixed $product What wc_get_product() returned.
	 */
	private static function unsendable( $product ): ?string {
		if ( ! $product instanceof \WC_Product || 'trash' === $product->get_status() ) {
			return 'expired';
		}
		$published = 'publish' === $product->get_status();
		if ( $published && $product->get_parent_id() > 0 ) {
			$published = 'publish' === get_post_status( $product->get_parent_id() );
		}
		return ( $published && 'instock' === $product->get_stock_status() ) ? null : 'returned';
	}

	/**
	 * Delete a row whose product is gone, or put one back to waiting.
	 *
	 * @phpstan-param array{id: int, product_id: int, parent_id: int, email: string, tries: int} $row
	 * @param array  $row   Claimed row, as Signups::claim_next() returns it.
	 * @param string $event expired or returned.
	 */
	private static function skip( array $row, string $event ): void {
		if ( 'expired' === $event ) {
			Signups::delete( $row['id'] );
			Log::add( 'expired', $row['product_id'], 1, 'product deleted' );
			return;
		}
		Signups::release( $row['id'] );
		Log::add( 'returned', $row['product_id'], 1, 'out of stock again' );
	}

	/**
	 * Send one message and record the result.
	 *
	 * @phpstan-param array{id: int, product_id: int, parent_id: int, email: string, tries: int} $row
	 * @param BackInStockEmail     $email   The email.
	 * @param \WC_Product          $product The product.
	 * @param array<string, mixed> $row     Claimed row, as Signups::claim_next() returns it.
	 * @param array<string, mixed> $state   perfbis_state.
	 * @return array<string, mixed> The new state.
	 */
	private static function send_one( BackInStockEmail $email, \WC_Product $product, array $row, array $state ): array {
		self::$failure = '';
		$catch         = static function ( $error ) {
			self::$failure = Log::scrub( $error instanceof \WP_Error ? $error->get_error_message() : '' );
		};
		add_action( 'wp_mail_failed', $catch );
		$sent = $email->send_to( $row['email'], $product );
		remove_action( 'wp_mail_failed', $catch );

		if ( $sent ) {
			Signups::delete( $row['id'] );
			Log::add( 'sent', $row['product_id'] );
			do_action( 'perfbis_message_sent', $row['product_id'] );
			$state['last_success']    = time();
			$state['failures_in_row'] = 0;
			return $state;
		}

		$reason = self::failure_reason();
		Log::add( 'failed', $row['product_id'], 1, $reason );
		if ( ! Signups::retry_later( $row['id'] ) ) {
			Log::add( 'expired', $row['product_id'], 1, 'failed three times' );
		}
		$state['last_failure']    = time();
		$state['last_error']      = $reason;
		$state['failures_in_row'] = (int) ( $state['failures_in_row'] ?? 0 ) + 1;
		return $state;
	}

	/**
	 * Why the last send failed.
	 */
	private static function failure_reason(): string {
		return '' !== self::$failure ? self::$failure : 'mail not sent';
	}

	/**
	 * Schedule the next run: in 60 seconds while rows are due, else when the earliest retry is.
	 */
	private static function schedule_next(): void {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		if ( Signups::due_count() > 0 ) {
			self::ensure_scheduled( time() + 60 );
			return;
		}
		$later = Signups::next_try_time();
		if ( null !== $later ) {
			self::ensure_scheduled( $later );
		}
	}

	/**
	 * Schedule a run at $when unless one is already pending at or before it.
	 *
	 * @param int $when Unix time.
	 */
	private static function ensure_scheduled( int $when ): void {
		$next = as_next_scheduled_action( StockWatcher::HOOK, null, StockWatcher::GROUP );
		if ( is_int( $next ) && $next <= $when ) {
			return;
		}
		as_schedule_single_action( $when, StockWatcher::HOOK, array(), StockWatcher::GROUP );
	}
}
