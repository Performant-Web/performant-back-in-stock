<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\BackInStock
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfbis_like  = '%' . $wpdb->esc_like( 'perfbis' ) . '%';
$perfbis_found = array();
$perfbis_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfbis_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfbis_found[] = $where . ':' . $name;
	}
};

$perfbis_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfbis_sites as $perfbis_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfbis_site );
	}
	$perfbis_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfbis_like ) );
	$perfbis_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfbis_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfbis_hooks ) {
		foreach ( array_keys( (array) $perfbis_hooks ) as $perfbis_hook ) {
			if ( false !== strpos( (string) $perfbis_hook, 'perfbis' ) ) {
				$perfbis_found[] = 'cron:' . $perfbis_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfbis_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfbis' ) . '%' ) );
	$perfbis_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfbis_groups ) ) ) ) {
		$perfbis_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfbis_groups} WHERE slug LIKE %s", $perfbis_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfbis_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfbis_like ) );
}
$perfbis_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfbis_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfbis*' ) as $perfbis_path ) {
	$perfbis_found[] = 'uploads:' . basename( (string) $perfbis_path );
}

$perfbis_found = array_values( array_unique( $perfbis_found ) );
sort( $perfbis_found );
echo wp_json_encode( $perfbis_found );
