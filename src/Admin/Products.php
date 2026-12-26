<?php
/**
 * The rows of the screen's waiting-products table (SPEC F6, §10).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Admin;

use Performant\BackInStock\Signups;

/**
 * Turns one page of grouped counts into table rows: names, stock and whether "Send now" may run.
 * Counts and products only; an address is never read here.
 */
final class Products {

	/**
	 * One page of the table, or `missing` when the requests table cannot be read.
	 *
	 * @param int $page     Page, from 1.
	 * @param int $per_page Rows per page.
	 * @return array{missing: bool, total: int, pages: int, page: int, rows: array<int, array<string, mixed>>}
	 */
	public static function view( int $page, int $per_page ): array {
		$view  = array(
			'missing' => true,
			'total'   => 0,
			'pages'   => 0,
			'page'    => $page,
			'rows'    => array(),
		);
		$total = Signups::product_groups();
		if ( $total < 0 ) {
			return $view;
		}
		$groups = $total > 0 ? Signups::waiting_by_product( $per_page, $page ) : array();
		if ( null === $groups ) {
			return $view;
		}
		$ids = array();
		foreach ( $groups as $group ) {
			$ids[] = $group['product_id'];
			$ids[] = $group['parent_id'];
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( $ids ) {
			// One query for the posts and one for their meta, for the whole page.
			_prime_post_caches( $ids, false, true );
		}
		$view['missing'] = false;
		$view['total']   = $total;
		$view['pages']   = (int) ceil( $total / max( 1, $per_page ) );
		$view['rows']    = array_map( array( self::class, 'row' ), $groups );
		return $view;
	}

	/**
	 * Whether "Send now" may run: the product exists, is in stock and is published, and so is its parent.
	 *
	 * @param mixed $product A product, or what wc_get_product() returned.
	 */
	public static function can_send( $product ): bool {
		if ( ! $product instanceof \WC_Product || 'instock' !== $product->get_stock_status() || 'publish' !== $product->get_status() ) {
			return false;
		}
		$parent_id = $product->get_parent_id();
		return $parent_id <= 0 || 'publish' === get_post_status( $parent_id );
	}

	/**
	 * One table row, from the primed post and meta caches only: a WooCommerce product object per row
	 * would cost queries of its own (SPEC §10).
	 *
	 * @param array{product_id: int, parent_id: int, waiting: int, oldest: string} $group A grouped count.
	 * @return array{product_id: int, exists: bool, name: string, edit_url: string, variation: string, waiting: int, oldest: string, stock: string, can_send: bool}
	 */
	private static function row( array $group ): array {
		$id = $group['product_id'];
		// A product deleted since is not in the primed cache; get_post() would cost a query each.
		$post = false === wp_cache_get( $id, 'posts' ) ? null : get_post( $id );
		$row  = array(
			'product_id' => $id,
			'exists'     => $post instanceof \WP_Post && in_array( $post->post_type, array( 'product', 'product_variation' ), true ),
			/* translators: %d: product ID. */
			'name'       => sprintf( __( 'Deleted product #%d', 'performant-back-in-stock' ), $id ),
			'edit_url'   => '',
			'variation'  => '',
			'waiting'    => $group['waiting'],
			'oldest'     => '' === $group['oldest'] ? '' : get_date_from_gmt( $group['oldest'], (string) get_option( 'date_format' ) ),
			'stock'      => '',
			'can_send'   => false,
		);
		if ( ! $row['exists'] || ! $post instanceof \WP_Post ) {
			return $row;
		}
		$is_variation    = 'product_variation' === $post->post_type;
		$owner_id        = $is_variation ? (int) $post->post_parent : $id;
		$status          = (string) get_post_meta( $id, '_stock_status', true );
		$labels          = wc_get_product_stock_status_options();
		$row['name']     = get_the_title( $owner_id );
		$row['edit_url'] = (string) get_edit_post_link( $owner_id, 'raw' );
		$row['stock']    = (string) ( $labels[ $status ] ?? $status );
		$row['can_send'] = 'instock' === $status && 'publish' === $post->post_status && 'publish' === get_post_status( $owner_id );
		if ( $is_variation ) {
			$row['variation'] = wc_get_formatted_variation( wc_get_product_variation_attributes( $id ), true, false );
		}
		return $row;
	}
}
