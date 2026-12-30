<?php
/**
 * The forms under a grouped product's table: one for each sold-out child (SPEC F10, §9).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock\Form;

use Performant\BackInStock\Settings;
use WC_Product;

/**
 * Builds the markup only; Renderer decides when to print it and prints the CSS.
 * No query of ours: WooCommerce already loaded the children for its own grouped table.
 */
final class Grouped {

	const DEFAULT_LIMIT = 10;

	/**
	 * The most forms printed on one page: the filtered value, or 10 when it is not a positive whole number.
	 */
	public static function limit(): int {
		$value = apply_filters( 'perfbis_group_form_limit', self::DEFAULT_LIMIT );
		return is_numeric( $value ) && (int) $value > 0 ? (int) $value : self::DEFAULT_LIMIT;
	}

	/**
	 * The children that may be offered, in the group's order, up to the limit.
	 *
	 * @param WC_Product $group Grouped product.
	 * @return WC_Product[]
	 */
	public static function children( WC_Product $group ): array {
		$limit = self::limit();
		$found = array();
		foreach ( $group->get_children() as $child_id ) {
			$child = Guard::offerable( (int) $child_id );
			if ( null !== $child ) {
				$found[] = $child;
			}
			if ( count( $found ) >= $limit ) {
				break;
			}
		}
		return $found;
	}

	/**
	 * The forms and the result message in one wrapper, or '' when there is nothing to show.
	 *
	 * @param WC_Product $group   Grouped product.
	 * @param string     $message Result message, or ''.
	 */
	public static function html( WC_Product $group, string $message ): string {
		$children = self::children( $group );
		if ( ! $children && '' === $message ) {
			return '';
		}
		$out = '<div id="perfbis-form" class="perfbis-grouped">';
		if ( '' !== $message ) {
			$out .= '<p class="perfbis-message" role="status">' . esc_html( $message ) . '</p>';
		}
		foreach ( $children as $child ) {
			$out .= self::form( $child, $group->get_id() );
		}
		return $out . '</div>';
	}

	/**
	 * One child's form. Field ids carry the child's ID so each label points at its own field.
	 *
	 * @param WC_Product $child    Sold-out child.
	 * @param int        $group_id Group ID, only to choose the page the shopper returns to.
	 */
	private static function form( WC_Product $child, int $group_id ): string {
		$id = $child->get_id();
		ob_start();
		?>
		<form class="perfbis-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<fieldset>
				<legend><?php echo esc_html( $child->get_name() ); ?></legend>
				<?php echo Renderer::arrival( $child ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( Handler::ACTION ); ?>">
				<input type="hidden" name="perfbis_product" value="<?php echo esc_attr( (string) $id ); ?>">
				<input type="hidden" name="perfbis_sig" value="<?php echo esc_attr( Guard::signature( $id ) ); ?>">
				<input type="hidden" name="perfbis_group" value="<?php echo esc_attr( (string) $group_id ); ?>">
				<div class="perfbis-hp" aria-hidden="true">
					<label for="perfbis-field-<?php echo esc_attr( (string) $id ); ?>"><?php esc_html_e( 'Leave this field empty', 'performant-back-in-stock' ); ?></label>
					<input type="text" id="perfbis-field-<?php echo esc_attr( (string) $id ); ?>" name="<?php echo esc_attr( Guard::FIELD ); ?>" value="" tabindex="-1" autocomplete="off">
				</div>
				<label for="perfbis-email-<?php echo esc_attr( (string) $id ); ?>"><?php esc_html_e( 'Email address', 'performant-back-in-stock' ); ?></label>
				<input type="email" id="perfbis-email-<?php echo esc_attr( (string) $id ); ?>" name="perfbis_email" value="<?php echo esc_attr( Renderer::prefill() ); ?>" required autocomplete="email">
				<p class="perfbis-consent"><?php echo esc_html( Settings::consent_line() ); ?></p>
				<button type="submit" class="button"><?php echo esc_html( Settings::button_label() ); ?></button>
			</fieldset>
		</form>
		<?php
		return (string) ob_get_clean();
	}
}
