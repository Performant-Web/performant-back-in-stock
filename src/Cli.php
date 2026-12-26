<?php
/**
 * Cli: `wp performant-bis status`, the screen's state as plain fields for support and scripts (SPEC F8).
 * Prints the same numbers and header as Status, and never an address.
 *
 * @package Performant\BackInStock
 */

namespace Performant\BackInStock;

/**
 * The WP-CLI command. Its rows are built here so tests can check them without WP-CLI loaded.
 */
final class Cli {

	const COMMAND = 'performant-bis';

	/**
	 * Register the command when WP-CLI is running; nothing else loads under a web request.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( self::COMMAND, self::class );
		}
	}

	/**
	 * `wp performant-bis status [--format=table|json|csv|yaml]`.
	 *
	 * @param array<int, string>    $args       Unused.
	 * @param array<string, string> $assoc_args Options; `format` is the output format.
	 */
	public function status( array $args = array(), array $assoc_args = array() ): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			\WP_CLI::error( 'WooCommerce is not active.' );
		}
		$counts = Status::counts();
		$header = Status::header( $counts );
		$format = (string) ( $assoc_args['format'] ?? 'table' );

		\WP_CLI\Utils\format_items( $format, self::rows( $counts, $header ), array( 'field', 'value' ) );

		$message  = $header['title'] . ( '' === $header['cause'] ? '' : ': ' . $header['cause'] );
		$severity = self::severity( $header['level'] );
		if ( 'error' === $severity ) {
			\WP_CLI::error( $message ); // Exits with 1 after the rows are printed.
		}
		if ( 'warning' === $severity ) {
			\WP_CLI::warning( $message );
		}
	}

	/**
	 * One row per field, in the order the command prints them. Values are strings for every output format.
	 *
	 * @param array<string, int>   $counts From Status::counts().
	 * @param array<string, mixed> $header From Status::header(): level, title and cause are used.
	 * @return array<int, array{field: string, value: string}>
	 */
	public static function rows( array $counts, array $header ): array {
		$state = (array) get_option( 'perfbis_state', array() );
		$last  = (int) ( $state['last_run'] ?? 0 );

		$fields = array(
			'sending'     => Settings::sending_on() ? 'on' : 'off',
			'waiting'     => (string) $counts['waiting'],
			'due'         => (string) $counts['due'],
			'sending_now' => (string) $counts['sending'],
			'sent_30d'    => (string) $counts['sent_30d'],
			'failed_30d'  => (string) $counts['failed_30d'],
			'last_run'    => $last > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $last ) : 'never',
			'status'      => $header['level'],
			'cause'       => $header['cause'],
		);

		$rows = array();
		foreach ( $fields as $field => $value ) {
			$rows[] = array(
				'field' => $field,
				'value' => $value,
			);
		}
		return $rows;
	}

	/**
	 * How the command ends for a header level: an error exits 1, a warning prints and exits 0.
	 *
	 * @param string $level The header level: green, grey, amber or red.
	 */
	public static function severity( string $level ): string {
		if ( 'red' === $level ) {
			return 'error';
		}
		if ( 'amber' === $level ) {
			return 'warning';
		}
		return 'success';
	}
}
