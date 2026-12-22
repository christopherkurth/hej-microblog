<?php
/**
 * Symbols of optional plugins for PHPStan only. Never loaded: the plugin
 * detects them at runtime and works without them. Only what it calls.
 *
 * SEOPress needs no stub: the plugin only reads its constant
 * SEOPRESS_VERSION, its options and its hooks.
 *
 * @package hej-microblog
 */

// phpcs:disable

namespace Activitypub {
	/**
	 * Maximum number of media attachments of a federated post.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	function get_max_attachments( $post_id ) {}
}

namespace happyhappy\ImageSocialiser\Generation {
	class Post_Types {
		public static function is_supported( string $post_type ): bool {}
	}
}

namespace happyhappy\ImageSocialiser\Seo {
	class Seo_Handler {
		/**
		 * @return object|null Active SEO adapter (with get_id()).
		 */
		public static function get_active_adapter() {}
	}
}
