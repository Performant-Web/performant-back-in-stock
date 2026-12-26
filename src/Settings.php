<?php
/**
 * Our settings and the sending switch (SPEC §9 Data, F1, F9).
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock;

use WP_Error;

/**
 * Reads, validates and saves the sending switch, the consent line, the button label and Keep data,
 * and counts versions of the consent line. The screen checks the capability before calling save().
 */
final class Settings {

	const OPTION          = 'perfbis_settings';
	const KEEP_OPTION     = 'perfbis_keep_data';
	const HISTORY_OPTION  = 'perfbis_consent_history';
	const MAX_CONSENT     = 200;
	const MAX_LABEL       = 40;
	const HISTORY_ENTRIES = 10;

	/**
	 * Default settings (SPEC F1). Sending stays off on a first install.
	 *
	 * @return array{sending: bool, fair_sending: bool, consent_line: string, button_label: string, consent_version: int}
	 */
	public static function defaults(): array {
		return array(
			'sending'         => false,
			'fair_sending'    => false,
			'consent_line'    => __( 'Use my email once, to tell me when this is back in stock. It is deleted after that.', 'performant-back-in-stock' ),
			'button_label'    => __( 'Notify me', 'performant-back-in-stock' ),
			'consent_version' => 1,
		);
	}

	/**
	 * Stored values over the defaults. A missing or broken option reads as the defaults.
	 * The option is autoloaded, so this costs no query.
	 *
	 * @return array{sending: bool, fair_sending: bool, consent_line: string, button_label: string, consent_version: int}
	 */
	public static function get(): array {
		$defaults = self::defaults();
		$stored   = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}
		$settings = array_merge( $defaults, array_intersect_key( $stored, $defaults ) );

		$settings['sending']         = (bool) $settings['sending'];
		$settings['fair_sending']    = (bool) $settings['fair_sending'];
		$settings['consent_line']    = is_string( $settings['consent_line'] ) && '' !== $settings['consent_line'] ? $settings['consent_line'] : $defaults['consent_line'];
		$settings['button_label']    = is_string( $settings['button_label'] ) && '' !== $settings['button_label'] ? $settings['button_label'] : $defaults['button_label'];
		$settings['consent_version'] = max( 1, (int) $settings['consent_version'] );
		return $settings;
	}

	/**
	 * Whether sending is switched on.
	 */
	public static function sending_on(): bool {
		return self::get()['sending'];
	}

	/**
	 * Whether fair sending is on: a return makes due only as many rows as units in stock (SPEC F12).
	 */
	public static function fair_sending(): bool {
		return self::get()['fair_sending'];
	}

	/**
	 * The consent line shown on the form.
	 */
	public static function consent_line(): string {
		return self::get()['consent_line'];
	}

	/**
	 * The form's button label.
	 */
	public static function button_label(): string {
		return self::get()['button_label'];
	}

	/**
	 * The version of the current consent line.
	 */
	public static function consent_version(): int {
		return self::get()['consent_version'];
	}

	/**
	 * Whether the owner chose to keep data on uninstall.
	 */
	public static function keep_data(): bool {
		return '1' === (string) get_option( self::KEEP_OPTION, '0' );
	}

	/**
	 * The consent line of a version: the current one, one from the history, or '' when no longer kept.
	 *
	 * @param int $version Consent version.
	 */
	public static function consent_line_for( int $version ): string {
		$current = self::get();
		if ( $version === $current['consent_version'] ) {
			return $current['consent_line'];
		}
		foreach ( self::history() as $entry ) {
			if ( (int) $entry['version'] === $version ) {
				return (string) $entry['line'];
			}
		}
		return '';
	}

	/**
	 * Validate and save. Keys left out of $input stay as they are. Nothing is saved on an error.
	 *
	 * @param array<string, mixed> $input Keys: sending, fair_sending, consent_line, button_label, keep_data.
	 * @return true|WP_Error
	 */
	public static function save( array $input ) {
		$current  = self::get();
		$settings = $current;

		$line = self::text( $input, 'consent_line', $current['consent_line'], self::defaults()['consent_line'] );
		if ( mb_strlen( $line ) > self::MAX_CONSENT ) {
			return new WP_Error( 'perfbis_too_long', __( 'The consent line can be 200 characters at most.', 'performant-back-in-stock' ) );
		}
		$label = self::text( $input, 'button_label', $current['button_label'], self::defaults()['button_label'] );
		if ( mb_strlen( $label ) > self::MAX_LABEL ) {
			return new WP_Error( 'perfbis_too_long', __( 'The button label can be 40 characters at most.', 'performant-back-in-stock' ) );
		}

		$settings['consent_line'] = $line;
		// The default is stored as '' so it is translated on read; only a label the owner typed is kept as typed.
		$settings['button_label'] = self::defaults()['button_label'] === $label ? '' : $label;
		if ( array_key_exists( 'sending', $input ) ) {
			$settings['sending'] = (bool) $input['sending'];
		}
		if ( array_key_exists( 'fair_sending', $input ) ) {
			$settings['fair_sending'] = (bool) $input['fair_sending'];
		}
		if ( $line !== $current['consent_line'] ) {
			self::remember( $current );
			$settings['consent_version'] = $current['consent_version'] + 1;
		}

		update_option( self::OPTION, $settings, true );
		if ( array_key_exists( 'keep_data', $input ) ) {
			update_option( self::KEEP_OPTION, $input['keep_data'] ? '1' : '0', false );
		}
		return true;
	}

	/**
	 * A sanitised text from the input; the default when it is empty after sanitising.
	 *
	 * @param array<string, mixed> $input    Save input.
	 * @param string               $key      Key in the input.
	 * @param string               $current  Value when the key is absent.
	 * @param string               $fallback Value when the text is empty.
	 */
	private static function text( array $input, string $key, string $current, string $fallback ): string {
		if ( ! array_key_exists( $key, $input ) ) {
			return $current;
		}
		$text = sanitize_text_field( is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '' );
		return '' === $text ? $fallback : $text;
	}

	/**
	 * The consent line history, newest version first.
	 *
	 * @return array<int, array{version: int, line: string, until: string}>
	 */
	private static function history(): array {
		$history = get_option( self::HISTORY_OPTION, array() );
		return is_array( $history ) ? $history : array();
	}

	/**
	 * Add the line being replaced to the history, keeping the newest entries by version.
	 *
	 * @param array{sending: bool, fair_sending: bool, consent_line: string, button_label: string, consent_version: int} $replaced The settings before this save.
	 */
	private static function remember( array $replaced ): void {
		$history   = self::history();
		$history[] = array(
			'version' => $replaced['consent_version'],
			'line'    => $replaced['consent_line'],
			'until'   => gmdate( 'Y-m-d H:i:s' ),
		);
		usort(
			$history,
			static function ( $a, $b ) {
				return (int) $b['version'] <=> (int) $a['version'];
			}
		);
		update_option( self::HISTORY_OPTION, array_slice( $history, 0, self::HISTORY_ENTRIES ), false );
	}
}
