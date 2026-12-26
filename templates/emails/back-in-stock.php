<?php
/**
 * Back-in-stock email, HTML (SPEC F5).
 *
 * A theme can override this template by copying it to yourtheme/woocommerce/emails/back-in-stock.php.
 *
 * @package Performant\BackInStock
 *
 * @var string                                        $product_name       The product's name.
 * @var string                                        $product_link       The product's page; no address, no token.
 * @var string                                        $email_heading      The heading.
 * @var string                                        $additional_content The owner's additional content.
 * @var \Performant\BackInStock\Mail\BackInStockEmail $email              The email.
 */

defined( 'ABSPATH' ) || exit;

/*
 * WooCommerce's email header (its own hook).
 */
do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
?>

<p><a href="<?php echo esc_url( $product_link ); ?>"><?php echo esc_html( $product_name ); ?></a></p>
<p><?php esc_html_e( 'You asked us to tell you when this was back. This is the only message we will send about it, and we have deleted your address.', 'performant-back-in-stock' ); ?></p>
<p><?php esc_html_e( 'It may sell out again.', 'performant-back-in-stock' ); ?></p>

<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

/*
 * WooCommerce's email footer (its own hook).
 */
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
