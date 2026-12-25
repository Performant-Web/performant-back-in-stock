<?php
/**
 * Install, upgrade, deactivate and uninstall (SPEC §14).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock;

// uninstall.php requires this file on its own: no other class of ours, and no PHP 8 syntax.

/**
 * Owns the signups table, the options that must exist before anything runs, the daily expiry schedule,
 * and the list of what uninstall deletes, so that list lives in one place.
 */
final class Lifecycle {

	/**
	 * Schema version (CORE C12). Raise it with a migration in install().
	 */
	const DB_VERSION = 1;

	/**
	 * Action Scheduler group of every action of ours.
	 */
	const GROUP = 'performant-back-in-stock';

	/**
	 * Hooks of our scheduled actions.
	 */
	const HOOKS = array( 'perfbis_send', 'perfbis_expire' );

	/**
	 * Options deleted on uninstall, except perfbis_state, which uninstall deletes always.
	 */
	const OPTIONS = array(
		'perfbis_settings',
		'perfbis_db_version',
		'perfbis_secret',
		'perfbis_keep_data',
		'perfbis_consent_history',
		'perfbis_log',
		'woocommerce_perfbis_back_in_stock_settings',
	);

	/**
	 * The signups table of the current site.
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfbis_signups';
	}

	/**
	 * Activation hook. On a network activation each site installs on its first request (maybe_upgrade()).
	 */
	public static function activate(): void {
		self::install();
	}

	/**
	 * On init: install or upgrade when the stored schema version is behind. The version option is
	 * autoloaded, so a current site pays no query.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'perfbis_db_version', 0 ) >= self::DB_VERSION ) {
			return;
		}
		// Without WooCommerce there is no Action Scheduler and nothing of ours runs: wait for it.
		if ( ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		self::install();
	}

	/**
	 * The idempotent install. The version is stored only once the table is verified and the expiry
	 * job scheduled, so a failed or early install is tried again on the next request.
	 */
	public static function install(): void {
		if ( ! self::create_table() ) {
			self::record_error( 'The signups table could not be created.' );
			return;
		}
		self::add_options();
		if ( ! self::schedule_expiry() ) {
			return;
		}
		update_option( 'perfbis_db_version', self::DB_VERSION, true );
	}

	/**
	 * Create or update the signups table (SPEC §9), then check it exists.
	 */
	public static function create_table(): bool {
		global $wpdb;
		$table = self::table_name();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		// dbDelta's format: two spaces after PRIMARY KEY, one index per line.
		dbDelta(
			"CREATE TABLE {$table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
product_id bigint(20) unsigned NOT NULL,
parent_id bigint(20) unsigned NOT NULL,
email varchar(190) NOT NULL,
email_key char(64) NOT NULL,
state varchar(10) NOT NULL DEFAULT 'waiting',
tries tinyint(3) unsigned NOT NULL DEFAULT 0,
consent_at datetime NOT NULL,
consent_version smallint(5) unsigned NOT NULL,
next_try_at datetime NULL DEFAULT NULL,
claimed_at datetime NULL DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY product_email (product_id,email_key),
KEY state_next (state,next_try_at),
KEY parent_state (parent_id,state),
KEY email_key (email_key),
KEY consent_at (consent_at)
) {$wpdb->get_charset_collate()};"
		);

		return self::table_exists();
	}

	/**
	 * Add the options that must exist, where missing. add_option() never overwrites a value.
	 */
	public static function add_options(): void {
		add_option( 'perfbis_settings', self::default_settings(), '', true );
		add_option( 'perfbis_secret', wp_generate_password( 64, true, true ), '', false );
		add_option( 'perfbis_keep_data', '0', '', false );
	}

	/**
	 * Default settings (SPEC §9 Data, F1). Sending stays off on a first install.
	 *
	 * @return array{sending: bool, consent_line: string, button_label: string, consent_version: int}
	 */
	public static function default_settings(): array {
		return array(
			'sending'         => false,
			'consent_line'    => __( 'Use my email once, to tell me when this is back in stock. It is deleted after that.', 'performant-back-in-stock' ),
			'button_label'    => __( 'Notify me', 'performant-back-in-stock' ),
			'consent_version' => 1,
		);
	}

	/**
	 * Schedule the daily expiry job once. False when Action Scheduler isn't ready in this request.
	 */
	public static function schedule_expiry(): bool {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) || ! did_action( 'action_scheduler_init' ) ) {
			return false;
		}
		if ( ! as_has_scheduled_action( 'perfbis_expire', null, self::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, 'perfbis_expire', array(), self::GROUP );
		}
		return true;
	}

	/**
	 * Deactivation hook: unschedule our actions. Rows and options stay.
	 */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}

	/**
	 * Uninstall: every site of a network, a page of 100 at a time, each by its own Keep data choice.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}
		for ( $offset = 0; ; $offset += 100 ) {
			$sites = get_sites(
				array(
					'number' => 100,
					'offset' => $offset,
					'fields' => 'ids',
				)
			);
			if ( empty( $sites ) ) {
				return;
			}
			foreach ( $sites as $site ) {
				switch_to_blog( (int) $site );
				self::uninstall_site();
				restore_current_blog();
			}
		}
	}

	/**
	 * Uninstall the current site. With Keep data, what reads the kept rows stays (SPEC §14).
	 */
	private static function uninstall_site(): void {
		global $wpdb;
		$keep = '1' === (string) get_option( 'perfbis_keep_data', '0' );

		delete_option( 'perfbis_state' );
		delete_transient( 'perfbis_hour' );
		self::delete_actions();
		if ( $keep ) {
			return;
		}

		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table_name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall drops our own table.
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * Remove our scheduled actions, through Action Scheduler when it's loaded, then their rows and logs
	 * directly, so nothing is left even when WooCommerce is inactive at uninstall.
	 */
	private static function delete_actions(): void {
		global $wpdb;
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		if ( ! self::table_exists( $actions ) ) {
			return;
		}
		if ( function_exists( 'as_unschedule_all_actions' ) && did_action( 'action_scheduler_init' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Action Scheduler's tables, when it isn't loaded to clean them.
		$logs = $wpdb->prefix . 'actionscheduler_logs';
		if ( self::table_exists( $logs ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE l FROM %i l INNER JOIN %i a ON a.action_id = l.action_id WHERE a.hook IN (%s, %s)', $logs, $actions, self::HOOKS[0], self::HOOKS[1] ) );
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE hook IN (%s, %s)', $actions, self::HOOKS[0], self::HOOKS[1] ) );
		// phpcs:enable
	}

	/**
	 * Whether a table exists (our signups table by default).
	 *
	 * @param string $table Full table name.
	 */
	private static function table_exists( string $table = '' ): bool {
		global $wpdb;
		$table = '' === $table ? self::table_name() : $table;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a schema check.
	}

	/**
	 * Keep the last install error for the status screen. Never holds an address.
	 *
	 * @param string $message What failed.
	 */
	private static function record_error( string $message ): void {
		$state               = (array) get_option( 'perfbis_state', array() );
		$state['last_error'] = $message;
		update_option( 'perfbis_state', $state, false );
	}
}
