<?php
/**
 * Admin\Screen (SPEC F6, F9, §14).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Admin\Screen;
use Performant\BackInStock\Settings;

/**
 * Covers the menu, the save handler and the rendered screen.
 */
class ScreenTest extends LifecycleTestCase {

	/**
	 * Where the save handler redirected to.
	 *
	 * @var string
	 */
	private string $redirect = '';

	public function set_up() {
		parent::set_up();
		$this->redirect = '';
		add_filter(
			'wp_redirect',
			function ( $location ) {
				$this->redirect = $location;
				throw new \RuntimeException( 'redirect' );
			}
		);
		add_filter( 'wp_die_handler', fn() => fn( $message, $title, $args ) => throw new \RuntimeException( 'die:' . (int) ( $args['response'] ?? 0 ) ) );
		add_filter( 'wp_doing_ajax', '__return_false' );
	}

	public function tear_down() {
		$_POST = array();
		$_GET  = array();
		parent::tear_down();
	}

	private function login( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function admin(): void {
		$id   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user = new \WP_User( $id );
		$user->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $id );
	}

	/**
	 * Run the save handler; returns 'redirect', or 'die:<status>'.
	 *
	 * @param array $fields Posted fields.
	 * @param bool  $nonce  Whether to send a valid nonce.
	 */
	private function save( array $fields, bool $nonce = true ): string {
		$fields['_wpnonce'] = $nonce ? wp_create_nonce( Screen::ACTION ) : 'bad';
		$_POST              = wp_slash( $fields );
		$_REQUEST           = $_POST; // phpcs:ignore WordPress.Security.NonceVerification
		try {
			Screen::save();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return 'none';
	}

	public function test_submenu_exists_for_an_administrator() {
		global $submenu, $menu;
		$this->admin();
		$menu    = array( array( 'WooCommerce', 'manage_woocommerce', 'woocommerce' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		Screen::add_menu();
		$this->assertContains( Screen::SLUG, array_column( $submenu['woocommerce'] ?? array(), 2 ) );
	}

	public function test_an_editor_gets_403_and_changes_nothing() {
		$this->login( 'editor' );
		$this->assertSame( 'die:403', $this->save( array( 'sending' => '1' ) ) );
		$this->assertFalse( Settings::sending_on() );
		$this->expectExceptionMessage( 'die:403' );
		Screen::render();
	}

	public function test_a_bad_nonce_saves_nothing() {
		$this->admin();
		$this->assertSame( 'die:403', $this->save( array( 'sending' => '1' ), false ) );
		$this->assertFalse( Settings::sending_on() );
	}

	public function test_unticked_sending_stores_false() {
		$this->admin();
		Settings::save( array( 'sending' => true ) );
		$this->assertSame( 'redirect', $this->save( array( 'button_label' => 'Email me' ) ) );
		$this->assertFalse( Settings::sending_on() );
		$this->assertSame( 'Email me', Settings::button_label() );
		$this->assertStringContainsString( 'perfbis_result=saved', $this->redirect );
	}

	public function test_fair_sending_is_off_by_default_and_saves_from_the_post() {
		$this->admin();
		$this->assertFalse( Settings::fair_sending() );
		ob_start();
		Screen::render();
		$this->assertStringContainsString( 'id="perfbis-fair-sending"', ob_get_clean() );
		$this->assertSame( 'redirect', $this->save( array( 'fair_sending' => '1' ) ) );
		$this->assertTrue( Settings::fair_sending() );
		$this->assertSame( 'redirect', $this->save( array( 'button_label' => 'Email me' ) ) );
		$this->assertFalse( Settings::fair_sending() );
	}

	public function test_an_editor_or_a_bad_nonce_cannot_change_fair_sending() {
		$this->login( 'editor' );
		$this->assertSame( 'die:403', $this->save( array( 'fair_sending' => '1' ) ) );
		$this->assertFalse( Settings::fair_sending() );
		$this->admin();
		$this->assertSame( 'die:403', $this->save( array( 'fair_sending' => '1' ), false ) );
		$this->assertFalse( Settings::fair_sending() );
	}

	public function test_a_201_character_consent_line_stores_nothing() {
		$this->admin();
		$before = Settings::consent_line();
		$this->assertSame( 'redirect', $this->save( array( 'consent_line' => str_repeat( 'a', 201 ) ) ) );
		$this->assertSame( $before, Settings::consent_line() );
		$this->assertStringContainsString( 'perfbis_result=perfbis_too_long', $this->redirect );
	}

	public function test_a_40_character_label_is_stored() {
		$this->admin();
		$label = str_repeat( 'b', 40 );
		$this->save( array( 'button_label' => $label ) );
		$this->assertSame( $label, Settings::button_label() );
	}

	public function test_the_screen_escapes_the_consent_line_and_shows_the_kept_line() {
		$this->admin();
		update_option( Settings::OPTION, array( 'consent_line' => '<script>alert(1)</script>' ) );
		update_option( Settings::KEEP_OPTION, '1' );
		ob_start();
		Screen::render();
		$html = ob_get_clean();
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringContainsString( 'Data is kept when the plugin is deleted.', $html );
	}

	public function test_the_keep_data_label_names_the_expected_back_lines() {
		$this->admin();
		ob_start();
		Screen::render();
		$this->assertStringContainsString( 'Keep waiting requests, settings and expected-back lines when the plugin is deleted', ob_get_clean() );
	}

	public function test_the_kept_line_is_absent_without_keep_data() {
		$this->admin();
		ob_start();
		Screen::render();
		$this->assertStringNotContainsString( 'Data is kept', ob_get_clean() );
	}
}
