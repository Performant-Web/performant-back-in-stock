<?php
/**
 * Form\Handler (SPEC F3, F1, §6, §9, §10).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Form\Guard;
use Performant\BackInStock\Form\Handler;
use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Settings;
use Performant\BackInStock\Signups;
use WC_Product_Grouped;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;

require_once __DIR__ . '/LabType.php';

/**
 * Covers the endpoint's checks, stored row and redirect.
 */
class HandlerTest extends LifecycleTestCase {

	/**
	 * Location and status the handler redirected to.
	 *
	 * @var array
	 */
	private array $redirect = array();

	public function set_up() {
		parent::set_up();
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'test-secret' );
		update_option( Settings::OPTION, array( 'sending' => true ) );
		delete_transient( Guard::HOUR_KEY );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->redirect            = array();
		add_filter(
			'wp_redirect',
			function ( $location, $status ) {
				$this->redirect = array( $location, $status );
				throw new \RuntimeException( 'redirect' );
			},
			10,
			2
		);
		add_filter( 'wp_die_handler', fn() => fn( $message, $title, $args ) => throw new \RuntimeException( 'die:' . (int) ( $args['response'] ?? 0 ) ) );
		add_filter( 'wp_doing_ajax', '__return_false' );
	}

	public function tear_down() {
		$_POST = array();
		unset( $_SERVER['REQUEST_METHOD'] );
		parent::tear_down();
	}

	private function simple( string $stock = 'outofstock' ): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Thing' );
		$product->set_status( 'publish' );
		$product->set_manage_stock( false );
		$product->set_stock_status( $stock );
		$product->save();
		return $product;
	}

	private function count_rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Signups::table() ); // phpcs:ignore WordPress.DB -- a test.
	}

	/**
	 * Run the handler; returns the result code, or 'die:<status>'.
	 *
	 * @param array $fields Posted fields.
	 */
	private function post( array $fields ): string {
		$_POST = wp_slash( $fields );
		try {
			Handler::handle();
		} catch ( \RuntimeException $e ) {
			if ( 0 === strpos( $e->getMessage(), 'die:' ) ) {
				return $e->getMessage();
			}
		}
		$this->assertSame( 303, $this->redirect[1] );
		parse_str( (string) wp_parse_url( $this->redirect[0], PHP_URL_QUERY ), $query );
		$this->assertStringEndsWith( '#perfbis-form', $this->redirect[0] );
		$this->assertStringNotContainsString( 'a@example.com', rawurldecode( $this->redirect[0] ) );
		$this->assertStringNotContainsString( 'sig', $this->redirect[0] );
		foreach ( headers_list() as $header ) {
			$this->assertStringNotContainsStringIgnoringCase( 'set-cookie: perfbis', $header );
		}
		return $query['perfbis'];
	}

	private function target(): string {
		return remove_query_arg( 'perfbis', strtok( $this->redirect[0], '#' ) );
	}

	private function fields( int $id, array $extra = array() ): array {
		return array_merge(
			array(
				'perfbis_product' => (string) $id,
				'perfbis_email'   => 'a@example.com',
				'perfbis_field'   => '',
				'perfbis_sig'     => Guard::signature( $id ),
			),
			$extra
		);
	}

	public function test_valid_signup_as_guest_and_customer() {
		$id    = $this->simple()->get_id();
		$fired = array();
		add_action(
			'perfbis_signup_added',
			function ( ...$args ) use ( &$fired ) {
				$fired[] = $args;
			},
			10,
			2
		);
		$this->assertSame( 'thanks', $this->post( $this->fields( $id ) ) );
		$this->assertSame( get_permalink( $id ), $this->target() );
		$this->assertSame( array( array( $id, $id ) ), $fired );
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT * FROM ' . Signups::table(), ARRAY_A ); // phpcs:ignore WordPress.DB -- a test.
		$this->assertSame( 'a@example.com', $row['email'] );
		$this->assertSame( (string) Settings::consent_version(), $row['consent_version'] );
		$this->assertLessThanOrEqual( 2, abs( time() - strtotime( $row['consent_at'] . ' UTC' ) ) );

		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( 'thanks', $this->post( $this->fields( $id, array( 'perfbis_email' => 'b@example.com' ) ) ) );
		$this->assertSame( 2, $this->count_rows() );
	}

	public function test_variation_redirects_to_parent() {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Var' );
		$parent->set_status( 'publish' );
		$parent->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_status( 'publish' );
		$variation->set_manage_stock( false );
		$variation->set_stock_status( 'outofstock' );
		$variation->save();
		$this->assertSame( 'thanks', $this->post( $this->fields( $variation->get_id() ) ) );
		$this->assertSame( get_permalink( $parent->get_id() ), $this->target() );
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT * FROM ' . Signups::table(), ARRAY_A ); // phpcs:ignore WordPress.DB -- a test.
		$this->assertSame( (string) $variation->get_id(), $row['product_id'] );
		$this->assertSame( (string) $parent->get_id(), $row['parent_id'] );
	}

	public function test_child_post_returns_to_the_group() {
		$a     = $this->simple()->get_id();
		$e     = $this->simple()->get_id();
		$group = new WC_Product_Grouped();
		$group->set_name( 'Group' );
		$group->set_status( 'publish' );
		$group->set_children( array( $a, $e ) );
		$group->save();
		$other = new WC_Product_Grouped();
		$other->set_name( 'Other' );
		$other->set_status( 'publish' );
		$other->set_children( array( $e ) );
		$other->save();

		$this->assertSame( 'thanks', $this->post( $this->fields( $a, array( 'perfbis_group' => (string) $group->get_id() ) ) ) );
		$this->assertSame( get_permalink( $group->get_id() ), $this->target() );
		$this->assertStringEndsWith( 'perfbis=thanks#perfbis-form', $this->redirect[0] );
		$this->assertSame( 1, $this->count_rows() );
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT * FROM ' . Signups::table(), ARRAY_A ); // phpcs:ignore WordPress.DB -- a test.
		$this->assertSame( (string) $a, $row['product_id'] );
		$this->assertSame( (string) $a, $row['parent_id'] );

		$again = $this->fields(
			$a,
			array(
				'perfbis_group' => (string) $other->get_id(),
				'perfbis_email' => 'c@example.com',
			)
		);
		$this->assertSame( 'thanks', $this->post( $again ) );
		$this->assertSame( get_permalink( $a ), $this->target() );
	}

	public function test_child_post_with_another_childs_signature_stores_nothing() {
		$a = $this->simple()->get_id();
		$e = $this->simple()->get_id();
		$this->assertSame( 'retry', $this->post( $this->fields( $a, array( 'perfbis_sig' => Guard::signature( $e ) ) ) ) );
		$this->assertSame( 0, $this->count_rows() );
	}

	public function test_listed_type_signs_up_and_unlisted_does_not() {
		LabType::register();
		$id = LabType::make()->get_id();
		$this->assertSame( 'not_sold_out', $this->post( $this->fields( $id ) ) );
		$this->assertSame( 0, $this->count_rows() );

		$this->redirect = array();
		$add            = fn( $types ) => array_merge( $types, array( LabType::TYPE ) );
		add_filter( 'perfbis_product_types', $add );
		$this->assertSame( 'thanks', $this->post( $this->fields( $id ) ) );
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT * FROM ' . Signups::table(), ARRAY_A ); // phpcs:ignore WordPress.DB -- a test.
		$this->assertSame( (string) $id, $row['product_id'] );
		$this->assertSame( (string) $id, $row['parent_id'] );
		$this->assertSame( 1, $this->count_rows() );
		remove_filter( 'perfbis_product_types', $add );
	}

	public function test_same_post_again_stores_nothing() {
		$id = $this->simple()->get_id();
		$this->post( $this->fields( $id ) );
		$this->assertSame( 'thanks', $this->post( $this->fields( $id ) ) );
		$this->assertSame( 1, $this->count_rows() );
	}

	public function test_failing_cases() {
		$id    = $this->simple()->get_id();
		$stock = $this->simple( 'instock' )->get_id();
		$back  = $this->simple( 'onbackorder' )->get_id();
		$cases = array(
			array( 'thanks', $this->fields( $id, array( 'perfbis_field' => 'x' ) ) ),
			array( 'retry', array_diff_key( $this->fields( $id ), array( 'perfbis_sig' => 1 ) ) ),
			array( 'retry', $this->fields( $id, array( 'perfbis_sig' => 'forged' ) ) ),
			array( 'retry', $this->fields( $id, array( 'perfbis_sig' => Guard::signature( $id, intdiv( time(), DAY_IN_SECONDS ) - 2 ) ) ) ),
			array( 'not_sold_out', $this->fields( $stock ) ),
			array( 'not_sold_out', $this->fields( $back ) ),
			array( 'invalid', $this->fields( $id, array( 'perfbis_email' => 'not-an-email' ) ) ),
			array( 'invalid', $this->fields( $id, array( 'perfbis_email' => '' ) ) ),
			array( 'invalid', $this->fields( $id, array( 'perfbis_email' => str_repeat( 'a', 179 ) . '@example.com' ) ) ),
		);
		foreach ( $cases as $i => $case ) {
			$this->assertSame( $case[0], $this->post( $case[1] ), 'case ' . $i );
		}
		update_option( Settings::OPTION, array( 'sending' => false ) );
		$this->assertSame( 'not_sold_out', $this->post( $this->fields( $id ) ) );
		$this->assertSame( 0, $this->count_rows() );
	}

	public function test_international_address_is_refused_and_stored_nothing() {
		$id = $this->simple()->get_id();
		foreach ( array( "jos\u{e9}@example.com", "jose@ex\u{e4}mple.de" ) as $email ) {
			$this->assertSame( 'invalid', $this->post( $this->fields( $id, array( 'perfbis_email' => $email ) ) ), $email );
		}
		$this->assertSame( 0, $this->count_rows() );
	}

	public function test_ascii_form_of_international_domain_is_stored_as_typed() {
		$id = $this->simple()->get_id();
		$this->assertSame( 'thanks', $this->post( $this->fields( $id, array( 'perfbis_email' => 'jose@xn--exmple-cua.de' ) ) ) );
		global $wpdb;
		$this->assertSame( 'jose@xn--exmple-cua.de', $wpdb->get_var( 'SELECT email FROM ' . Signups::table() ) ); // phpcs:ignore WordPress.DB -- a test.
	}

	public function test_length_boundary_190_accepted_191_refused() {
		$id    = $this->simple()->get_id();
		$local = str_repeat( 'a', 64 );
		$at190 = $local . '@' . str_repeat( 'b', 63 ) . '.' . str_repeat( 'c', 57 ) . '.com';
		$at191 = $local . '@' . str_repeat( 'b', 63 ) . '.' . str_repeat( 'c', 58 ) . '.com';
		$this->assertSame( 190, strlen( $at190 ) );
		$this->assertSame( 191, strlen( $at191 ) );
		$this->assertSame( 'invalid', $this->post( $this->fields( $id, array( 'perfbis_email' => $at191 ) ) ) );
		$this->assertSame( 0, $this->count_rows() );
		$this->assertSame( 'thanks', $this->post( $this->fields( $id, array( 'perfbis_email' => $at190 ) ) ) );
		global $wpdb;
		$this->assertSame( $at190, $wpdb->get_var( 'SELECT email FROM ' . Signups::table() ) ); // phpcs:ignore WordPress.DB -- a test.
	}

	public function test_upper_case_address_makes_one_row() {
		$id = $this->simple()->get_id();
		$this->assertSame( 'thanks', $this->post( $this->fields( $id, array( 'perfbis_email' => 'Shopper@Example.com' ) ) ) );
		$this->assertSame( 'thanks', $this->post( $this->fields( $id, array( 'perfbis_email' => 'shopper@example.com' ) ) ) );
		$this->assertSame( 1, $this->count_rows() );
	}

	public function test_limits() {
		$id    = $this->simple()->get_id();
		$other = $this->simple()->get_id();
		foreach ( array( 'per_product', 'total', 'per_address', 'per_hour' ) as $name ) {
			$this->assertSame( 'thanks', $this->post( $this->fields( $id, array( 'perfbis_email' => $name . '@example.com' ) ) ) );
			$lower  = fn( $limits ) => array_merge( $limits, array( $name => 1 ) );
			add_filter( 'perfbis_limits', $lower );
			$before = $this->count_rows();
			$this->assertSame( 'limit', $this->post( $this->fields( 'per_address' === $name ? $other : $id, array( 'perfbis_email' => ( 'per_address' === $name ? $name : 'new-' . $name ) . '@example.com' ) ) ), $name );
			$this->assertSame( $before, $this->count_rows() );
			remove_filter( 'perfbis_limits', $lower );
			delete_transient( Guard::HOUR_KEY );
			global $wpdb;
			$wpdb->query( 'DELETE FROM ' . Signups::table() ); // phpcs:ignore WordPress.DB -- a test.
		}
	}

	public function test_non_product_and_method() {
		$this->assertSame( 'die:400', $this->post( $this->fields( self::factory()->post->create() ) ) );
		$this->assertSame( 'die:400', $this->post( array() ) );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertSame( 'die:405', $this->post( $this->fields( $this->simple()->get_id() ) ) );
		$this->assertSame( 0, $this->count_rows() );
	}

	public function test_budget_and_no_outside_calls() {
		$id    = $this->simple()->get_id();
		$calls = 0;
		$ours  = 0;
		add_filter(
			'pre_http_request',
			function ( $pre ) use ( &$calls ) {
				++$calls;
				return $pre;
			}
		);
		add_filter(
			'pre_wp_mail',
			function ( $pre ) use ( &$calls ) {
				++$calls;
				return $pre;
			}
		);
		add_filter(
			'query',
			function ( $sql ) use ( &$ours ) {
				foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
					if ( isset( $frame['file'] ) && false !== strpos( $frame['file'], '/src/' ) && false === strpos( $frame['file'], '/tests/' ) ) {
						++$ours;
						break;
					}
				}
				return $sql;
			}
		);
		$this->post( $this->fields( $id ) );
		$this->assertLessThanOrEqual( 6, $ours );
		$this->assertSame( 0, $calls );
		$this->assertSame( 1, $this->count_rows() );
	}

	public function test_messages() {
		foreach ( array( 'thanks', 'invalid', 'not_sold_out', 'limit', 'retry' ) as $code ) {
			$this->assertNotSame( '', Handler::message( $code ) );
		}
		$this->assertSame( '', Handler::message( 'x' ) );
	}
}
