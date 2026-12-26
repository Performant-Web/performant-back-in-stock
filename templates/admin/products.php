<?php
/**
 * The waiting-products table and the last results (SPEC F6). Counts and products only, never an address.
 *
 * @package Performant\BackInStock
 *
 * @var array{missing: bool, total: int, pages: int, page: int, view: string, counts: array<string, int>|null, filtered: bool, rows: array<int, array<string, mixed>>} $products The table's page.
 * @var array<int, array<string, mixed>>                                                                   $results  The newest log entries.
 */

use Performant\BackInStock\Admin\Screen;

defined( 'ABSPATH' ) || exit;

$perfbis_view_labels = array(
	'all'     => __( 'All', 'performant-back-in-stock' ),
	'soldout' => __( 'Sold out', 'performant-back-in-stock' ),
	'instock' => __( 'In stock, rows waiting', 'performant-back-in-stock' ),
	'short'   => __( 'In stock, fewer units than rows', 'performant-back-in-stock' ),
);
$perfbis_view_url    = static function ( string $view ): string {
	$url = admin_url( 'admin.php?page=' . Screen::SLUG );
	return 'all' === $view ? $url : add_query_arg( 'perfbis_view', $view, $url );
};
$perfbis_events      = array(
	'sent'     => __( 'sent', 'performant-back-in-stock' ),
	'failed'   => __( 'failed', 'performant-back-in-stock' ),
	'expired'  => __( 'expired', 'performant-back-in-stock' ),
	'returned' => __( 'returned', 'performant-back-in-stock' ),
	'removed'  => __( 'removed', 'performant-back-in-stock' ),
);
?>
<h2><?php esc_html_e( 'Products people are waiting for', 'performant-back-in-stock' ); ?></h2>
<div data-perfbis-products>
<?php if ( $products['missing'] ) : ?>
	<div class="notice notice-error inline"><p><?php esc_html_e( 'The requests table is missing. Deactivate and activate the plugin to create it.', 'performant-back-in-stock' ); ?></p></div>
<?php else : ?>
	<?php if ( $products['filtered'] && is_array( $products['counts'] ) ) : ?>
		<ul class="subsubsub">
		<?php foreach ( $perfbis_view_labels as $perfbis_name => $perfbis_label ) : ?>
			<?php $perfbis_current = $perfbis_name === $products['view']; ?>
			<li><a href="<?php echo esc_url( $perfbis_view_url( $perfbis_name ) ); ?>"<?php echo $perfbis_current ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $perfbis_label ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( (int) $products['counts'][ $perfbis_name ] ) ); ?>)</span></a><?php echo 'short' === $perfbis_name ? '' : ' |'; ?></li>
		<?php endforeach; ?>
		</ul>
		<br class="clear">
	<?php else : ?>
		<div class="notice notice-warning inline"><p><?php esc_html_e( 'The filter is not available.', 'performant-back-in-stock' ); ?></p></div>
	<?php endif; ?>
<?php endif; ?>
<?php if ( $products['missing'] ) : ?>
<?php elseif ( ! $products['rows'] ) : ?>
	<?php if ( 'all' === $products['view'] ) : ?>
		<p><?php esc_html_e( 'No one is waiting for a product.', 'performant-back-in-stock' ); ?></p>
	<?php else : ?>
		<p><?php esc_html_e( 'No products in this view.', 'performant-back-in-stock' ); ?></p>
	<?php endif; ?>
<?php else : ?>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Product', 'performant-back-in-stock' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Variation', 'performant-back-in-stock' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Waiting', 'performant-back-in-stock' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Oldest request', 'performant-back-in-stock' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Stock status', 'performant-back-in-stock' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Actions', 'performant-back-in-stock' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $products['rows'] as $perfbis_row ) : ?>
			<?php $perfbis_id = (int) $perfbis_row['product_id']; ?>
			<tr data-perfbis-product="<?php echo esc_attr( (string) $perfbis_id ); ?>">
				<td>
					<?php if ( '' !== $perfbis_row['edit_url'] ) : ?>
						<a href="<?php echo esc_url( $perfbis_row['edit_url'] ); ?>"><?php echo esc_html( $perfbis_row['name'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $perfbis_row['name'] ); ?>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( '' !== $perfbis_row['variation'] ? $perfbis_row['variation'] : '—' ); ?></td>
				<td><?php echo esc_html( number_format_i18n( (int) $perfbis_row['waiting'] ) ); ?></td>
				<td><?php echo esc_html( $perfbis_row['oldest'] ); ?></td>
				<td><?php echo esc_html( '' !== $perfbis_row['stock'] ? $perfbis_row['stock'] : '—' ); ?></td>
				<td>
					<?php if ( $perfbis_row['exists'] ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
							<input type="hidden" name="action" value="<?php echo esc_attr( Screen::SEND_ACTION ); ?>">
							<input type="hidden" name="product_id" value="<?php echo esc_attr( (string) $perfbis_id ); ?>">
							<input type="hidden" name="perfbis_view" value="<?php echo esc_attr( $products['view'] ); ?>">
							<?php wp_nonce_field( Screen::SEND_ACTION . '_' . $perfbis_id, '_wpnonce', true ); ?>
							<?php if ( $perfbis_row['can_send'] ) : ?>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Send now', 'performant-back-in-stock' ); ?></button>
							<?php else : ?>
								<button type="submit" class="button" disabled><?php esc_html_e( 'Sold out', 'performant-back-in-stock' ); ?></button>
							<?php endif; ?>
						</form>
					<?php endif; ?>
					<?php
					/* translators: %d: how many waiting requests will be removed. */
					$perfbis_ask = sprintf( _n( 'Remove %d waiting request for this product? They won\'t be told.', 'Remove all %d waiting requests for this product? They won\'t be told.', (int) $perfbis_row['waiting'], 'performant-back-in-stock' ), (int) $perfbis_row['waiting'] );
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<input type="hidden" name="action" value="<?php echo esc_attr( Screen::DROP_ACTION ); ?>">
						<input type="hidden" name="product_id" value="<?php echo esc_attr( (string) $perfbis_id ); ?>">
						<input type="hidden" name="perfbis_view" value="<?php echo esc_attr( $products['view'] ); ?>">
						<?php wp_nonce_field( Screen::DROP_ACTION . '_' . $perfbis_id, '_wpnonce', true ); ?>
						<button type="submit" class="button button-link-delete" onclick="return confirm( <?php echo esc_attr( (string) wp_json_encode( $perfbis_ask ) ); ?> );"><?php esc_html_e( 'Remove all waiting', 'performant-back-in-stock' ); ?></button>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $products['pages'] > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					/* translators: %s: number of products. */
					echo esc_html( sprintf( _n( '%s product', '%s products', $products['total'], 'performant-back-in-stock' ), number_format_i18n( $products['total'] ) ) );
					?>
				</span>
				<span class="pagination-links">
					<?php
					echo wp_kses_post(
						(string) paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%', $perfbis_view_url( $products['view'] ) ),
								'format'  => '',
								'current' => $products['page'],
								'total'   => $products['pages'],
							)
						)
					);
					?>
				</span>
			</div>
		</div>
	<?php endif; ?>
<?php endif; ?>
</div>

<h2><?php esc_html_e( 'Last results', 'performant-back-in-stock' ); ?></h2>
<div data-perfbis-results>
<?php if ( ! $results ) : ?>
	<p><?php esc_html_e( 'Nothing has been sent yet.', 'performant-back-in-stock' ); ?></p>
<?php else : ?>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Time', 'performant-back-in-stock' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Product', 'performant-back-in-stock' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Result', 'performant-back-in-stock' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Count', 'performant-back-in-stock' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $results as $perfbis_entry ) : ?>
			<?php
			$perfbis_pid   = (int) ( $perfbis_entry['product_id'] ?? 0 );
			$perfbis_event = (string) ( $perfbis_entry['event'] ?? '' );
			if ( 0 === $perfbis_pid ) {
				$perfbis_name = '—';
			} elseif ( 'trash' !== get_post_status( $perfbis_pid ) && get_post_status( $perfbis_pid ) ) {
				$perfbis_name = get_the_title( $perfbis_pid );
			} else {
				/* translators: %d: product ID. */
				$perfbis_name = sprintf( __( 'Deleted product #%d', 'performant-back-in-stock' ), $perfbis_pid );
			}
			?>
			<tr>
				<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $perfbis_entry['time'] ?? 0 ) ) ); ?></td>
				<td><?php echo esc_html( $perfbis_name ); ?></td>
				<td>
					<?php echo esc_html( $perfbis_events[ $perfbis_event ] ?? $perfbis_event ); ?>
					<?php if ( 'failed' === $perfbis_event && '' !== (string) ( $perfbis_entry['reason'] ?? '' ) ) : ?>
						<br><span class="description"><?php echo esc_html( \Performant\BackInStock\Jobs\Log::scrub( (string) $perfbis_entry['reason'] ) ); ?></span>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( number_format_i18n( (int) ( $perfbis_entry['count'] ?? 0 ) ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
</div>
