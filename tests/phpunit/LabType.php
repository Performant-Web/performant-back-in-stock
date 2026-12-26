<?php
/**
 * A product type of our own for the F11 tests: a simple product that reports another type.
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use WC_Product_Simple;

/**
 * The lab type `perfbis_lab_type`.
 */
class LabType extends WC_Product_Simple {

	const TYPE = 'perfbis_lab_type';

	/**
	 * The type name.
	 */
	public function get_type() {
		return self::TYPE;
	}

	/**
	 * Make WooCommerce load this class for the lab type. Filters are removed by the test case's tear down.
	 */
	public static function register(): void {
		add_filter(
			'woocommerce_product_class',
			fn( $name, $type ) => self::TYPE === $type ? self::class : $name,
			10,
			2
		);
		add_filter( 'product_type_selector', fn( $types ) => $types + array( self::TYPE => 'Lab' ) );
	}

	/**
	 * A saved, published lab product.
	 *
	 * @param string $stock Stock status.
	 */
	public static function make( string $stock = 'outofstock' ): self {
		$product = new self();
		$product->set_name( 'Lab' );
		$product->set_status( 'publish' );
		$product->set_manage_stock( false );
		$product->set_stock_status( $stock );
		$product->save();
		wp_set_object_terms( $product->get_id(), self::TYPE, 'product_type' );
		return $product;
	}
}
