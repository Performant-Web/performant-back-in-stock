<?php
/**
 * Test-only: records each wp_mail() recipient in wp-content/perfbis-mail.jsonl and sends nothing, so no
 * message leaves the stack. tests/ never ships (.distignore). tests/e2e/conflict.spec.ts copies this
 * into mu-plugins and removes it afterwards.
 *
 * @package Performant\BackInStock
 */

add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, $atts ) {
		$to = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
		file_put_contents( WP_CONTENT_DIR . '/perfbis-mail.jsonl', wp_json_encode( array( 'to' => $to ) ) . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP_SystemFunctions,WordPress.PHP.NoSilencedErrors
		return true;
	},
	99,
	2
);
