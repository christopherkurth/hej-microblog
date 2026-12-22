<?php
/**
 * PHPStan stubs for the few WP-CLI symbols the plugin uses.
 *
 * Kept local instead of adding php-stubs/wp-cli-stubs as a dependency.
 *
 * @package hej-microblog
 */

// phpcs:disable

namespace {
	class WP_CLI {
		/**
		 * @param string                $name     Command name.
		 * @param callable|class-string $callable Command.
		 * @param array<string, mixed>  $args     Arguments.
		 */
		public static function add_command( string $name, $callable, array $args = array() ): bool {}

		/**
		 * @param string|\WP_Error $message Message.
		 * @param bool|int         $exit    Exit.
		 * @return never
		 */
		public static function error( $message, $exit = true ) {}

		public static function warning( string $message ): void {}

		public static function success( string $message ): void {}

		public static function log( string $message ): void {}
	}
}

namespace WP_CLI\Utils {
	/**
	 * @param string          $format Format.
	 * @param array<mixed>    $items  Items.
	 * @param string[]|string $fields Fields.
	 */
	function format_items( string $format, array $items, $fields ): void {}

	/**
	 * @param array<string, mixed> $assoc_args Named arguments.
	 * @param mixed                $default    Default value.
	 * @return mixed
	 */
	function get_flag_value( array $assoc_args, string $flag, $default = null ) {}
}
