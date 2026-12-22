<?php
/**
 * Bricks symbols for PHPStan only. Never loaded: Bricks is a theme the
 * plugin integrates with, not a dependency. Only what the plugin calls.
 *
 * @package hej-microblog
 */

// phpcs:disable

namespace Bricks {
	class Query {
		/**
		 * @param string $element_id Element ID.
		 * @param string $query_id   Query ID.
		 */
		public static function is_looping( $element_id = '', $query_id = '' ): bool {}

		/**
		 * @param object|string $query Query, default the current one.
		 * @return string|false Element ID.
		 */
		public static function get_query_element_id( $query = '' ) {}

		/**
		 * @param string $query_id Query ID.
		 * @return string|false Object type (post, term, user …).
		 */
		public static function get_loop_object_type( $query_id = '' ) {}

		/**
		 * @param string $query_id Query ID.
		 * @return mixed
		 */
		public static function get_loop_object( $query_id = '' ) {}
	}

	class Helpers {
		public static function is_bricks_preview(): bool {}
	}

	class Templates {
		/**
		 * @param int $post_id Template ID.
		 * @return string
		 */
		public static function get_template_type( $post_id = 0 ) {}
	}

	class Database {
		/**
		 * @var array<string, mixed>
		 */
		public static $page_data = array();
	}
}

namespace {
	function bricks_is_builder_main(): bool {}
}
