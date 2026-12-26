<?php
/**
 * Copy diagnostics (SPEC F8, CORE C8): text to paste into a support request. No address.
 *
 * @package Performant\BackInStock
 *
 * @var array<string, int> $counts The counts, from Status::counts().
 */

defined( 'ABSPATH' ) || exit;
?>
<?php
// Built only when asked for: it reads Action Scheduler and the plugin list, which the screen's query budget (SPEC §10) leaves out.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only flag.
$perfbis_open = isset( $_GET['perfbis_diagnostics'] );
?>
<details class="perfbis-diagnostics" <?php echo $perfbis_open ? 'open' : ''; ?>>
	<summary><?php esc_html_e( 'Copy diagnostics', 'performant-back-in-stock' ); ?></summary>
	<?php if ( $perfbis_open ) : ?>
		<p>
			<label for="perfbis-diagnostics"><?php esc_html_e( 'Select all and copy this text into your support request. It holds no email addresses.', 'performant-back-in-stock' ); ?></label>
		</p>
		<textarea id="perfbis-diagnostics" class="large-text code" rows="16" readonly><?php echo esc_textarea( \Performant\BackInStock\Status::diagnostics( $counts ) ); ?></textarea>
	<?php else : ?>
		<p><a href="<?php echo esc_url( add_query_arg( 'perfbis_diagnostics', '1', admin_url( 'admin.php?page=perfbis' ) ) ); ?>"><?php esc_html_e( 'Show the diagnostics text', 'performant-back-in-stock' ); ?></a></p>
	<?php endif; ?>
</details>
