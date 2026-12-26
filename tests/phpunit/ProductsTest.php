<?php
/**
 * Admin\Products: the four stock views and their counts (SPEC F13).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Admin\Products;
use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Signups;
use WC_Product_Simple;

/**
 * Covers the view definitions, the unknown-view rule and the fallback when the lookup table fails.
 */
class ProductsTest extends LifecycleTestCase {

	/**
	 * Product IDs by letter.
	 *
	 * @var int[]
	 */
	private array $ids = array();

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Lifecycle::create_table();
		$this->ids = array(
			'A' => $this->product( 'outofstock', null ),
			'B' => $this->product( 'instock', null ),
			'C' => $this->product( 'instock', 1 ),
			'D' => $this->product( 'instock', 10 ),
			'E' => 990001,
		);
		$this->rows( $this->ids['A'], 3, 'waiting' );
		$this->rows( $this->ids['B'], 2, 'waiting' );
		$this->rows( $this->ids['C'], 5, 'waiting' );
		$this->rows( $this->ids['D'], 2, 'due' );
		$this->rows( $this->ids['E'], 1, 'waiting' );
	}

	private function product( string $status, ?int $units ): int {
		$product = new WC_Product_Simple();
		$product->set_name( 'P' . wp_rand() );
		$product->set_status( 'publish' );
		$product->set_manage_stock( null !== $units );
		if ( null !== $units ) {
			$product->set_stock_quantity( $units );
		}
		$product->set_stock_status( $status );
		return $product->save();
	}

	private function rows( int $id, int $n, string $state ): void {
		global $wpdb;
		for ( $i = 0; $i < $n; $i++ ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test fixture.
				Signups::table(),
				array(
					'product_id'      => $id,
					'parent_id'       => $id,
					'email'           => "p{$id}n{$i}@example.com",
					'email_key'       => Signups::email_key( "p{$id}n{$i}@example.com" ),
					'state'           => $state,
					'consent_at'      => '2026-01-10 12:00:00',
					'consent_version' => 1,
				)
			);
		}
	}

	/**
	 * The product IDs of a view's rows, sorted.
	 *
	 * @param array<string, mixed> $view A Products::view() result.
	 * @return int[]
	 */
	private function ids_of( array $view ): array {
		$ids = array_column( $view['rows'], 'product_id' );
		sort( $ids );
		return $ids;
	}

	private function letters( string ...$letters ): array {
		$ids = array_map( fn( $l ) => $this->ids[ $l ], $letters );
		sort( $ids );
		return $ids;
	}

	public function test_counts_and_rows_of_each_view() {
		$all = Products::view( 1, 20, 'all' );
		$this->assertSame(
			array(
				'all'     => 5,
				'soldout' => 1,
				'instock' => 2,
				'short'   => 1,
			),
			$all['counts']
		);
		$this->assertTrue( $all['filtered'] );
		$this->assertSame( $this->letters( 'A', 'B', 'C', 'D', 'E' ), $this->ids_of( $all ) );
		// v0.1 order: most waiting first.
		$this->assertSame( array( 5, 3, 2, 2, 1 ), array_column( $all['rows'], 'waiting' ) );
		$this->assertSame( $this->letters( 'A' ), $this->ids_of( Products::view( 1, 20, 'soldout' ) ) );
		$this->assertSame( $this->letters( 'B', 'C' ), $this->ids_of( Products::view( 1, 20, 'instock' ) ) );
		$this->assertSame( $this->letters( 'C' ), $this->ids_of( Products::view( 1, 20, 'short' ) ) );
		$this->assertSame( 2, Products::view( 1, 20, 'instock' )['total'] );
	}

	public function test_an_unknown_view_is_all() {
		$all = Products::view( 1, 20, 'all' );
		foreach ( array( 'x', 'ALL', '' ) as $name ) {
			$view = Products::view( 1, 20, $name );
			$this->assertSame( 'all', $view['view'] );
			$this->assertSame( $this->ids_of( $all ), $this->ids_of( $view ) );
		}
	}

	public function test_a_failing_lookup_table_falls_back_to_the_unfiltered_list() {
		global $wpdb;
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
		$wpdb->query( "RENAME TABLE {$lookup} TO {$lookup}_perfbis_tmp" ); // phpcs:ignore WordPress.DB -- a test.
		try {
			$view = Products::view( 1, 20, 'soldout' );
		} finally {
			$wpdb->query( "RENAME TABLE {$lookup}_perfbis_tmp TO {$lookup}" ); // phpcs:ignore WordPress.DB -- a test.
		}
		$this->assertFalse( $view['filtered'] );
		$this->assertNull( $view['counts'] );
		$this->assertSame( 'all', $view['view'] );
		$this->assertCount( 5, $view['rows'] );
		$this->assertFalse( $view['missing'] );
	}

	public function test_a_view_with_no_match_is_empty_not_missing() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE product_id IN (%d, %d)', Signups::table(), $this->ids['A'], $this->ids['C'] ) ); // phpcs:ignore WordPress.DB -- a test.
		$view = Products::view( 1, 20, 'short' );
		$this->assertSame( array(), $view['rows'] );
		$this->assertSame( 0, $view['total'] );
		$this->assertFalse( $view['missing'] );
	}
}
