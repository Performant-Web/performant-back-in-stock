<?php
/**
 * Test-only fixture for tests/e2e/org/admin-visual.spec.ts (QUALITY §3). tests/ never ships (.distignore).
 *
 * The spec copies this file into the tests site's wp-content/mu-plugins and removes it afterwards. While
 * the option `perfbis_e2e_rtl` is 1, WordPress reads the locale as right-to-left, so the admin stylesheets
 * (style-rtl.css), `dir="rtl"` and the logical layout are the ones a Hebrew or Arabic site gets. The
 * locale's own name stays English: only the direction is switched, which is all the layout depends on.
 *
 * @package Performant\BackInStock
 */

add_action(
	'init',
	static function () {
		global $wp_locale;
		if ( $wp_locale instanceof WP_Locale && get_option( 'perfbis_e2e_rtl' ) ) {
			$wp_locale->text_direction = 'rtl';
		}
	},
	0
);
