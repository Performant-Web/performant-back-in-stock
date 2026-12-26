<?php
/**
 * Mail\BackInStockEmail (SPEC F5, §6 rules 5 and 12).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Tests;

use Performant\BackInStock\Mail\BackInStockEmail;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers the WooCommerce email: registration, settings, placeholders and the one message it sends.
 */
class BackInStockEmailTest extends WP_UnitTestCase {

	private const SENTENCE_1 = 'You asked us to tell you when this was back. This is the only message we will send about it, and we have deleted your address.';
	private const SENTENCE_2 = 'It may sell out again.';
	private const SETTINGS   = 'woocommerce_perfbis_back_in_stock_settings';

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		// A fresh mailer each test: WC_Emails adds its header and footer hooks in its constructor, and the
		// test case removes them after each test. This also loads WC_Email.
		$instance = new \ReflectionProperty( \WC_Emails::class, 'instance' );
		$instance->setAccessible( true );
		$instance->setValue( null, null );
		WC()->mailer();
		delete_option( self::SETTINGS );
		reset_phpmailer_instance();
	}

	public function tear_down() {
		delete_option( self::SETTINGS );
		reset_phpmailer_instance();
		parent::tear_down();
	}

	private function email(): BackInStockEmail {
		$emails = WC()->mailer()->get_emails();
		$this->assertArrayHasKey( 'perfbis_back_in_stock', $emails );
		// A fresh instance reads the settings as they are now.
		return new BackInStockEmail();
	}

	private function simple(): WC_Product_Simple {
		$product = new WC_Product_Simple();
		$product->set_name( 'Sold Thing' );
		$product->set_status( 'publish' );
		$product->set_stock_status( 'instock' );
		$product->save();
		return $product;
	}

	private function sent(): \MockPHPMailer {
		$mailer = tests_retrieve_phpmailer_instance();
		$this->assertCount( 1, $mailer->mock_sent, 'exactly one message' );
		return $mailer;
	}

	/**
	 * URLs in a message body.
	 *
	 * @param string $body The body.
	 * @return string[]
	 */
	private function urls( string $body ): array {
		preg_match_all( '#https?://[^\s"\'<>]+#', $body, $m );
		return $m[0];
	}

	public function test_registered_with_its_id_and_no_enabled_box() {
		$found = null;
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( 'perfbis_back_in_stock' === $email->id ) {
				$found = $email;
			}
		}
		$this->assertInstanceOf( BackInStockEmail::class, $found );
		$this->assertSame( self::SETTINGS, $found->get_option_key() );
		$this->assertArrayNotHasKey( 'enabled', $found->get_form_fields() );
		$this->assertArrayNotHasKey( 'cc', $found->get_form_fields() );
		$this->assertArrayNotHasKey( 'bcc', $found->get_form_fields() );
		$this->assertTrue( $found->is_enabled() );
		$this->assertTrue( $found->is_customer_email() );
	}

	public function test_sends_one_message_to_the_address_only() {
		$product = $this->simple();
		$this->assertTrue( $this->email()->send_to( 'a@example.com', $product ) );
		$mail = $this->sent()->get_sent();
		$this->assertSame( array( array( 'a@example.com', '' ) ), $mail->to );
		$this->assertSame( array(), $mail->cc );
		$this->assertSame( array(), $mail->bcc );
		$this->assertSame( 'Sold Thing is back in stock', $mail->subject );
		$this->assertStringContainsString( $product->get_permalink(), html_entity_decode( $mail->body ) );
		$this->assertStringContainsString( self::SENTENCE_1, $mail->body );
		$this->assertStringContainsString( self::SENTENCE_2, $mail->body );
	}

	public function test_placeholders_in_subject_and_additional_content() {
		update_option( 'blogname', 'Shop Name' );
		update_option(
			self::SETTINGS,
			array(
				'subject'            => '{product_name} – {site_title}',
				'additional_content' => 'See {product_link}',
			)
		);
		$product = $this->simple();
		$this->assertTrue( $this->email()->send_to( 'a@example.com', $product ) );
		$mail = $this->sent()->get_sent();
		$this->assertSame( 'Sold Thing – Shop Name', $mail->subject );
		$this->assertStringContainsString( 'See ' . $product->get_permalink(), html_entity_decode( $mail->body ) );
	}

	public function test_variation_link_and_name() {
		$owner     = new WC_Product_Variable();
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'Large', 'Small' ) );
		$attribute->set_variation( true );
		$attribute->set_visible( true );
		$owner->set_name( 'Shirt' );
		$owner->set_status( 'publish' );
		$owner->set_attributes( array( $attribute ) );
		$owner->save();
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $owner->get_id() );
		$variation->set_attributes( array( 'size' => 'Large' ) );
		$variation->set_stock_status( 'instock' );
		$variation->save();
		$variation = wc_get_product( $variation->get_id() );

		$this->assertTrue( $this->email()->send_to( 'a@example.com', $variation ) );
		$mail = $this->sent()->get_sent();
		$this->assertStringContainsString( 'Large', $mail->subject );
		$this->assertStringContainsString( 'attribute_size=Large', $variation->get_permalink() );
		$this->assertStringContainsString( $variation->get_permalink(), html_entity_decode( $mail->body ) );
	}

	public function test_plain_text() {
		update_option( self::SETTINGS, array( 'email_type' => 'plain' ) );
		$product = $this->simple();
		$this->assertTrue( $this->email()->send_to( 'a@example.com', $product ) );
		$body = $this->sent()->get_sent()->body;
		$this->assertDoesNotMatchRegularExpression( '#</?[a-z][^>]*>#i', $body );
		$this->assertStringContainsString( $product->get_permalink(), $body );
		$this->assertStringContainsString( 'Sold Thing', $body );
		$this->assertStringContainsString( self::SENTENCE_2, $body );
		// Plain text is wrapped at 70 characters: compare without line breaks.
		$this->assertStringContainsString( self::SENTENCE_1, preg_replace( '/\s+/', ' ', $body ) );
	}

	public function test_no_url_carries_the_address() {
		update_option( self::SETTINGS, array( 'additional_content' => 'See {product_link}' ) );
		$address = 'a+b@example.com';
		$this->assertTrue( $this->email()->send_to( $address, $this->simple() ) );
		$urls = $this->urls( $this->sent()->get_sent()->body );
		$this->assertNotEmpty( $urls );
		foreach ( $urls as $url ) {
			foreach ( array( $address, rawurlencode( $address ), urlencode( $address ), 'a@example', 'a%40example' ) as $needle ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- a test of both encodings.
				$this->assertStringNotContainsString( $needle, $url );
			}
		}
	}

	public function test_returns_false_when_mail_fails() {
		add_filter( 'pre_wp_mail', '__return_false' );
		$this->assertFalse( $this->email()->send_to( 'a@example.com', $this->simple() ) );
	}

	/**
	 * WooCommerce builds every email on ordinary pages; an unsaved settings option must not cost a query
	 * there (SPEC §6 rule 10).
	 */
	public function test_unsaved_settings_cost_no_query() {
		global $wpdb;
		wp_cache_delete( 'notoptions', 'options' );
		$before = $wpdb->num_queries;
		$email  = new BackInStockEmail();
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertSame( 'html', $email->get_email_type() );
	}

	public function test_saved_settings_are_read() {
		update_option( self::SETTINGS, array( 'heading' => 'It is back' ), true );
		$this->assertSame( 'It is back', ( new BackInStockEmail() )->get_heading() );
	}
}
