<?php
/**
 * Settings: defaults, validation, consent-line versions (SPEC F1, F9, §9).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Settings;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Settings.
 */
class SettingsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfbis_settings' );
		delete_option( 'perfbis_keep_data' );
		delete_option( 'perfbis_consent_history' );
	}

	public function test_defaults_when_nothing_is_stored() {
		$this->assertSame( Settings::defaults(), Settings::get() );
		$this->assertFalse( Settings::sending_on() );
		$this->assertSame( 'Notify me', Settings::button_label() );
		$this->assertSame( 1, Settings::consent_version() );
		$this->assertFalse( Settings::keep_data() );
	}

	public function test_a_broken_option_reads_as_the_defaults() {
		update_option( 'perfbis_settings', 'junk' );
		$this->assertSame( Settings::defaults(), Settings::get() );
	}

	public function test_consent_line_length_limit() {
		$before = get_option( 'perfbis_settings' );
		$result = Settings::save( array( 'consent_line' => str_repeat( 'a', 201 ) ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfbis_too_long', $result->get_error_code() );
		$this->assertSame( 'The consent line can be 200 characters at most.', $result->get_error_message() );
		$this->assertSame( $before, get_option( 'perfbis_settings' ) );

		$line = str_repeat( 'é', 200 );
		$this->assertTrue( Settings::save( array( 'consent_line' => $line ) ) );
		$this->assertSame( $line, Settings::consent_line() );
	}

	public function test_button_label_length_limit() {
		$result = Settings::save( array( 'button_label' => str_repeat( 'a', 41 ) ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'The button label can be 40 characters at most.', $result->get_error_message() );
		$this->assertFalse( get_option( 'perfbis_settings' ) );

		$this->assertTrue( Settings::save( array( 'button_label' => str_repeat( 'b', 40 ) ) ) );
		$this->assertSame( str_repeat( 'b', 40 ), Settings::button_label() );
	}

	public function test_empty_or_html_only_texts_store_the_default_and_html_is_stripped() {
		$this->assertTrue(
			Settings::save(
				array(
					'consent_line' => '<b></b>  ',
					'button_label' => '',
				)
			)
		);
		$this->assertSame( Settings::defaults()['consent_line'], Settings::consent_line() );
		$this->assertSame( 'Notify me', Settings::button_label() );

		Settings::save( array( 'button_label' => '<b>Hi</b>' ) );
		$this->assertSame( 'Hi', Settings::button_label() );
	}

	public function test_consent_versions_and_history() {
		Settings::save( array( 'consent_line' => 'Line 2' ) );
		$this->assertSame( 2, Settings::consent_version() );
		$history = get_option( 'perfbis_consent_history' );
		$this->assertSame( 1, $history[0]['version'] );
		$this->assertSame( Settings::defaults()['consent_line'], $history[0]['line'] );

		Settings::save( array( 'consent_line' => 'Line 2' ) );
		$this->assertSame( 2, Settings::consent_version() );
		$this->assertCount( 1, get_option( 'perfbis_consent_history' ) );

		$this->assertSame( Settings::defaults()['consent_line'], Settings::consent_line_for( 1 ) );
		$this->assertSame( 'Line 2', Settings::consent_line_for( 2 ) );
		$this->assertSame( '', Settings::consent_line_for( 9 ) );
	}

	public function test_twelve_changes_keep_ten_history_entries() {
		for ( $i = 2; $i <= 13; $i++ ) {
			Settings::save( array( 'consent_line' => "Line $i" ) );
		}
		$this->assertSame( 13, Settings::consent_version() );
		$history = get_option( 'perfbis_consent_history' );
		$this->assertSame( range( 12, 3 ), array_column( $history, 'version' ) );
		$this->assertSame( '', Settings::consent_line_for( 2 ) );
		$this->assertSame( 'Line 5', Settings::consent_line_for( 5 ) );
	}

	public function test_keep_data_is_saved_and_not_autoloaded() {
		global $wpdb;
		Settings::save( array( 'keep_data' => true ) );
		$this->assertTrue( Settings::keep_data() );
		$autoload = $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'perfbis_keep_data'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertNotContains( $autoload, array( 'yes', 'on', 'auto-on', 'auto' ) );
	}

	public function test_the_default_button_label_is_not_stored_so_it_can_be_translated() {
		$saved = Settings::save(
			array(
				'sending'      => true,
				'button_label' => 'Notify me',
			)
		);
		$this->assertTrue( $saved );
		$this->assertSame( '', get_option( 'perfbis_settings' )['button_label'] );

		$filter = static function ( $translation, $text, $domain ) {
			return 'Notify me' === $text && 'performant-back-in-stock' === $domain ? 'Benachrichtigen' : $translation;
		};
		add_filter( 'gettext', $filter, 10, 3 );
		$this->assertSame( 'Benachrichtigen', Settings::button_label() );

		Settings::save( array( 'button_label' => 'Email me' ) );
		$this->assertSame( 'Email me', Settings::button_label() );
		remove_filter( 'gettext', $filter, 10 );
	}

	public function test_sending_switch_is_saved() {
		Settings::save( array( 'sending' => true ) );
		$this->assertTrue( Settings::sending_on() );
	}

	public function test_reading_runs_no_queries_after_the_first_load() {
		global $wpdb;
		Settings::save( array( 'button_label' => 'Tell me' ) );
		Settings::get();
		$before = $wpdb->num_queries;
		Settings::get();
		Settings::sending_on();
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_stored_size_budget() {
		Settings::save(
			array(
				'consent_line' => str_repeat( 'a', 200 ),
				'button_label' => str_repeat( 'b', 40 ),
				'sending'      => true,
				'fair_sending' => true,
			)
		);
		update_option( 'perfbis_db_version', 1 );
		$size = strlen( serialize( get_option( 'perfbis_settings' ) ) ) + strlen( serialize( get_option( 'perfbis_db_version' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$this->assertLessThan( 800, $size );
	}

	public function test_fair_sending_defaults_off_is_saved_and_kept() {
		$this->assertFalse( Settings::fair_sending() );
		Settings::save( array( 'fair_sending' => true ) );
		$this->assertTrue( Settings::fair_sending() );
		Settings::save( array( 'button_label' => 'Tell me' ) );
		$this->assertTrue( Settings::fair_sending() );
	}
}
