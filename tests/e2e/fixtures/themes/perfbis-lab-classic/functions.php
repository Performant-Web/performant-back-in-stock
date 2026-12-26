<?php
/**
 * Test-only classic theme: WooCommerce's classic templates.
 *
 * @package Performant\BackInStock
 */

add_action(
	'after_setup_theme',
	static function () {
		add_theme_support( 'woocommerce' );
	}
);
