<?php
/**
 * Admin\Screen: the waiting-products table, Send now, Remove all waiting and the results (SPEC F6, F5).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Admin\Screen;
use Performant\BackInStock\Jobs\Log;
use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Settings;
use Performant\BackInStock\Signups;
use Performant\BackInStock\StockWatcher;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * Covers the table's order and states, both actions' checks, and the screen's query budget.
 */
class ScreenActionsTest extends LifecycleTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'test-secret' );
		as_unschedule_all_actions( StockWatcher::HOOK, null, StockWatcher::GROUP );
		add_filter(
			'wp_redirect',
			function () {
				throw new \RuntimeException( 'redirect' );
			}
		);
		add_filter( 'wp_die_handler', fn() => fn( $message, $title, $args ) => throw new \RuntimeException( 'die:' . (int) ( $args['response'] ?? 0 ) ) );
		add_filter( 'wp_doing_ajax', '__return_false' );
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	public function tear_down() {
		$_POST    = array();
		$_GET     = array();
		$_REQUEST = array();
		as_unschedule_all_actions( StockWatcher::HOOK, null, StockWatcher::GROUP );
		parent::tear_down();
	}

	private function admin(): void {
		$id   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user = new \WP_User( $id );
		$user->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $id );
	}

	private function simple( string $stock = 'outofstock', string $name = 'Thing' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_manage_stock( false );
		$product->set_stock_status( $stock );
		$product->save();
		return $product;
	}

	/**
	 * Add $n rows for a product, the first consented on $first (UTC), the others a day later each.
	 *
	 * @param int    $id    Product or variation ID.
	 * @param int    $owner Parent ID.
	 * @param int    $n     Rows.
	 * @param string $first First consent time, UTC.
	 */
	private function rows( int $id, int $owner, int $n, string $first = '2026-01-10 12:00:00' ): void {
		global $wpdb;
		for ( $i = 0; $i < $n; $i++ ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test fixture.
				Signups::table(),
				array(
					'product_id'      => $id,
					'parent_id'       => $owner,
					'email'           => "p{$id}n{$i}@example.com",
					'email_key'       => Signups::email_key( "p{$id}n{$i}@example.com" ),
					'state'           => 'waiting',
					'consent_at'      => gmdate( 'Y-m-d H:i:s', strtotime( $first . ' UTC' ) + $i * DAY_IN_SECONDS ),
					'consent_version' => 1,
				)
			);
		}
	}

	private function count_rows( int $id, string $state = '' ): int {
		global $wpdb;
		$sql = '' === $state
			? $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE product_id = %d', Signups::table(), $id )
			: $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE product_id = %d AND state = %s', Signups::table(), $id, $state );
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB -- a test.
	}

	private function pending(): int {
		$args = array(
			'hook'   => StockWatcher::HOOK,
			'group'  => StockWatcher::GROUP,
			'status' => \ActionScheduler_Store::STATUS_PENDING,
		);
		return count( as_get_scheduled_actions( $args, 'ids' ) );
	}

	private function render(): string {
		ob_start();
		try {
			Screen::render();
		} finally {
			$html = (string) ob_get_clean();
		}
		return $html;
	}

	/**
	 * Run an action handler; returns 'redirect' or 'die:<status>'.
	 *
	 * @param string $action     Screen::SEND_ACTION or Screen::DROP_ACTION.
	 * @param int    $product_id Product ID posted.
	 * @param bool   $nonce      Whether to send a valid nonce.
	 * @param array  $extra      More posted fields.
	 */
	private function act( string $action, int $product_id, bool $nonce = true, array $extra = array() ): string {
		$_POST    = $extra + array(
			'product_id' => (string) $product_id,
			'_wpnonce'   => $nonce ? wp_create_nonce( $action . '_' . $product_id ) : 'bad',
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification
		try {
			Screen::SEND_ACTION === $action ? Screen::send_now() : Screen::remove();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return 'none';
	}

	public function test_table_orders_by_waiting_with_the_oldest_date_and_no_address() {
		$this->admin();
		update_option( 'date_format', 'Y-m-d' );
		$a     = $this->simple( 'outofstock', 'Product A' );
		$owner = new WC_Product_Variable();
		$owner->set_name( 'Product B' );
		$owner->set_status( 'publish' );
		$owner->save();
		$b = new WC_Product_Variation();
		$b->set_parent_id( $owner->get_id() );
		$b->set_manage_stock( false );
		$b->set_stock_status( 'outofstock' );
		$b->save();
		$c = $this->simple( 'outofstock', 'Product C' );
		$this->rows( $a->get_id(), $a->get_id(), 3, '2026-03-01 12:00:00' );
		$this->rows( $b->get_id(), $owner->get_id(), 1, '2026-02-01 12:00:00' );
		$this->rows( $c->get_id(), $c->get_id(), 2, '2026-01-01 12:00:00' );

		$html = $this->render();
		preg_match_all( '/data-perfbis-product="(\d+)"/', $html, $found );
		$this->assertSame( array( (string) $a->get_id(), (string) $c->get_id(), (string) $b->get_id() ), $found[1] );
		$this->assertStringContainsString( '2026-03-01', $html );
		$this->assertStringContainsString( '2026-02-01', $html );
		$this->assertStringContainsString( '2026-01-01', $html );
		$this->assertStringNotContainsString( '2026-03-03', $html ); // A's newest row is not its oldest.
		$this->assertStringNotContainsString( '@', $html );
	}

	public function test_send_now_makes_rows_due_and_schedules_one_run() {
		$this->admin();
		$p = $this->simple( 'instock' );
		$this->rows( $p->get_id(), $p->get_id(), 3 );
		$this->assertStringContainsString( '>Send now<', $this->render() );

		$this->assertSame( 'redirect', $this->act( Screen::SEND_ACTION, $p->get_id() ) );
		$this->assertSame( 3, $this->count_rows( $p->get_id(), 'due' ) );
		$this->assertSame( 1, $this->pending() );
	}

	public function test_fair_send_now_makes_only_as_many_due_as_units_and_the_notice_says_how_many_wait() {
		$this->admin();
		Settings::save( array( 'fair_sending' => true ) );
		$p = $this->simple( 'instock' );
		$p->set_manage_stock( true );
		$p->set_stock_quantity( 4 );
		$p->save();
		$this->rows( $p->get_id(), $p->get_id(), 10 );

		$this->assertSame( 'redirect', $this->act( Screen::SEND_ACTION, $p->get_id() ) );
		$this->assertSame( 4, $this->count_rows( $p->get_id(), 'due' ) );
		$this->assertSame( 6, $this->count_rows( $p->get_id(), 'waiting' ) );
		$this->assertSame( 1, $this->pending() );
		$this->assertSame( 6, Signups::waiting_count( $p->get_id() ) );

		$_GET = array(
			'page'           => Screen::SLUG,
			'perfbis_result' => 'sent',
			'perfbis_count'  => '4',
			'perfbis_left'   => '6',
		);
		$this->assertStringContainsString( 'Sending to 4 people has started. 6 are still waiting: fewer units are in stock than requests.', $this->render() );
	}

	public function test_send_now_on_a_sold_out_product_is_disabled_and_a_forged_post_changes_nothing() {
		$this->admin();
		$p = $this->simple( 'outofstock' );
		$this->rows( $p->get_id(), $p->get_id(), 2 );
		$this->assertMatchesRegularExpression( '/<button[^>]*disabled[^>]*>Sold out</', $this->render() );

		$this->assertSame( 'redirect', $this->act( Screen::SEND_ACTION, $p->get_id() ) );
		$this->assertSame( 2, $this->count_rows( $p->get_id(), 'waiting' ) );
		$this->assertSame( 0, $this->pending() );
	}

	public function test_remove_all_deletes_that_product_only_and_logs_once() {
		$this->admin();
		$a = $this->simple();
		$b = $this->simple();
		$this->rows( $a->get_id(), $a->get_id(), 3 );
		$this->rows( $b->get_id(), $b->get_id(), 2 );

		$this->assertSame( 'redirect', $this->act( Screen::DROP_ACTION, $a->get_id() ) );
		$this->assertSame( 0, $this->count_rows( $a->get_id() ) );
		$this->assertSame( 2, $this->count_rows( $b->get_id() ) );
		$log = Log::recent( 10 );
		$this->assertCount( 1, $log );
		$this->assertSame( 'removed', $log[0]['event'] );
		$this->assertSame( 3, $log[0]['count'] );
		$this->assertSame( $a->get_id(), $log[0]['product_id'] );
	}

	public function test_an_editor_gets_403_and_a_bad_nonce_changes_nothing() {
		$p = $this->simple( 'instock' );
		$this->rows( $p->get_id(), $p->get_id(), 2 );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'die:403', $this->act( Screen::SEND_ACTION, $p->get_id() ) );
		$this->assertSame( 'die:403', $this->act( Screen::DROP_ACTION, $p->get_id() ) );

		$this->admin();
		$this->assertSame( 'die:403', $this->act( Screen::SEND_ACTION, $p->get_id(), false ) );
		$this->assertSame( 'die:403', $this->act( Screen::DROP_ACTION, $p->get_id(), false ) );
		$this->assertSame( 2, $this->count_rows( $p->get_id(), 'waiting' ) );
		$this->assertSame( 0, $this->pending() );
		$this->assertSame( array(), Log::recent( 10 ) );
	}

	public function test_the_views_line_filters_and_marks_the_current_view() {
		$this->admin();
		$sold = $this->simple( 'outofstock', 'Soldthing' );
		$live = $this->simple( 'instock', 'Livething' );
		$this->rows( $sold->get_id(), $sold->get_id(), 1 );
		$this->rows( $live->get_id(), $live->get_id(), 1 );
		$_GET = array( 'perfbis_view' => 'soldout' );
		$html = $this->render();
		$this->assertStringContainsString( 'In stock, fewer units than rows', $html );
		$this->assertMatchesRegularExpression( '/class="current" aria-current="page">Sold out <span class="count">\(1\)/', $html );
		$this->assertStringContainsString( 'Soldthing', $html );
		$this->assertStringNotContainsString( 'Livething', $html );

		$_GET = array( 'perfbis_view' => 'nonsense' );
		$this->assertMatchesRegularExpression( '/class="current" aria-current="page">All <span class="count">\(2\)/', $this->render() );

		$_GET = array( 'perfbis_view' => 'short' );
		$this->assertStringContainsString( 'No products in this view.', $this->render() );
	}

	public function test_without_the_lookup_table_the_views_line_gives_way_to_a_notice() {
		global $wpdb;
		$this->admin();
		$p = $this->simple( 'instock', 'Livething' );
		$this->rows( $p->get_id(), $p->get_id(), 1 );
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
		$wpdb->query( "RENAME TABLE {$lookup} TO {$lookup}_perfbis_tmp" ); // phpcs:ignore WordPress.DB -- a test.
		try {
			$html = $this->render();
		} finally {
			$wpdb->query( "RENAME TABLE {$lookup}_perfbis_tmp TO {$lookup}" ); // phpcs:ignore WordPress.DB -- a test.
		}
		$this->assertStringNotContainsString( 'subsubsub', $html );
		$this->assertStringContainsString( 'The filter is not available.', $html );
		$this->assertStringContainsString( 'Livething', $html );
	}

	public function test_send_now_returns_to_the_posted_view_and_an_editor_gets_403_with_a_view() {
		$p = $this->simple( 'instock' );
		$this->rows( $p->get_id(), $p->get_id(), 2 );
		$this->admin();
		$location = '';
		add_filter(
			'wp_redirect',
			function ( $url ) use ( &$location ) {
				$location = $url;
				return $url;
			},
			1
		);
		$this->act( Screen::SEND_ACTION, $p->get_id(), true, array( 'perfbis_view' => 'short' ) );
		$this->assertStringContainsString( 'perfbis_view=short', $location );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_GET = array( 'perfbis_view' => 'soldout' );
		$this->assertSame( 'die:403', $this->render_result() );
	}

	private function render_result(): string {
		try {
			$this->render();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return 'none';
	}

	public function test_empty_states() {
		$this->admin();
		$html = $this->render();
		$this->assertStringContainsString( 'No one is waiting for a product.', $html );
		$this->assertStringContainsString( 'Nothing has been sent yet.', $html );
	}

	public function test_a_deleted_product_shows_its_id_and_only_remove() {
		$this->admin();
		$this->rows( 987654, 987654, 1 );
		$html = $this->render();
		$this->assertStringContainsString( 'Deleted product #987654', $html );
		$this->assertStringContainsString( 'Remove all waiting', $html );
		$this->assertStringNotContainsString( 'Send now', $html );
		$this->assertStringNotContainsString( '>Sold out<', $html );
	}

	public function test_a_missing_table_says_so_with_no_actions() {
		global $wpdb;
		$this->admin();
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Signups::table() ); // phpcs:ignore WordPress.DB -- a test.
		$html = $this->render();
		$this->assertStringContainsString( 'The requests table is missing. Deactivate and activate the plugin to create it.', $html );
		$this->assertStringNotContainsString( 'Remove all waiting', $html );
	}

	public function test_the_screen_costs_at_most_8_queries_of_ours_with_50000_rows() {
		global $wpdb;
		$this->admin();
		$real = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$real[] = $this->simple( 0 === $i % 2 ? 'instock' : 'outofstock', "Budget {$i}" )->get_id();
		}
		for ( $i = 0; $i < 20; $i++ ) {
			Log::add( 'sent', $real[ $i ], 1 );
		}
		// 2,000 products: the 20 real ones have 30 rows each, 1,980 deleted ones share the rest.
		$values = array();
		for ( $n = 0; $n < 50000; $n++ ) {
			$id       = $n < 600 ? $real[ intdiv( $n, 30 ) ] : 900000 + ( $n % 1980 );
			$key      = hash( 'sha256', (string) $n );
			$values[] = "({$id}, {$id}, 'x{$n}@example.com', '{$key}', 'waiting', '2026-01-01 00:00:00', 1)";
		}
		$wpdb->query( 'INSERT INTO ' . Signups::table() . ' (product_id, parent_id, email, email_key, state, consent_at, consent_version) VALUES ' . implode( ',', $values ) ); // phpcs:ignore WordPress.DB -- a test fixture, one multi-row INSERT.
		$this->assertSame( 50000, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Signups::table() ) ); // phpcs:ignore WordPress.DB -- a test.
		update_option( Settings::OPTION, Settings::defaults(), true ); // As activation leaves it: autoloaded.
		wp_cache_flush();
		// What WordPress has loaded before any admin screen runs: the autoloaded options and the user.
		wp_load_alloptions();
		current_user_can( 'read' );

		$ours  = 0;
		$seen  = array();
		$count = function ( $sql ) use ( &$ours, &$seen ) {
			foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
				$file = $frame['file'] ?? '';
				if ( str_starts_with( $file, PERFBIS_DIR . '/src/' ) || str_starts_with( $file, PERFBIS_DIR . '/templates/' ) ) {
					++$ours;
					$seen[] = substr( $sql, 0, 160 );
					break;
				}
			}
			return $sql;
		};
		add_filter( 'query', $count );
		$html = $this->render();
		remove_filter( 'query', $count );

		$this->assertSame( 20, preg_match_all( '/data-perfbis-product="/', $html ) );
		$this->assertStringContainsString( 'tablenav-pages', $html );
		$this->assertLessThanOrEqual( 8, $ours, implode( "\n", $seen ) );

		// Each view: the data half of the screen (the table's queries) stays inside the budget too.
		foreach ( \Performant\BackInStock\Admin\Products::views() as $view ) {
			wp_cache_flush();
			wp_load_alloptions();
			$ours = 0;
			$seen = array();
			add_filter( 'query', $count );
			\Performant\BackInStock\Admin\Products::view( 1, 20, $view );
			remove_filter( 'query', $count );
			$this->assertLessThanOrEqual( 8, $ours, $view . ': ' . implode( "\n", $seen ) );
		}
	}
}
