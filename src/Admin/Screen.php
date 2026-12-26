<?php
/**
 * The admin screen: WooCommerce → Back in Stock (SPEC F6, F9, §9 Admin UI).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Admin;

use Performant\BackInStock\Settings;
use WP_Error;

/**
 * The submenu, the settings form and its save handler. Products table, results and status come later.
 */
final class Screen {

	const SLUG   = 'perfbis';
	const ACTION = 'perfbis_save_settings';

	/**
	 * Hook the menu and the save handler.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
	}

	/**
	 * Who may open the screen and save.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed for the Back in Stock screen.
		 *
		 * @param string $capability Default manage_woocommerce.
		 */
		return (string) apply_filters( 'perfbis_capability', 'manage_woocommerce' );
	}

	/**
	 * Add the one submenu under WooCommerce.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Back in Stock', 'performant-back-in-stock' ),
			__( 'Back in Stock', 'performant-back-in-stock' ),
			self::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Show the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to open this page.', 'performant-back-in-stock' ), '', array( 'response' => 403 ) );
		}
		$settings = Settings::get();
		$keep     = Settings::keep_data();
		$notice   = self::notice();
		if ( null !== $notice['form'] ) {
			$settings['consent_line'] = $notice['form']['consent_line'];
			$settings['button_label'] = $notice['form']['button_label'];
		}
		require PERFBIS_DIR . '/templates/admin/screen.php';
	}

	/**
	 * The notice to show after a save, and the typed text kept after an error.
	 *
	 * @return array{type: string, message: string, form: array{consent_line: string, button_label: string}|null}
	 */
	private static function notice(): array {
		$none = array(
			'type'    => '',
			'message' => '',
			'form'    => null,
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only result code.
		$result = isset( $_GET['perfbis_result'] ) ? sanitize_key( wp_unslash( $_GET['perfbis_result'] ) ) : '';
		if ( 'saved' === $result ) {
			return array(
				'type'    => 'success',
				'message' => __( 'Settings saved.', 'performant-back-in-stock' ),
				'form'    => null,
			);
		}
		if ( '' === $result ) {
			return $none;
		}
		$key  = self::transient_key();
		$kept = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $kept ) ) {
			return $none;
		}
		return array(
			'type'    => 'error',
			'message' => (string) ( $kept['message'] ?? '' ),
			'form'    => array(
				'consent_line' => (string) ( $kept['consent_line'] ?? '' ),
				'button_label' => (string) ( $kept['button_label'] ?? '' ),
			),
		);
	}

	/**
	 * Transient holding the typed text after a refused save.
	 */
	private static function transient_key(): string {
		return 'perfbis_form_' . get_current_user_id();
	}

	/**
	 * Handle the settings POST, then redirect back.
	 */
	public static function save(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'performant-back-in-stock' ), '', array( 'response' => 403 ) );
		}
		// Dies with 403 on a bad nonce.
		check_admin_referer( self::ACTION );
		// Nonce checked just above.
		$post  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$input = array(
			'sending'      => ! empty( $post['sending'] ),
			'keep_data'    => ! empty( $post['keep_data'] ),
			'consent_line' => $post['consent_line'] ?? '',
			'button_label' => $post['button_label'] ?? '',
		);

		$result = Settings::save( $input );
		$url    = admin_url( 'admin.php?page=' . self::SLUG );
		if ( $result instanceof WP_Error ) {
			set_transient(
				self::transient_key(),
				array(
					'message'      => $result->get_error_message(),
					'consent_line' => is_scalar( $input['consent_line'] ) ? sanitize_text_field( (string) $input['consent_line'] ) : '',
					'button_label' => is_scalar( $input['button_label'] ) ? sanitize_text_field( (string) $input['button_label'] ) : '',
				),
				MINUTE_IN_SECONDS
			);
			$url = add_query_arg( 'perfbis_result', $result->get_error_code(), $url );
		} else {
			$url = add_query_arg( 'perfbis_result', 'saved', $url );
		}
		wp_safe_redirect( $url );
		exit;
	}
}
