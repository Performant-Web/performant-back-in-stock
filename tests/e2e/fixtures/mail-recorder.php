<?php
/**
 * Test-only: records each wp_mail() recipient and subject in wp-content/perfbis-mail.jsonl and sends
 * nothing, so no message leaves the stack. tests/ never ships (.distignore). tests/e2e/conflict.spec.ts
 * and tests/e2e/org/no-email.spec.ts copy this into mu-plugins and remove it afterwards.
 *
 * @package Performant\BackInStock
 */

add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, $atts ) {
		$to      = is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : (string) $atts['to'];
		$subject = isset( $atts['subject'] ) && is_scalar( $atts['subject'] ) ? (string) $atts['subject'] : '';
		$line    = wp_json_encode(
			array(
				'to'      => $to,
				'subject' => $subject,
			)
		);
		file_put_contents( WP_CONTENT_DIR . '/perfbis-mail.jsonl', $line . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP_SystemFunctions,WordPress.PHP.NoSilencedErrors
		return true;
	},
	99,
	2
);
