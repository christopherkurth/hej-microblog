<?php
/**
 * Dynamic blocks of the microblog (category "Microblog").
 *
 * The block.json files live in blocks/<name>/, rendered on the server (render callbacks in
 * this namespace), editor preview with ServerSideRender in
 * assets/js/blocks.js (no build step). All blocks use the post of the block
 * context, so they work in Query Loops.
 *
 * @package hej-microblog
 * @since   0.4.0
 * @since   0.6.1 Added hej-micro/comments-link.
 */

declare(strict_types=1);

namespace HejChris\Microblog\Blocks;

use HejChris\Microblog\Assets;
use HejChris\Microblog\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Block registration.
 *
 * @since 0.4.0
 */
final class Blocks {

	/**
	 * Slug of the block category.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string CATEGORY = 'hej-micro';

	/**
	 * Handle of the editor script.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string EDITOR_SCRIPT = 'hej-micro-blocks';

	/**
	 * Editor script, relative to the module folder.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string EDITOR_SCRIPT_FILE = 'assets/js/blocks.js';

	/**
	 * Block folders (below blocks/) and their render callbacks.
	 *
	 * @since 0.4.0
	 * @since 0.6.1 Added comments-link.
	 * @var array<string, class-string>
	 */
	private const array BLOCKS = array(
		'format'        => FormatBlock::class,
		'camera-data'   => CameraDataBlock::class,
		'location'      => LocationBlock::class,
		'format-nav'    => FormatNavBlock::class,
		'comments-link' => CommentsLinkBlock::class,
	);

	/**
	 * Registers the hooks.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_blocks' ) );
		add_filter( 'block_categories_all', array( self::class, 'add_category' ) );
	}

	/**
	 * Registers the editor script and the blocks.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function register_blocks(): void {
		$url = Assets::url( self::EDITOR_SCRIPT_FILE );

		if ( '' !== $url ) {
			wp_register_script(
				self::EDITOR_SCRIPT,
				$url,
				array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
				Assets::version( self::EDITOR_SCRIPT_FILE ),
				array( 'in_footer' => true )
			);
			wp_set_script_translations( self::EDITOR_SCRIPT, I18n::DOMAIN, HEJ_MICROBLOG_DIR . '/languages' );
		}

		foreach ( self::BLOCKS as $folder => $class ) {
			register_block_type(
				Assets::path( 'blocks/' . $folder ),
				array( 'render_callback' => array( $class, 'render' ) )
			);
		}
	}

	/**
	 * Adds the block category "Microblog".
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $categories Block categories.
	 * @return mixed
	 */
	public static function add_category( $categories ) {
		if ( ! is_array( $categories ) || in_array( self::CATEGORY, array_column( $categories, 'slug' ), true ) ) {
			return $categories;
		}

		$categories[] = array(
			'slug'  => self::CATEGORY,
			'title' => _x( 'Microblog', 'block category', 'hej-microblog' ),
			'icon'  => null,
		);

		return $categories;
	}

	/**
	 * Returns a string attribute limited to allowed values.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $key        Attribute.
	 * @param string[]             $allowed    Allowed values, the first is the default.
	 * @return string
	 */
	public static function choice( array $attributes, string $key, array $allowed ): string {
		$value = $attributes[ $key ] ?? '';

		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : $allowed[0];
	}

	/**
	 * Returns a boolean attribute.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $key        Attribute.
	 * @param bool                 $fallback   Value if the attribute is missing.
	 * @return bool
	 */
	public static function flag( array $attributes, string $key, bool $fallback ): bool {
		return isset( $attributes[ $key ] ) ? (bool) $attributes[ $key ] : $fallback;
	}
}
