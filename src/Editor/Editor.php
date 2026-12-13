<?php
/**
 * Calm block editor for micro posts.
 *
 * - new micro posts start with the format "status",
 * - editor settings: no Openverse, no block patterns, placeholder of the body,
 * - no block directory, no editor scripts of blocks that only add pattern
 *   tools (e.g. the "Patterns" toolbar button of Ollie Pro),
 * - editor script (assets/js/editor.js): format templates, reduced panels,
 *   sidebar "Microblog" with its extension slot, format bar above the canvas,
 * - editor stylesheet (assets/css/editor.css) for the format bar.
 *
 * Only applies to hej_micro; other post types are not touched.
 *
 * @package hej-microblog
 * @since   0.2.0
 * @since   0.3.0 Passes the REST path of the location data status to the script.
 * @since   0.5.0 Passes the indexing defaults to the script.
 * @since   0.6.0 Passes the location, ActivityPub and the alternative text check to the script.
 */

declare(strict_types=1);

namespace HejChris\Microblog\Editor;

use HejChris\Microblog\Assets;
use HejChris\Microblog\Fediverse\ActivityPub;
use HejChris\Microblog\Formats;
use HejChris\Microblog\I18n;
use HejChris\Microblog\Location\GeoMeta;
use HejChris\Microblog\Media\AltText;
use HejChris\Microblog\Options;
use HejChris\Microblog\PostMeta;
use HejChris\Microblog\PostType;
use HejChris\Microblog\Rest\GpsController;
use HejChris\Microblog\Rest\LocationController;
use HejChris\Microblog\Seo\Integration;
use WP_Block_Editor_Context;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Editor integration.
 *
 * @since 0.2.0
 */
final class Editor {

	/**
	 * Handle of the editor script.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const string SCRIPT = 'hej-micro-editor';

	/**
	 * Path of the editor script, relative to the module folder.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const string SCRIPT_FILE = 'assets/js/editor.js';

	/**
	 * Handle of the editor stylesheet.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const string STYLE = 'hej-micro-editor';

	/**
	 * Path of the editor stylesheet, relative to the module folder.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const string STYLE_FILE = 'assets/css/editor.css';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_insert_post', array( self::class, 'set_default_format' ), 10, 3 );
		add_filter( 'block_editor_settings_all', array( self::class, 'filter_settings' ), 20, 2 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'remove_block_directory' ), 0 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'dequeue_block_scripts' ), 100 );
		add_action( 'enqueue_block_assets', array( self::class, 'dequeue_block_scripts' ), 100 );
	}

	/**
	 * Sets the default format on the auto-draft of a new micro post.
	 *
	 * @since 0.2.0
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an update of an existing post.
	 * @return void
	 */
	public static function set_default_format( $post_id, $post, $update ): void {
		if ( $update || ! $post instanceof WP_Post || PostType::NAME !== $post->post_type || 'auto-draft' !== $post->post_status ) {
			return;
		}

		$format = FormatTemplates::default_format();

		if ( '' !== $format && false === get_post_format( $post ) ) {
			set_post_format( $post, $format );
		}
	}

	/**
	 * Adjusts the editor settings for micro posts.
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $settings Editor settings.
	 * @param mixed $context  Block editor context.
	 * @return mixed
	 */
	public static function filter_settings( $settings, $context ) {
		if ( ! is_array( $settings ) || ! $context instanceof WP_Block_Editor_Context || ! $context->post instanceof WP_Post || PostType::NAME !== $context->post->post_type ) {
			return $settings;
		}

		$settings['enableOpenverseMediaCategory']         = false;
		$settings['bodyPlaceholder']                      = __( 'What’s happening?', 'hej-microblog' );
		$settings['__experimentalBlockPatterns']          = array();
		$settings['__experimentalBlockPatternCategories'] = array();

		return $settings;
	}

	/**
	 * Removes the block directory from the editor of micro posts.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function remove_block_directory(): void {
		if ( self::is_micro_screen() ) {
			remove_action( 'enqueue_block_editor_assets', 'wp_enqueue_editor_block_directory_assets' );
		}
	}

	/**
	 * Does not load the editor scripts of some blocks in the editor of micro posts.
	 *
	 * Meant for blocks whose script only adds pattern tools to the editor,
	 * like the "Patterns" toolbar button of Ollie Pro (block
	 * ollie/pattern-block). Patterns are hidden in micro posts anyway.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function dequeue_block_scripts(): void {
		if ( ! self::is_micro_screen() ) {
			return;
		}

		/**
		 * Filters the blocks whose editor scripts are not loaded for micro posts.
		 *
		 * @since 0.2.0
		 *
		 * @param string[] $blocks Block names, default array( 'ollie/pattern-block' ).
		 */
		$blocks = apply_filters( 'hej_micro/editor_unloaded_blocks', array( 'ollie/pattern-block' ) );

		if ( ! is_array( $blocks ) ) {
			return;
		}

		$registry = \WP_Block_Type_Registry::get_instance();

		foreach ( $blocks as $name ) {
			$type = is_string( $name ) ? $registry->get_registered( $name ) : null;

			if ( null === $type ) {
				continue;
			}

			foreach ( $type->editor_script_handles as $handle ) {
				wp_dequeue_script( $handle );
			}
		}
	}

	/**
	 * Enqueues the editor script with its configuration and translations, and the stylesheet.
	 *
	 * @since 0.2.0
	 * @since 0.3.0 Added the REST path of the location data status (gpsPath).
	 * @since 0.5.0 Added the indexing (metaRobots, robots, seopress).
	 * @since 0.6.0 Added the location, ActivityPub and the patterns of the alternative text check.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		if ( ! self::is_micro_screen() ) {
			return;
		}

		$url = Assets::url( self::SCRIPT_FILE );

		if ( '' === $url ) {
			return;
		}

		wp_enqueue_script(
			self::SCRIPT,
			$url,
			array( 'wp-api-fetch', 'wp-blocks', 'wp-components', 'wp-core-data', 'wp-data', 'wp-dom-ready', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-notices', 'wp-plugins' ),
			Assets::version( self::SCRIPT_FILE ),
			array( 'in_footer' => true )
		);

		wp_enqueue_style( self::STYLE, Assets::url( self::STYLE_FILE ), array(), Assets::version( self::STYLE_FILE ) );

		$config = self::script_config();

		wp_add_inline_script( self::SCRIPT, 'window.hejMicroEditorConfig = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ';', 'before' );
		wp_set_script_translations( self::SCRIPT, I18n::DOMAIN, HEJ_MICROBLOG_DIR . '/languages' );
	}

	/**
	 * Returns the configuration of the editor script (window.hejMicroEditorConfig).
	 *
	 * The key "activitypub" exists only if the ActivityPub plugin is active
	 * and federates micro posts; without it the script shows no Fediverse
	 * notices.
	 *
	 * @since 0.6.0
	 *
	 * @return array<string, mixed>
	 */
	public static function script_config(): array {
		$config = array(
			'postType'      => PostType::NAME,
			'templates'     => FormatTemplates::all(),
			'fallback'      => FormatTemplates::FALLBACK,
			'allowedBlocks' => BlockTypes::allowed(),
			'metaShowExif'  => PostMeta::SHOW_EXIF,
			'showExif'      => Options::show_exif_default(),
			'formats'       => Formats::for_script( self::editor_formats() ),
			'gpsPath'       => GpsController::path(),
			'metaRobots'    => PostMeta::ROBOTS,
			'robots'        => self::robots_defaults(),
			'seopress'      => Integration::SEOPRESS === Integration::mode(),
			'location'      => self::location_config(),
			'altPatterns'   => AltText::patterns(),
		);

		if ( ActivityPub::supports_micro() ) {
			$config['activitypub'] = self::activitypub_config();
		}

		return $config;
	}

	/**
	 * Returns the configuration of the location management in the sidebar.
	 *
	 * @since 0.6.0
	 *
	 * @return array{ui: bool, meta: bool, path: string, keys: array<string, string>}
	 */
	private static function location_config(): array {
		$post = get_post();

		/**
		 * Filters whether the sidebar "Microblog" manages the location of a micro post.
		 *
		 * Return false if a location plugin (e.g. HEJ Location) offers its
		 * own interface. "Location from photo" is part of this interface;
		 * the REST endpoint stays available.
		 *
		 * @since 0.6.0
		 *
		 * @param bool         $ui   Default true.
		 * @param WP_Post|null $post Micro post of the editor.
		 */
		$ui = (bool) apply_filters( 'hej_micro/location_ui', true, $post instanceof WP_Post ? $post : null );

		return array(
			'ui'   => $ui,
			'meta' => GeoMeta::rest_available(),
			'path' => LocationController::path(),
			'keys' => array(
				'latitude'  => GeoMeta::LATITUDE,
				'longitude' => GeoMeta::LONGITUDE,
				'address'   => GeoMeta::ADDRESS,
				'public'    => GeoMeta::PUBLIC,
			),
		);
	}

	/**
	 * Returns the configuration of the Fediverse notices.
	 *
	 * @since 0.6.0
	 *
	 * @return array{active: bool, supported: bool, hold: bool, maxAttachments: int}
	 */
	private static function activitypub_config(): array {
		$post = get_post();

		return array(
			'active'         => true,
			'supported'      => true,
			'hold'           => Options::hold_federation(),
			'maxAttachments' => ActivityPub::max_attachments( $post instanceof WP_Post ? (int) $post->ID : 0 ),
		);
	}

	/**
	 * Returns the indexing default of every format ("standard" included).
	 *
	 * @since 0.5.0
	 *
	 * @return array<string, string> Format slug => 'index' or 'noindex'.
	 */
	private static function robots_defaults(): array {
		$robots   = Options::robots();
		$defaults = array();

		foreach ( array_merge( array( 'standard' ), PostType::formats() ) as $format ) {
			$defaults[ $format ] = $robots[ $format ] ?? Options::NOINDEX;
		}

		return $defaults;
	}

	/**
	 * Returns the formats offered in the editor, in display order.
	 *
	 * Same set as the format selection of the editor: the formats of micro
	 * posts that the theme supports.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	private static function editor_formats(): array {
		$formats = Formats::available();
		$support = get_theme_support( 'post-formats' );

		if ( is_array( $support ) && isset( $support[0] ) && is_array( $support[0] ) ) {
			$formats = array_values( array_intersect( $formats, $support[0] ) );
		}

		return $formats;
	}

	/**
	 * Whether the current admin screen is the block editor of a micro post.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	private static function is_micro_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen instanceof \WP_Screen && PostType::NAME === $screen->post_type && $screen->is_block_editor();
	}
}
