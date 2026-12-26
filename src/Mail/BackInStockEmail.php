<?php
/**
 * The back-in-stock email (SPEC F5).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Mail;

/**
 * One message to one shopper for one product, through WooCommerce's mailer, so SMTP plugins and email logs
 * see it (P1). Its subject, heading, additional content and type are in WooCommerce → Settings → Emails.
 * Choosing whom to send to, claiming and deleting rows is Jobs\SendJob's.
 *
 * This file is loaded only inside the woocommerce_email_classes filter, when WC_Email exists.
 */
class BackInStockEmail extends \WC_Email {

	public const ID = 'perfbis_back_in_stock';

	/**
	 * The plugin's own sending switch is the only one; this email has no Cc or Bcc (§6 rule 12).
	 *
	 * @var bool
	 */
	protected $supports_cc_bcc = false;

	/**
	 * Set up the email's identity, templates and placeholders.
	 */
	public function __construct() {
		$this->id             = self::ID;
		$this->customer_email = true;
		$this->title          = __( 'Back in stock', 'performant-back-in-stock' );
		$this->description    = __( 'Sent once to a shopper who asked to be told when a sold-out product is back. The address is deleted after it is sent.', 'performant-back-in-stock' );
		$this->template_base  = PERFBIS_DIR . '/templates/';
		$this->template_html  = 'emails/back-in-stock.php';
		$this->template_plain = 'emails/plain/back-in-stock.php';
		$this->placeholders   = array(
			'{product_name}' => '',
			'{product_link}' => '',
		);
		parent::__construct();
	}

	/**
	 * Send the message for $product to $email, and nobody else.
	 *
	 * @param string      $email   The shopper's address.
	 * @param \WC_Product $product The product (or variation) that is back.
	 * @return bool What wp_mail() returned.
	 */
	public function send_to( string $email, \WC_Product $product ): bool {
		$this->object                         = $product;
		$this->recipient                      = $email;
		$this->placeholders['{product_name}'] = $product->get_name();
		$this->placeholders['{product_link}'] = $product->get_permalink();

		$this->setup_locale();
		$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), array() );
		$this->restore_locale();

		$this->object    = null;
		$this->recipient = '';
		return (bool) $sent;
	}

	/**
	 * Always on: the plugin's sending switch (Settings) is the one switch, so the owner can't stop every
	 * message from a second place by accident.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return true;
	}

	/**
	 * WooCommerce's fields without "Enable this email", Cc or Bcc.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		unset( $this->form_fields['enabled'], $this->form_fields['cc'], $this->form_fields['bcc'] );
	}

	/**
	 * WooCommerce builds every email on ordinary front-end pages, and reading an option that was never saved
	 * costs a query there (SPEC §6 rule 10). WooCommerce saves email settings autoloaded, so an option that is
	 * not among the autoloaded ones has not been saved: use the defaults without asking the database.
	 */
	public function init_settings() {
		if ( array_key_exists( $this->get_option_key(), wp_load_alloptions() ) ) {
			parent::init_settings();
			return;
		}
		$fields         = $this->get_form_fields();
		$this->settings = array_merge( array_fill_keys( array_keys( $fields ), '' ), wp_list_pluck( $fields, 'default' ) );
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '{product_name} is back in stock', 'performant-back-in-stock' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Back in stock', 'performant-back-in-stock' );
	}

	/**
	 * The HTML body.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', (string) $this->template_base );
	}

	/**
	 * The plain-text body.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', (string) $this->template_base );
	}

	/**
	 * What the templates get. No address: the body never shows or links it (§6 rule 5).
	 *
	 * @param bool $plain_text Whether this is the plain-text body.
	 * @return array<string, mixed>
	 */
	private function template_args( bool $plain_text ): array {
		return array(
			'product'            => $this->object,
			'product_name'       => $this->placeholders['{product_name}'],
			'product_link'       => $this->placeholders['{product_link}'],
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => false,
			'plain_text'         => $plain_text,
			'email'              => $this,
		);
	}
}
