<?php
/**
 * Privacy: exporter, eraser and privacy-policy text (SPEC F7, §13).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Lifecycle;
use Performant\BackInStock\Privacy;
use Performant\BackInStock\Settings;
use Performant\BackInStock\Signups;

/**
 * Covers Privacy.
 */
class PrivacyTest extends LifecycleTestCase {

	public function set_up() {
		parent::set_up();
		Lifecycle::create_table();
		update_option( 'perfbis_secret', 'test-secret' );
	}

	private function product( string $name ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'product',
				'post_title'  => $name,
				'post_status' => 'publish',
			)
		);
	}

	private function count_rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Signups::table() ); // phpcs:ignore WordPress.DB -- a test.
	}

	public function test_exporter_lists_the_address_rows() {
		$one = $this->product( 'Blue mug' );
		$two = $this->product( 'Red mug' );
		Signups::add( $one, $one, 'Shopper@Example.com', Settings::consent_version() );
		Signups::add( $two, $two, 'Shopper@Example.com', Settings::consent_version() );
		Signups::add( $one, $one, 'other@example.com', Settings::consent_version() );

		$result = Privacy::export( 'shopper@example.com', 1 );

		$this->assertTrue( $result['done'] );
		$this->assertCount( 2, $result['data'] );
		$item = $result['data'][0];
		$this->assertSame( Privacy::GROUP_ID, $item['group_id'] );
		$values = array_column( $item['data'], 'value', 'name' );
		$this->assertSame( 'Blue mug', $values['Product'] );
		$this->assertNotEmpty( $values['Requested on'] );
		$this->assertSame( Settings::consent_line(), $values['Consent line shown'] );
		$this->assertSame( 'Shopper@Example.com', $values['Email'] );
		$this->assertSame( 'Red mug', array_column( $result['data'][1]['data'], 'value', 'name' )['Product'] );
	}

	public function test_exporter_for_an_unknown_address_is_empty() {
		$result = Privacy::export( 'nobody@example.com', 1 );
		$this->assertSame( array(), $result['data'] );
		$this->assertTrue( $result['done'] );
	}

	public function test_exporter_marks_lost_consent_line_and_deleted_product() {
		Signups::add( 987654, 987654, 'a@example.com', 99 );
		$values = array_column( Privacy::export( 'a@example.com', 1 )['data'][0]['data'], 'value', 'name' );
		$this->assertSame( 'Not kept', $values['Consent line shown'] );
		$this->assertSame( 'Deleted product #987654', $values['Product'] );
	}

	public function test_exporter_pages_by_100() {
		for ( $id = 1; $id <= 150; $id++ ) {
			Signups::add( 100000 + $id, 100000 + $id, 'a@example.com', 1 );
		}
		$first = Privacy::export( 'a@example.com', 1 );
		$this->assertCount( 100, $first['data'] );
		$this->assertFalse( $first['done'] );
		$second = Privacy::export( 'a@example.com', 2 );
		$this->assertCount( 50, $second['data'] );
		$this->assertTrue( $second['done'] );
	}

	public function test_eraser_deletes_only_the_address_rows() {
		Signups::add( 1, 1, 'Shopper@Example.com', 1 );
		Signups::add( 2, 2, 'Shopper@Example.com', 1 );
		Signups::add( 1, 1, 'other@example.com', 1 );

		$result = Privacy::erase( 'shopper@example.com', 1 );
		$this->assertTrue( $result['items_removed'] );
		$this->assertFalse( $result['items_retained'] );
		$this->assertSame( array(), $result['messages'] );
		$this->assertTrue( $result['done'] );
		$this->assertSame( 1, $this->count_rows() );
		$entry = \Performant\BackInStock\Jobs\Log::recent( 1 )[0];
		$this->assertSame( 'removed', $entry['event'] );
		$this->assertSame( 2, $entry['count'] );

		$this->assertFalse( Privacy::erase( 'shopper@example.com', 1 )['items_removed'] );
	}

	public function test_registers_with_wordpress_tools() {
		$this->assertArrayHasKey( 'performant-back-in-stock', apply_filters( 'wp_privacy_personal_data_exporters', array() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.
		$this->assertArrayHasKey( 'performant-back-in-stock', apply_filters( 'wp_privacy_personal_data_erasers', array() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.
	}

	public function test_policy_text_is_suggested() {
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		$this->assertSame( 10, has_action( 'admin_init', array( Privacy::class, 'add_policy_text' ) ) );
		// wp_add_privacy_policy_content() wants the admin, during admin_init; only ours runs, so other plugins' callbacks stay out of it.
		set_current_screen( 'privacy' );
		remove_all_actions( 'admin_init' );
		add_action( 'admin_init', array( Privacy::class, 'add_policy_text' ) );
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.
		set_current_screen( 'front' );
		$found = false;
		foreach ( \WP_Privacy_Policy_Content::get_suggested_policy_text() as $entry ) {
			if ( 'Performant Back in Stock' === $entry['plugin_name'] && str_contains( $entry['policy_text'], '12 months' ) ) {
				$found = true;
			}
		}
		$this->assertTrue( $found );
	}
}
