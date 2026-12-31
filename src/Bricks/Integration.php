<?php
/**
 * Bricks integration: loads includes/bricks.php if Bricks is active.
 *
 * All bricks/… hooks are added in includes/bricks.php; the logic lives in
 * Conditions, DynamicTags and FormatAttributes. Bricks is the parent theme and loads after
 * this plugin, so the check runs on after_setup_theme.
 *
 * @package hej-microblog
 * @since   0.4.0
 * @since   0.6.0 The preview correction keeps syndication contexts.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Bricks;

use HejChris\HejMicroblog\Display;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Bricks loader and shared helpers.
 *
 * @since 0.4.0
 */
final class Integration {

	/**
	 * Registers the hooks.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'after_setup_theme', array( self::class, 'load' ), 5 );
	}

	/**
	 * Loads the Bricks hooks if Bricks is active.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function load(): void {
		if ( defined( 'BRICKS_VERSION' ) ) {
			require_once HEJMICROBLOG_DIR . '/includes/bricks.php';
		}
	}

	/**
	 * Returns the post Bricks is rendering: loop object, builder preview, current post.
	 *
	 * @since 0.4.0
	 *
	 * @return WP_Post|null
	 */
	public static function current_post(): ?WP_Post {
		if ( class_exists( '\Bricks\Query' ) && method_exists( '\Bricks\Query', 'is_looping' ) && \Bricks\Query::is_looping() ) {
			$type   = method_exists( '\Bricks\Query', 'get_loop_object_type' ) ? \Bricks\Query::get_loop_object_type() : '';
			$object = method_exists( '\Bricks\Query', 'get_loop_object' ) ? \Bricks\Query::get_loop_object() : null;

			if ( 'post' === $type && $object instanceof WP_Post ) {
				return $object;
			}
		}

		if ( class_exists( '\Bricks\Helpers' ) && method_exists( '\Bricks\Helpers', 'is_bricks_preview' ) && \Bricks\Helpers::is_bricks_preview()
			&& class_exists( '\Bricks\Database' ) && isset( \Bricks\Database::$page_data['preview_or_post_id'] ) ) {
			$preview = get_post( (int) \Bricks\Database::$page_data['preview_or_post_id'] );

			if ( $preview instanceof WP_Post ) {
				return $preview;
			}
		}

		$post = get_post();

		return $post instanceof WP_Post ? $post : null;
	}

	/**
	 * Details context in the Bricks builder and template preview.
	 *
	 * A single template counts as single for its preview post, an archive
	 * (or any other) template as list. A micro post edited with Bricks
	 * itself is single. Outside the preview and in syndication contexts
	 * (feeds) the context stays as it is.
	 *
	 * @since 0.4.0
	 * @since 0.6.0 Keeps syndication contexts.
	 *
	 * @param mixed $context 'single' or 'list'.
	 * @param mixed $post    Post object.
	 * @return mixed
	 */
	public static function details_context( $context, $post ) {
		if ( is_string( $context ) && Display::is_syndication( $context ) ) {
			return $context;
		}

		if ( ! $post instanceof WP_Post
			|| ! class_exists( '\Bricks\Helpers' ) || ! method_exists( '\Bricks\Helpers', 'is_bricks_preview' ) || ! \Bricks\Helpers::is_bricks_preview()
			|| ! class_exists( '\Bricks\Database' ) || ! isset( \Bricks\Database::$page_data['original_post_id'] ) ) {
			return $context;
		}

		$edited = (int) \Bricks\Database::$page_data['original_post_id'];

		if ( $edited <= 0 ) {
			return $context;
		}

		if ( ! defined( 'BRICKS_DB_TEMPLATE_SLUG' ) || get_post_type( $edited ) !== BRICKS_DB_TEMPLATE_SLUG ) {
			return $edited === (int) $post->ID ? Display::CONTEXT_SINGLE : Display::CONTEXT_LIST;
		}

		$type = class_exists( '\Bricks\Templates' ) && method_exists( '\Bricks\Templates', 'get_template_type' )
			? (string) \Bricks\Templates::get_template_type( $edited )
			: '';

		if ( 'single' !== $type ) {
			return Display::CONTEXT_LIST;
		}

		$preview = isset( \Bricks\Database::$page_data['preview_or_post_id'] ) ? (int) \Bricks\Database::$page_data['preview_or_post_id'] : 0;

		return $preview === (int) $post->ID ? Display::CONTEXT_SINGLE : Display::CONTEXT_LIST;
	}
}
