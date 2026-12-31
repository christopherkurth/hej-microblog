<?php
/**
 * Post type hejmicroblog and its post formats.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   0.2.0 Labels "Micro post", menu icon post from @wordpress/icons.
 * @since   1.0.0-beta.2 Own menu icon, drawn after the plugin icon.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the post type hejmicroblog (no title, timestamp permalinks).
 *
 * @since 0.1.0
 */
final class PostType {

	/**
	 * Post type key.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string NAME = 'hejmicroblog';

	/**
	 * Menu icon: the plugin icon (circle and two lines) on a 20 × 20 grid,
	 * part of this plugin (GPL-2.0-or-later). One path with one fill and no
	 * stroke, because the admin menu's svg-painter only replaces fill to
	 * follow the admin color scheme. See assets/icons/NOTICE.md.
	 *
	 * @since 0.2.0
	 * @since 1.0.0-beta.2 Own icon instead of "post" from @wordpress/icons.
	 * @var string
	 */
	private const string MENU_ICON_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M6 2a4 4 0 1 1 0 8 4 4 0 0 1 0-8Zm0 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4ZM2 12h16v2H2v-2Zm0 4h9v2H2v-2Z"/></svg>';

	/**
	 * Whether this plugin added the theme support for post formats.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private static bool $added_format_support = false;

	/**
	 * Registers the hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_post_type' ), 5 );
		add_action( 'after_setup_theme', array( self::class, 'add_format_support' ), 20 );
		add_action( 'init', array( self::class, 'restrict_formats_to_micro' ), 20 );
	}

	/**
	 * Registers the post type and connects the taxonomy post_format.
	 *
	 * @since 0.1.0
	 * @since 0.2.0 Menu icon as SVG data URI.
	 *
	 * @return void
	 */
	public static function register_post_type(): void {
		register_post_type(
			self::NAME,
			array(
				'labels'        => self::labels(),
				'description'   => __( 'Short posts without a title.', 'hej-microblog' ),
				'public'        => true,
				'show_in_rest'  => true,
				'has_archive'   => true,
				'menu_position' => 5,
				'menu_icon'     => self::menu_icon(),
				'rewrite'       => array(
					'slug'       => Options::get_slug(),
					'with_front' => false,
					'feeds'      => true,
					'pages'      => true,
				),
				'supports'      => array(
					'editor',
					'author',
					'excerpt',
					'comments',
					'revisions',
					'custom-fields',
					'post-formats',
				),
			)
		);

		register_taxonomy_for_object_type( 'post_format', self::NAME );
	}

	/**
	 * Returns the allowed post formats (core formats without "standard").
	 *
	 * @since 0.1.0
	 *
	 * @return string[] Format slugs, e.g. "aside", "image".
	 */
	public static function formats(): array {
		$core = array_values( array_diff( array_keys( get_post_format_slugs() ), array( 'standard' ) ) );

		/**
		 * Filters the post formats available for micro posts.
		 *
		 * Only core formats are accepted. Applies to the theme support (if
		 * this plugin adds it) and to the format archives.
		 *
		 * @since 0.1.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param string[] $formats Format slugs without "standard".
		 */
		$formats = apply_filters( 'hejmicroblog_post_formats', $core );

		if ( ! is_array( $formats ) ) {
			return $core;
		}

		return array_values( array_intersect( $core, $formats ) );
	}

	/**
	 * Adds the theme support for post formats if the theme does not declare it.
	 *
	 * The block editor only offers formats with theme support. A theme that
	 * declares the support itself keeps its own list.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function add_format_support(): void {
		if ( current_theme_supports( 'post-formats' ) ) {
			return;
		}

		$formats = self::formats();

		if ( array() === $formats ) {
			return;
		}

		add_theme_support( 'post-formats', $formats );
		self::$added_format_support = true;
	}

	/**
	 * Removes the format selection from regular posts if this plugin added the support.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function restrict_formats_to_micro(): void {
		if ( ! self::$added_format_support ) {
			return;
		}

		/**
		 * Filters whether only micro posts get the post format selection.
		 *
		 * Only applies if the theme does not declare post format support itself.
		 *
		 * @since 0.1.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool $restrict Default true: regular posts get no format selection.
		 */
		if ( apply_filters( 'hejmicroblog_restrict_post_formats_to_micro', true ) ) {
			remove_post_type_support( 'post', 'post-formats' );
		}
	}

	/**
	 * Returns the menu icon as data URI.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	private static function menu_icon(): string {
		// Base64, because the admin menu only paints base64 SVG data URIs.
		return 'data:image/svg+xml;base64,' . base64_encode( self::MENU_ICON_SVG ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Data URI of the menu icon.
	}

	/**
	 * Returns the labels of the post type.
	 *
	 * @since 0.1.0
	 * @since 0.2.0 "Micro post" instead of "Micro".
	 *
	 * @return array<string, string>
	 */
	private static function labels(): array {
		return array(
			'name'                     => _x( 'Micro posts', 'post type general name', 'hej-microblog' ),
			'singular_name'            => _x( 'Micro post', 'post type singular name', 'hej-microblog' ),
			'menu_name'                => _x( 'Microblog', 'admin menu', 'hej-microblog' ),
			'name_admin_bar'           => _x( 'Micro post', 'add new on admin bar', 'hej-microblog' ),
			'add_new'                  => _x( 'Add new micro post', 'post', 'hej-microblog' ),
			'add_new_item'             => __( 'Add new micro post', 'hej-microblog' ),
			'edit_item'                => __( 'Edit micro post', 'hej-microblog' ),
			'new_item'                 => __( 'New micro post', 'hej-microblog' ),
			'view_item'                => __( 'View micro post', 'hej-microblog' ),
			'view_items'               => __( 'View micro posts', 'hej-microblog' ),
			'search_items'             => __( 'Search micro posts', 'hej-microblog' ),
			'not_found'                => __( 'No micro posts found.', 'hej-microblog' ),
			'not_found_in_trash'       => __( 'No micro posts found in Trash.', 'hej-microblog' ),
			'all_items'                => __( 'All micro posts', 'hej-microblog' ),
			'archives'                 => __( 'Micro post archives', 'hej-microblog' ),
			'attributes'               => __( 'Micro post attributes', 'hej-microblog' ),
			'insert_into_item'         => __( 'Insert into micro post', 'hej-microblog' ),
			'uploaded_to_this_item'    => __( 'Uploaded to this micro post', 'hej-microblog' ),
			'filter_items_list'        => __( 'Filter micro posts list', 'hej-microblog' ),
			'items_list_navigation'    => __( 'Micro posts list navigation', 'hej-microblog' ),
			'items_list'               => __( 'Micro posts list', 'hej-microblog' ),
			'item_published'           => __( 'Micro post published.', 'hej-microblog' ),
			'item_published_privately' => __( 'Micro post published privately.', 'hej-microblog' ),
			'item_reverted_to_draft'   => __( 'Micro post reverted to draft.', 'hej-microblog' ),
			'item_scheduled'           => __( 'Micro post scheduled.', 'hej-microblog' ),
			'item_updated'             => __( 'Micro post updated.', 'hej-microblog' ),
			'item_link'                => __( 'Micro post link', 'hej-microblog' ),
			'item_link_description'    => __( 'A link to a micro post.', 'hej-microblog' ),
		);
	}
}
