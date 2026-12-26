<?php
/**
 * Status: what state the plugin is in, for the screen's header, Site Health and Copy diagnostics
 * (SPEC F6, F8). Never holds or shows an address.
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock;

use Performant\BackInStock\Jobs\Log;

/**
 * Works the state out from perfbis_state, the table counts and Action Scheduler.
 */
final class Status {

	const GUIDE   = 'https://performantweb.com/guides/performant-back-in-stock/';
	const STALE   = 900; // 15 minutes.
	const FAILURE = 3;

	/**
	 * Add our Site Health section.
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'debug_information' ) );
	}

	/**
	 * The counts: table (1 when it exists), waiting, due, sending, sent_30d, failed_30d. Zeros when the table is missing.
	 *
	 * @return array<string, int>
	 */
	public static function counts(): array {
		$found  = Signups::state_counts();
		$states = $found ?? array();
		$sent   = 0;
		$failed = 0;
		foreach ( Log::recent( Log::MAX_ROWS ) as $entry ) {
			if ( (int) ( $entry['time'] ?? 0 ) < time() - Log::MAX_AGE ) {
				continue;
			}
			$sent   += 'sent' === ( $entry['event'] ?? '' ) ? (int) ( $entry['count'] ?? 0 ) : 0;
			$failed += 'failed' === ( $entry['event'] ?? '' ) ? (int) ( $entry['count'] ?? 0 ) : 0;
		}
		return array(
			'table'      => null === $found ? 0 : 1,
			'waiting'    => $states['waiting'] ?? 0,
			'due'        => $states['due'] ?? 0,
			'sending'    => $states['sending'] ?? 0,
			'sent_30d'   => $sent,
			'failed_30d' => $failed,
		);
	}

	/**
	 * Whether WP-Cron is turned off. Filterable so tests need not define the constant.
	 */
	public static function cron_disabled(): bool {
		return (bool) apply_filters( 'perfbis_cron_disabled', defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );
	}

	/**
	 * The header, first match wins.
	 *
	 * @param array<string, int>|null $counts From counts(); read again when null.
	 * @return array{level: string, title: string, cause: string, fix: string, links: array<int, array{url: string, label: string}>}
	 */
	public static function header( ?array $counts = null ): array {
		$counts = $counts ?? self::counts();
		$state  = (array) get_option( 'perfbis_state', array() );
		$learn  = array(
			'url'   => self::GUIDE,
			'label' => __( 'Learn more', 'performant-back-in-stock' ),
		);

		if ( (int) ( $state['failures_in_row'] ?? 0 ) >= self::FAILURE ) {
			$links = array();
			if ( self::email_log_active() ) {
				$links[] = array(
					'url'   => admin_url( 'admin.php?page=email-log' ),
					'label' => __( 'See the Email Log', 'performant-back-in-stock' ),
				);
			}
			return self::result( 'red', __( 'Messages are failing', 'performant-back-in-stock' ), (string) ( $state['last_error'] ?? '' ), __( "Check the site's mail setup (an SMTP plugin's settings or the host's mail). Then press Send now on a product to try again.", 'performant-back-in-stock' ), array_merge( $links, array( $learn ) ) );
		}
		if ( 0 === $counts['table'] ) {
			return self::result( 'red', __( 'The requests table is missing', 'performant-back-in-stock' ), '', __( 'Deactivate and activate the plugin.', 'performant-back-in-stock' ), array( $learn ) );
		}
		if ( $counts['due'] > 0 && self::cron_stalled( $state ) ) {
			$cause = self::cron_disabled()
				? __( 'WP-Cron is turned off (DISABLE_WP_CRON) and nothing else runs it.', 'performant-back-in-stock' )
				: __( 'WP-Cron has not run for 15 minutes; it may be blocked by the host or a security plugin.', 'performant-back-in-stock' );
			return self::result( 'amber', __( 'Messages are waiting to be sent', 'performant-back-in-stock' ), $cause, __( 'Set a real cron job that calls wp-cron.php, or ask your host. Messages are sent once it runs.', 'performant-back-in-stock' ), array( $learn ) );
		}
		if ( ! Settings::sending_on() ) {
			return self::result( 'grey', __( 'Sending is off', 'performant-back-in-stock' ), '', __( 'Turn on Send messages below.', 'performant-back-in-stock' ), array( $learn ) );
		}
		$last = ! empty( $state['last_run'] )
			/* translators: %s: how long ago, e.g. "5 mins". */
			? sprintf( __( 'last run %s ago', 'performant-back-in-stock' ), human_time_diff( (int) $state['last_run'] ) )
			: __( 'No run yet', 'performant-back-in-stock' );
		/* translators: 1: number of people waiting, 2: when the sender last ran. */
		return self::result( 'green', __( 'Working', 'performant-back-in-stock' ), sprintf( __( '%1$d waiting, %2$s', 'performant-back-in-stock' ), $counts['waiting'] + $counts['due'], $last ), '', array() );
	}

	/**
	 * Whether due rows are 15+ minutes late and the sender has not run for as long.
	 *
	 * @param array<string, mixed> $state perfbis_state.
	 */
	private static function cron_stalled( array $state ): bool {
		$last = (int) ( $state['last_run'] ?? 0 );
		return $last < time() - self::STALE && Signups::overdue_count( self::STALE ) > 0;
	}

	/**
	 * Whether Email Log is active.
	 */
	private static function email_log_active(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'email-log/email-log.php' );
	}

	/**
	 * Shape a header.
	 *
	 * @param string                                        $level Level.
	 * @param string                                        $title Title.
	 * @param string                                        $cause Cause.
	 * @param string                                        $fix   Fix.
	 * @param array<int, array{url: string, label: string}> $links Links.
	 * @return array{level: string, title: string, cause: string, fix: string, links: array<int, array{url: string, label: string}>}
	 */
	private static function result( string $level, string $title, string $cause, string $fix, array $links ): array {
		return array(
			'level' => $level,
			'title' => $title,
			'cause' => $cause,
			'fix'   => $fix,
			'links' => $links,
		);
	}

	/**
	 * The Site Health → Info section. No address.
	 *
	 * @param array<string, mixed> $info Sections.
	 * @return array<string, mixed>
	 */
	public static function debug_information( $info ) {
		$info   = (array) $info;
		$counts = self::counts();
		$state  = (array) get_option( 'perfbis_state', array() );
		$field  = static function ( string $label, string $value ): array {
			return array(
				'label' => $label,
				'value' => $value,
			);
		};

		$info['performant-back-in-stock'] = array(
			'label'  => __( 'Performant Back in Stock', 'performant-back-in-stock' ),
			'fields' => array(
				'version'      => $field( __( 'Version', 'performant-back-in-stock' ), PERFBIS_VERSION ),
				'sending'      => $field( __( 'Sending', 'performant-back-in-stock' ), Settings::sending_on() ? __( 'On', 'performant-back-in-stock' ) : __( 'Off', 'performant-back-in-stock' ) ),
				'fair_sending' => $field( __( 'Fair sending', 'performant-back-in-stock' ), Settings::fair_sending() ? __( 'On', 'performant-back-in-stock' ) : __( 'Off', 'performant-back-in-stock' ) ),
				'waiting'      => $field( __( 'Waiting', 'performant-back-in-stock' ), (string) $counts['waiting'] ),
				'due'          => $field( __( 'Due', 'performant-back-in-stock' ), (string) $counts['due'] ),
				'sent_30d'     => $field( __( 'Sent in 30 days', 'performant-back-in-stock' ), (string) $counts['sent_30d'] ),
				'failed_30d'   => $field( __( 'Failed in 30 days', 'performant-back-in-stock' ), (string) $counts['failed_30d'] ),
				'last_run'     => $field( __( 'Last run', 'performant-back-in-stock' ), self::time( $state['last_run'] ?? 0 ) ),
				'last_error'   => $field( __( 'Last error', 'performant-back-in-stock' ), '' !== (string) ( $state['last_error'] ?? '' ) ? Log::scrub( (string) $state['last_error'] ) : __( 'None', 'performant-back-in-stock' ) ),
			),
		);
		return $info;
	}

	/**
	 * A time for display, or "Never".
	 *
	 * @param mixed $time Unix time.
	 */
	private static function time( $time ): string {
		return (int) $time > 0 ? gmdate( 'Y-m-d H:i:s', (int) $time ) . ' UTC' : __( 'Never', 'performant-back-in-stock' );
	}

	/**
	 * The text of Copy diagnostics. Never the site key, an address or the consent text.
	 *
	 * @param array<string, int>|null $counts From counts(); read again when null.
	 */
	public static function diagnostics( ?array $counts = null ): string {
		global $wpdb;
		$counts = $counts ?? self::counts();
		$state  = (array) get_option( 'perfbis_state', array() );
		$header = self::header( $counts );
		$theme  = wp_get_theme();
		$home   = (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . (string) wp_parse_url( home_url(), PHP_URL_HOST );

		$lines = array(
			'Performant Back in Stock ' . PERFBIS_VERSION,
			'Site: ' . $home,
			'WordPress: ' . get_bloginfo( 'version' ),
			'PHP: ' . PHP_VERSION,
			'Database: ' . $wpdb->db_version(),
			'Web server: ' . self::server_software(),
			'WooCommerce: ' . ( defined( 'WC_VERSION' ) ? WC_VERSION : 'not active' ),
			'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'',
			'Status: ' . $header['level'] . ' - ' . $header['title'] . ( '' !== $header['cause'] ? ' (' . $header['cause'] . ')' : '' ),
			'Sending: ' . ( Settings::sending_on() ? 'on' : 'off' ),
			'Fair sending: ' . ( Settings::fair_sending() ? 'on' : 'off' ),
			'Button label: ' . Settings::button_label(),
			'Consent version: ' . Settings::consent_version(),
			'DISABLE_WP_CRON: ' . ( self::cron_disabled() ? 'yes' : 'no' ),
			'Last run: ' . self::time( $state['last_run'] ?? 0 ),
			'Last error: ' . Log::scrub( (string) ( $state['last_error'] ?? '' ) ),
			'Waiting: ' . $counts['waiting'] . ', due: ' . $counts['due'] . ', sending: ' . $counts['sending'],
			'Sent in 30 days: ' . $counts['sent_30d'] . ', failed in 30 days: ' . $counts['failed_30d'],
			'',
			'Action Scheduler:',
			'  perfbis_send: ' . self::scheduler_line( 'perfbis_send' ),
			'  perfbis_expire: ' . self::scheduler_line( 'perfbis_expire' ),
			'',
			'Active plugins:',
		);
		foreach ( self::active_plugins() as $plugin ) {
			$lines[] = '  ' . $plugin;
		}
		$lines[] = '';
		$lines[] = 'Last 20 log lines:';
		foreach ( Log::recent( 20 ) as $entry ) {
			$lines[] = sprintf(
				'  %s %s product %d count %d %s',
				gmdate( 'Y-m-d H:i:s', (int) ( $entry['time'] ?? 0 ) ),
				(string) ( $entry['event'] ?? '' ),
				(int) ( $entry['product_id'] ?? 0 ),
				(int) ( $entry['count'] ?? 0 ),
				Log::scrub( (string) ( $entry['reason'] ?? '' ) )
			);
		}
		return implode( "\n", $lines );
	}

	/**
	 * The web server's name.
	 */
	private static function server_software(): string {
		return isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown';
	}

	/**
	 * Pending count and next run of one of our hooks.
	 *
	 * @param string $hook Action hook.
	 */
	private static function scheduler_line( string $hook ): string {
		if ( ! function_exists( 'as_get_scheduled_actions' ) || ! did_action( 'action_scheduler_init' ) ) {
			return 'Action Scheduler not ready';
		}
		$pending = as_get_scheduled_actions(
			array(
				'hook'     => $hook,
				'group'    => Lifecycle::GROUP,
				'status'   => 'pending',
				'per_page' => -1,
			),
			'ids'
		);
		$first   = as_get_scheduled_actions(
			array(
				'hook'     => $hook,
				'group'    => Lifecycle::GROUP,
				'status'   => 'pending',
				'orderby'  => 'date',
				'order'    => 'ASC',
				'per_page' => 1,
			)
		);
		$action  = reset( $first );
		$date    = $action ? $action->get_schedule()->get_date() : null;
		return count( $pending ) . ' pending, next ' . ( $date ? $date->format( 'Y-m-d H:i:s' ) . ' UTC' : 'none' );
	}

	/**
	 * Active plugins as "Name version".
	 *
	 * @return array<int, string>
	 */
	private static function active_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$result = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$result[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'];
			}
		}
		return $result;
	}
}
