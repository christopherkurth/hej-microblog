<?php
/**
 * Block templates for block themes (single and archive of micro posts).
 *
 * Registered with register_block_template() only if the active theme is a
 * block theme. Core resolves /<slug>/ and /<slug>/<format>/ as post type
 * archive (is_post_type_archive comes before is_tax in the template
 * loader), so archive-hejmicroblog also serves the format archives. A theme
 * template of the same slug (file or Site Editor) wins.
 *
 * Content: templates/<slug>.html, core blocks plus the blocks of this
 * plugin, theme presets only, microformats2 (h-feed, h-entry, e-content).
 * The single template has the comments (core blocks, replies as h-cite
 * p-comment) and, if ActivityPub federates micro posts, the Fediverse
 * reactions above them (exactly once: the copy ActivityPub adds through
 * block hooks is removed from this template). The archive shows no comments.
 *
 * @package hej-microblog
 * @since   0.4.0
 * @since   0.6.0 Comments and Fediverse reactions in the single template.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Templates;

use HejChris\HejMicroblog\Assets;
use HejChris\HejMicroblog\Fediverse\ActivityPub;
use HejChris\HejMicroblog\PostType;
use WP_Block_Template;
use WP_Block_Type_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Block template registration.
 *
 * @since 0.4.0
 */
final class BlockTemplates {

	/**
	 * Namespace of the template names.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string PREFIX = 'hej-microblog//';

	/**
	 * Block of the Fediverse reactions (ActivityPub plugin).
	 *
	 * @since 0.6.0
	 * @var string
	 */
	public const string REACTIONS_BLOCK = 'activitypub/reactions';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_templates' ), 20 );
		add_filter( 'hooked_block_types', array( self::class, 'filter_hooked_blocks' ), 10, 4 );
	}

	/**
	 * Keeps the reactions block of ActivityPub out of the block hooks of our single template.
	 *
	 * ActivityPub hooks activitypub/reactions after core/post-content in
	 * every template (block.json blockHooks). Our single template places it
	 * itself through {{reactions}} (once, above the comments, only if
	 * micro posts are federated), so the hooked copy is removed there.
	 * Templates of themes and other templates stay unchanged.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $hooked_block_types Block types hooked at this position.
	 * @param mixed $relative_position  Position (before, after, first_child, last_child).
	 * @param mixed $anchor_block_type  Anchor block type.
	 * @param mixed $context            Template, template part, post or pattern.
	 * @return mixed
	 */
	public static function filter_hooked_blocks( $hooked_block_types, $relative_position = '', $anchor_block_type = '', $context = null ) {
		unset( $relative_position, $anchor_block_type );

		if ( ! is_array( $hooked_block_types ) || ! self::is_own_single( $context ) ) {
			return $hooked_block_types;
		}

		return array_values( array_diff( $hooked_block_types, array( self::REACTIONS_BLOCK ) ) );
	}

	/**
	 * Whether a block hooks context is the single template of this plugin.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $context Context of the block hooks.
	 * @return bool
	 */
	private static function is_own_single( $context ): bool {
		return $context instanceof WP_Block_Template
			&& 'single-' . PostType::NAME === $context->slug
			&& 'plugin' === $context->source
			&& ( ! isset( $context->plugin ) || rtrim( self::PREFIX, '/' ) === $context->plugin );
	}

	/**
	 * Registers the templates (block themes only).
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function register_templates(): void {
		if ( ! function_exists( 'register_block_template' ) || ! wp_is_block_theme() ) {
			return;
		}

		foreach ( self::templates() as $slug => $args ) {
			$content = self::content( $slug );

			if ( '' === $content ) {
				continue;
			}

			register_block_template( self::PREFIX . $slug, $args + array( 'content' => $content ) );
		}
	}

	/**
	 * Returns slug, title and description of the templates.
	 *
	 * @since 0.4.0
	 * @since 0.6.0 The description of the single template mentions the comments.
	 *
	 * @return array<string, array{title: string, description: string}>
	 */
	public static function templates(): array {
		return array(
			'single-' . PostType::NAME  => array(
				'title'       => __( 'Single micro post', 'hej-microblog' ),
				'description' => __( 'Displays a single micro post with its format, date, location and comments.', 'hej-microblog' ),
			),
			'archive-' . PostType::NAME => array(
				'title'       => __( 'Micro post archive', 'hej-microblog' ),
				'description' => __( 'Displays the microblog and the archives of its post formats.', 'hej-microblog' ),
			),
		);
	}

	/**
	 * Returns the block of the Fediverse reactions, if the ActivityPub plugin registered it.
	 *
	 * Only if ActivityPub federates micro posts; otherwise the placeholder
	 * is replaced with nothing.
	 *
	 * @since 0.6.0
	 *
	 * @return string Block markup, '' without the block.
	 */
	private static function reactions_block(): string {
		/**
		 * Filters whether the single template shows the Fediverse reactions
		 * (block activitypub/reactions) above the comments.
		 *
		 * @since 0.6.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool $show Default true, if the block is registered and ActivityPub federates micro posts.
		 */
		$show = ActivityPub::supports_micro()
			&& WP_Block_Type_Registry::get_instance()->is_registered( self::REACTIONS_BLOCK )
			&& apply_filters( 'hejmicroblog_template_reactions', true );

		return $show ? "\n\t\t<!-- wp:" . self::REACTIONS_BLOCK . " /-->\n" : '';
	}

	/**
	 * Returns the block markup of a template.
	 *
	 * @since 0.4.0
	 * @since 0.6.0 Replaces {{reactions}}.
	 *
	 * @param string $slug Template slug.
	 * @return string '' if the file is missing.
	 */
	private static function content( string $slug ): string {
		$path = Assets::path( 'templates/' . $slug . '.html' );

		if ( ! is_readable( $path ) ) {
			return '';
		}

		$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of the plugin.

		if ( ! is_string( $content ) ) {
			return '';
		}

		return strtr(
			$content,
			array(
				'{{no_results}}' => esc_html__( 'No micro posts found.', 'hej-microblog' ),
				'{{reactions}}'  => self::reactions_block(),
			)
		);
	}
}
