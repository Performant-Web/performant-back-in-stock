<?php
/**
 * The part of WP-CLI that src/Cli.php uses, for PHPStan only. WP-CLI runs the command; it is not a dependency.
 *
 * @package Performant\BackInStock
 */

// phpcs:disable

namespace {
	class WP_CLI {
		/** @param string|object $callable */
		public static function add_command( string $name, $callable ): void {}

		/** @param string|\WP_Error $message */
		public static function error( $message ): void {}

		public static function warning( string $message ): void {}
	}
}

namespace WP_CLI\Utils {
	/**
	 * @param array<int, array<string, string>> $items
	 * @param array<int, string>                $fields
	 */
	function format_items( string $format, array $items, array $fields ): void {}
}
