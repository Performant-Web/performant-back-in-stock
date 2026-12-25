<?php
/**
 * Uninstall: deletes the table, our options, transient and scheduled actions on every site, except what
 * a site's "Keep data" choice keeps (SPEC §14). The list lives in Lifecycle.
 *
 * @package Performant\BackInStock
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Lifecycle.php';

Performant\BackInStock\Lifecycle::uninstall();
