<?php
/**
 * Plugin Name:       Performant Back in Stock
 * Description:       A shopper leaves an email on a sold-out product and gets one message when it is back. The address is deleted when the message is sent.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.3
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-back-in-stock
 *
 * @package Performant\BackInStock
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFBIS_VERSION', '0.1.0' );
define( 'PERFBIS_FILE', __FILE__ );
define( 'PERFBIS_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\BackInStock\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\BackInStock\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\BackInStock\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( __FILE__, array( Performant\BackInStock\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\BackInStock\Lifecycle::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Performant\BackInStock\Plugin::class, 'boot' ) );
