<?php
/**
 * Back-in-stock email, plain text (SPEC F5).
 *
 * A theme can override this template by copying it to yourtheme/woocommerce/emails/plain/back-in-stock.php.
 *
 * @package Performant\BackInStock
 *
 * @var string $product_name       The product's name.
 * @var string $product_link       The product's page; no address, no token.
 * @var string $email_heading      The heading.
 * @var string $additional_content The owner's additional content.
 */

defined( 'ABSPATH' ) || exit;

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";

echo esc_html( wp_strip_all_tags( $product_name ) ) . "\n";
echo esc_url_raw( $product_link ) . "\n\n";

esc_html_e( 'You asked us to tell you when this was back. This is the only message we will send about it, and we have deleted your address.', 'performant-back-in-stock' );
echo "\n\n";
esc_html_e( 'It may sell out again.', 'performant-back-in-stock' );
echo "\n\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
	echo "\n\n----------------------------------------\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter.
