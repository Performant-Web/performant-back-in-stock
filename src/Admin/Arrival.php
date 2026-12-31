<?php
/**
 * The "Expected back" field on a product and on each variation (SPEC F14).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Admin;

/**
 * Prints one plain-text field and saves it as post meta on the object WooCommerce is about to save.
 * Admin only: registered from Plugin::boot() inside is_admin().
 */
final class Arrival {

	/**
	 * The post meta key. Lifecycle keeps its own literal, as uninstall loads only that file.
	 */
	public const META = '_perfbis_arrival';

	/**
	 * The longest line stored, in characters.
	 */
	public const MAX = 80;

	/**
	 * Hook the field and the saves.
	 */
	public static function register(): void {
		add_action( 'woocommerce_product_options_stock_status', array( self::class, 'render_product' ) );
		// Pricing, not inventory: WooCommerce wraps the inventory hook in show_if_variation_manage_stock, so a
		// variation sold out by stock status alone would get no line. Pricing sits outside that wrapper
		// (html-variation-admin.php, WooCommerce 11.4.2) and passes the same ( $loop, $data, $variation ).
		add_action( 'woocommerce_variation_options_pricing', array( self::class, 'render_variation' ), 10, 3 );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save_product' ) );
		add_action( 'woocommerce_admin_process_variation_object', array( self::class, 'save_variation' ), 10, 2 );
	}

	/**
	 * The field on the product's Inventory tab. Variable, grouped and external products have no stock
	 * status of their own, so the line would never show for them.
	 */
	public static function render_product(): void {
		global $post;
		$product_id = $post instanceof \WP_Post ? $post->ID : 0;
		\woocommerce_wp_text_input(
			array(
				'id'                => 'perfbis_arrival',
				'name'              => 'perfbis_arrival',
				'label'             => __( 'Expected back', 'performant-back-in-stock' ),
				'description'       => self::description(),
				'desc_tip'          => true,
				'value'             => (string) get_post_meta( $product_id, self::META, true ),
				'wrapper_class'     => 'hide_if_variable hide_if_grouped hide_if_external',
				'custom_attributes' => array( 'maxlength' => (string) self::MAX ),
			)
		);
	}

	/**
	 * The field on a variation's panel.
	 *
	 * @param int                  $loop           Position of the variation.
	 * @param array<string, mixed> $variation_data Its data.
	 * @param \WP_Post             $variation      Its post.
	 */
	public static function render_variation( $loop, $variation_data, $variation ): void {
		$loop = (int) $loop;
		\woocommerce_wp_text_input(
			array(
				'id'                => 'perfbis_arrival_' . $loop,
				'name'              => 'perfbis_arrival[' . $loop . ']',
				'label'             => __( 'Expected back', 'performant-back-in-stock' ),
				'description'       => self::description(),
				'desc_tip'          => true,
				'value'             => (string) get_post_meta( $variation->ID, self::META, true ),
				'wrapper_class'     => 'form-row form-row-full',
				'custom_attributes' => array( 'maxlength' => (string) self::MAX ),
			)
		);
	}

	/**
	 * Save the product's line. Runs inside WooCommerce's own nonce-checked save.
	 *
	 * @param \WC_Product $product The product about to be saved.
	 */
	public static function save_product( $product ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified woocommerce_meta_nonce.
		if ( ! isset( $_POST['perfbis_arrival'] ) || is_array( $_POST['perfbis_arrival'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised in store().
		self::store( $product, wp_unslash( $_POST['perfbis_arrival'] ) );
	}

	/**
	 * Save a variation's line. Runs inside WooCommerce's nonce-checked variations save.
	 *
	 * @param \WC_Product $variation The variation about to be saved.
	 * @param int         $index     Its position in the request.
	 */
	public static function save_variation( $variation, $index ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the save-variations nonce.
		if ( ! isset( $_POST['perfbis_arrival'] ) || ! is_array( $_POST['perfbis_arrival'] ) || ! isset( $_POST['perfbis_arrival'][ $index ] ) || is_array( $_POST['perfbis_arrival'][ $index ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised in store().
		self::store( $variation, wp_unslash( $_POST['perfbis_arrival'][ $index ] ) );
	}

	/**
	 * Clean the text and put it on the object, or remove the key when nothing is left.
	 *
	 * @param \WC_Product $product The object WooCommerce will save.
	 * @param mixed       $raw     The unslashed input.
	 */
	private static function store( $product, $raw ): void {
		// A variation is edited with its parent product, so the capability is checked on the parent.
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		if ( ! current_user_can( 'edit_product', $id ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's product capability.
			return;
		}
		$text = mb_substr( sanitize_text_field( (string) $raw ), 0, self::MAX );
		if ( '' === $text ) {
			$product->delete_meta_data( self::META );
			return;
		}
		$product->update_meta_data( self::META, $text );
	}

	/**
	 * Help text under the field.
	 */
	private static function description(): string {
		return __( 'Shown on the product page while it is sold out. Leave empty to show nothing.', 'performant-back-in-stock' );
	}
}
