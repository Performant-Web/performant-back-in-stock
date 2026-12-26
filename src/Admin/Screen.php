<?php
/**
 * The admin screen: WooCommerce → Back in Stock (SPEC F6, F9, §9 Admin UI).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Admin;

use Performant\BackInStock\FairShare;
use Performant\BackInStock\Jobs\Log;
use Performant\BackInStock\Settings;
use Performant\BackInStock\Signups;
use Performant\BackInStock\Status;
use Performant\BackInStock\StockWatcher;
use WP_Error;

/**
 * The submenu, the settings form, the waiting-products table with its two actions, and the last
 * results. Never shows or handles an address. Status comes later.
 */
final class Screen {

	const SLUG        = 'perfbis';
	const ACTION      = 'perfbis_save_settings';
	const SEND_ACTION = 'perfbis_send_now';
	const DROP_ACTION = 'perfbis_remove';
	const PER_PAGE    = 20;

	/**
	 * Hook the menu and the save handler.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
		add_action( 'admin_post_' . self::SEND_ACTION, array( self::class, 'send_now' ) );
		add_action( 'admin_post_' . self::DROP_ACTION, array( self::class, 'remove' ) );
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
		$counts   = Status::counts();
		$status   = Status::header( $counts );
		$products = Products::view( self::page_number(), self::PER_PAGE, self::view_name() );
		$results  = Log::recent( 20 );
		$ids      = array_filter( array_map( 'intval', array_column( $results, 'product_id' ) ) );
		if ( $ids ) {
			_prime_post_caches( array_values( array_unique( $ids ) ), false, false ); // One query for the results' names.
		}
		require PERFBIS_DIR . '/templates/admin/screen.php';
	}

	/**
	 * The view asked for, from ?perfbis_view=; Products::view() turns an unknown name into "all".
	 */
	private static function view_name(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view name.
		return isset( $_GET['perfbis_view'] ) ? sanitize_key( wp_unslash( $_GET['perfbis_view'] ) ) : '';
	}

	/**
	 * The table page asked for, from ?paged=.
	 */
	private static function page_number(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only page number.
		return isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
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
		$result   = isset( $_GET['perfbis_result'] ) ? sanitize_key( wp_unslash( $_GET['perfbis_result'] ) ) : '';
		$messages = self::action_messages();
		if ( isset( $messages[ $result ] ) ) {
			return array(
				'type'    => 'soldout' === $result ? 'warning' : 'success',
				'message' => $messages[ $result ],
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
	 * Notices after a save or an action, by result code. Counts only, never an address.
	 *
	 * @return array<string, string>
	 */
	private static function action_messages(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only count.
		$count = isset( $_GET['perfbis_count'] ) ? absint( wp_unslash( $_GET['perfbis_count'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only count.
		$left = isset( $_GET['perfbis_left'] ) ? absint( wp_unslash( $_GET['perfbis_left'] ) ) : 0;
		/* translators: %d: how many people a message is being sent to. */
		$sent = sprintf( _n( 'Sending to %d person has started.', 'Sending to %d people has started.', $count, 'performant-back-in-stock' ), $count );
		if ( $left > 0 ) {
			$sent = sprintf(
				/* translators: 1: how many people a message is being sent to, 2: how many are still waiting. */
				_n( 'Sending to %1$d person has started. %2$d are still waiting: fewer units are in stock than requests.', 'Sending to %1$d people has started. %2$d are still waiting: fewer units are in stock than requests.', $count, 'performant-back-in-stock' ),
				$count,
				$left
			);
		}
		return array(
			'saved'   => __( 'Settings saved.', 'performant-back-in-stock' ),
			'sent'    => $sent,
			/* translators: %d: how many waiting requests were removed. */
			'removed' => sprintf( _n( 'Removed %d request.', 'Removed %d requests.', $count, 'performant-back-in-stock' ), $count ),
			'soldout' => __( 'This product is sold out, so nothing was sent.', 'performant-back-in-stock' ),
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
			'fair_sending' => ! empty( $post['fair_sending'] ),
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

	/**
	 * "Send now": the product's waiting rows become due and one sender run is scheduled, as on a
	 * restock (SPEC F4, F5). Nothing happens for a product that is not in stock.
	 */
	public static function send_now(): void {
		$product_id = self::checked_product( self::SEND_ACTION );
		$args       = array( 'perfbis_result' => 'soldout' );
		if ( Products::can_send( wc_get_product( $product_id ) ) ) {
			$count = FairShare::make_due( $product_id );
			if ( $count > 0 ) {
				StockWatcher::schedule_send();
			}
			$args = array(
				'perfbis_result' => 'sent',
				'perfbis_count'  => $count,
				'perfbis_left'   => Signups::waiting_count( $product_id ),
			);
		}
		self::back( $args );
	}

	/**
	 * "Remove all waiting": delete every row of the product, whatever its state, and log the count.
	 */
	public static function remove(): void {
		$product_id = self::checked_product( self::DROP_ACTION );
		$count      = Signups::delete_for_product( $product_id );
		if ( $count > 0 ) {
			Log::add( 'removed', $product_id, $count );
		}
		self::back(
			array(
				'perfbis_result' => 'removed',
				'perfbis_count'  => $count,
			)
		);
	}

	/**
	 * Check the capability (403) and the product's nonce (403), then return the posted product ID.
	 *
	 * @param string $action Action name; the nonce is the action and the product ID.
	 */
	private static function checked_product( string $action ): int {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'performant-back-in-stock' ), '', array( 'response' => 403 ) );
		}
		// The nonce names the product, so it is read first and checked just below.
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		check_admin_referer( $action . '_' . $product_id );
		return $product_id;
	}

	/**
	 * Redirect back to the screen with a result code.
	 *
	 * @param array<string, int|string> $args Query arguments.
	 */
	private static function back( array $args ): void {
		// The owner stays in the view they were in (F13). Nonce checked in checked_product().
		$view = isset( $_POST['perfbis_view'] ) ? sanitize_key( wp_unslash( $_POST['perfbis_view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( in_array( $view, Products::views(), true ) && 'all' !== $view ) {
			$args['perfbis_view'] = $view;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}
}
