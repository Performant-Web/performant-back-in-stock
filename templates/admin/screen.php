<?php
/**
 * The Back in Stock screen (SPEC §9 Admin UI).
 *
 * @package Performant\BackInStock
 *
 * @var array{sending: bool, fair_sending: bool, consent_line: string, button_label: string} $settings Settings to show.
 * @var bool                                                            $keep     Keep data.
 * @var array{type: string, message: string}                            $notice   Notice after a save or an action.
 * @var array<string, mixed>                                            $products The waiting-products table's page.
 * @var array<int, array<string, mixed>>                                $results  The newest log entries.
 * @var array<string, mixed>                                            $status   The status header (Status::header()).
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Back in Stock', 'performant-back-in-stock' ); ?></h1>

	<?php if ( '' !== $notice['type'] ) : ?>
		<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?>"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
	<?php endif; ?>

	<?php require __DIR__ . '/status.php'; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( \Performant\BackInStock\Admin\Screen::ACTION ); ?>">
		<?php wp_nonce_field( \Performant\BackInStock\Admin\Screen::ACTION ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Send messages', 'performant-back-in-stock' ); ?></th>
				<td>
					<label for="perfbis-sending">
						<input type="checkbox" id="perfbis-sending" name="sending" value="1" <?php checked( $settings['sending'] ); ?>>
						<?php esc_html_e( 'Send back-in-stock messages', 'performant-back-in-stock' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Off on a new install. While off, no form is shown and nothing is sent; people already waiting keep waiting.', 'performant-back-in-stock' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Fair sending', 'performant-back-in-stock' ); ?></th>
				<td>
					<label for="perfbis-fair-sending">
						<input type="checkbox" id="perfbis-fair-sending" name="fair_sending" value="1" <?php checked( $settings['fair_sending'] ); ?>>
						<?php esc_html_e( 'Send only as many as units in stock', 'performant-back-in-stock' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'When a product with managed stock comes back, only as many people as units in stock are emailed, oldest requests first. The others keep waiting for the next return.', 'performant-back-in-stock' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="perfbis-consent-line"><?php esc_html_e( 'Consent line', 'performant-back-in-stock' ); ?></label></th>
				<td>
					<textarea id="perfbis-consent-line" name="consent_line" rows="3" class="large-text" maxlength="200"><?php echo esc_textarea( $settings['consent_line'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Shown under the email field. Leave empty to use the default.', 'performant-back-in-stock' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="perfbis-button-label"><?php esc_html_e( 'Button label', 'performant-back-in-stock' ); ?></label></th>
				<td><input type="text" id="perfbis-button-label" name="button_label" class="regular-text" maxlength="40" value="<?php echo esc_attr( $settings['button_label'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Keep data', 'performant-back-in-stock' ); ?></th>
				<td>
					<label for="perfbis-keep-data">
						<input type="checkbox" id="perfbis-keep-data" name="keep_data" value="1" <?php checked( $keep ); ?>>
						<?php esc_html_e( 'Keep waiting requests, settings and expected-back lines when the plugin is deleted', 'performant-back-in-stock' ); ?>
					</label>
					<?php if ( $keep ) : ?>
						<p class="description"><?php esc_html_e( 'Data is kept when the plugin is deleted.', 'performant-back-in-stock' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Save settings', 'performant-back-in-stock' ) ); ?>
	</form>

	<?php require __DIR__ . '/products.php'; ?>

	<?php require __DIR__ . '/diagnostics.php'; ?>
</div>
