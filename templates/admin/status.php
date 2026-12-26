<?php
/**
 * The status header (SPEC F6): one inline notice, never an admin-wide one.
 *
 * @package Performant\BackInStock
 *
 * @var array{level: string, title: string, cause: string, fix: string, links: array<int, array{url: string, label: string}>} $status The header.
 */

defined( 'ABSPATH' ) || exit;

$perfbis_classes = array(
	'red'   => 'notice-error',
	'amber' => 'notice-warning',
	'grey'  => 'notice-info',
	'green' => 'notice-success',
);
?>
<div data-perfbis-status data-perfbis-level="<?php echo esc_attr( $status['level'] ); ?>" class="notice <?php echo esc_attr( $perfbis_classes[ $status['level'] ] ?? 'notice-info' ); ?> inline">
	<p><strong><?php echo esc_html( $status['title'] ); ?></strong></p>
	<?php if ( '' !== $status['cause'] ) : ?>
		<p data-perfbis-cause><?php echo esc_html( $status['cause'] ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $status['fix'] ) : ?>
		<p><?php echo esc_html( $status['fix'] ); ?></p>
	<?php endif; ?>
	<?php if ( $status['links'] ) : ?>
		<p>
			<?php foreach ( $status['links'] as $perfbis_link ) : ?>
				<a href="<?php echo esc_url( $perfbis_link['url'] ); ?>"><?php echo esc_html( $perfbis_link['label'] ); ?></a>
			<?php endforeach; ?>
		</p>
	<?php endif; ?>
</div>
