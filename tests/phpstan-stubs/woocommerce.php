<?php
/**
 * The part of WooCommerce's email API that Mail\BackInStockEmail uses, for PHPStan only. We don't ship or
 * require WooCommerce's full stubs (no new dependency); the signatures follow WooCommerce 11.
 *
 * @package Performant\BackInStock
 */

// phpcs:disable

class WC_Email {
	/** @var string */
	public $id;
	/** @var string */
	public $title;
	/** @var string */
	public $description;
	/** @var string|null */
	public $template_base;
	/** @var string */
	public $template_html;
	/** @var string */
	public $template_plain;
	/** @var string */
	public $recipient;
	/** @var mixed */
	public $object;
	/** @var array<string, string> */
	public $placeholders = array();
	/** @var array<string, array<string, mixed>> */
	public $form_fields = array();
	/** @var array<string, mixed> */
	public $settings = array();
	/** @var bool */
	protected $customer_email = false;
	/** @var bool */
	protected $supports_cc_bcc = true;

	public function __construct() {}
	/** @return void */
	public function init_form_fields() {}
	/** @return void */
	public function init_settings() {}
	/** @return string */
	public function get_option_key() { return ''; }
	/** @return array<string, array<string, mixed>> */
	public function get_form_fields() { return array(); }
	/** @return bool */
	public function is_enabled() { return true; }
	/** @return string */
	public function get_default_subject() { return ''; }
	/** @return string */
	public function get_default_heading() { return ''; }
	/** @return string */
	public function get_content_html() { return ''; }
	/** @return string */
	public function get_content_plain() { return ''; }
	/** @return string */
	public function get_content() { return ''; }
	/** @return string */
	public function get_recipient() { return ''; }
	/** @return string */
	public function get_subject() { return ''; }
	/** @return string */
	public function get_heading() { return ''; }
	/** @return string */
	public function get_headers() { return ''; }
	/** @return string */
	public function get_additional_content() { return ''; }
	/** @return void */
	public function setup_locale() {}
	/** @return void */
	public function restore_locale() {}
	/**
	 * @param string|string[] $to
	 * @param string          $subject
	 * @param string          $message
	 * @param string|string[] $headers
	 * @param string[]        $attachments
	 * @return bool
	 */
	public function send( $to, $subject, $message, $headers, $attachments ) { return true; }
}

/**
 * @param string               $template_name
 * @param array<string, mixed> $args
 * @param string               $template_path
 * @param string               $default_path
 * @return string
 */
function wc_get_template_html( $template_name, $args = array(), $template_path = '', $default_path = '' ) { return ''; }
