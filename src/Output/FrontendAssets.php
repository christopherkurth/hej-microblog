<?php
/**
 * Frontend stylesheet and slider script.
 *
 * Registered on every request, loaded only when needed: in the <head> on
 * micro post pages (single, archives, main queries with micro posts),
 * otherwise late while a block, the slider or a camera line is rendered.
 * Nothing is loaded in the Bricks builder panel.
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Output;

use HejChris\HejMicroblog\Assets;
use HejChris\HejMicroblog\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend assets.
 *
 * @since 0.4.0
 */
final class FrontendAssets {

	/**
	 * Handle of the stylesheet (also used by the blocks).
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string STYLE = 'hejmicroblog-frontend';

	/**
	 * Handle of the slider script.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string SLIDER_SCRIPT = 'hejmicroblog-slider';

	/**
	 * Stylesheet, relative to the plugin folder.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string STYLE_FILE = 'assets/css/frontend.css';

	/**
	 * Slider script, relative to the plugin folder.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string SLIDER_FILE = 'assets/js/slider.js';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_head' ) );
	}

	/**
	 * Registers stylesheet and script.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function register_assets(): void {
		wp_register_style( self::STYLE, Assets::url( self::STYLE_FILE ), array(), Assets::version( self::STYLE_FILE ) );
		wp_register_script(
			self::SLIDER_SCRIPT,
			Assets::url( self::SLIDER_FILE ),
			array(),
			Assets::version( self::SLIDER_FILE ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Loads the stylesheet in the <head> on micro post pages.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function enqueue_head(): void {
		if ( self::is_builder_panel() ) {
			return;
		}

		if ( is_singular( PostType::NAME ) || is_post_type_archive( PostType::NAME ) || self::main_query_has_micro_posts() ) {
			self::enqueue_style();
		}
	}

	/**
	 * Loads the stylesheet (late, if the <head> was already printed).
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function enqueue_style(): void {
		if ( ! self::is_builder_panel() && wp_style_is( self::STYLE, 'registered' ) ) {
			wp_enqueue_style( self::STYLE );
		}
	}

	/**
	 * Loads stylesheet and slider script.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function enqueue_slider(): void {
		self::enqueue_style();

		if ( ! self::is_builder_panel() && wp_script_is( self::SLIDER_SCRIPT, 'registered' ) ) {
			wp_enqueue_script( self::SLIDER_SCRIPT );
		}
	}

	/**
	 * Whether the main query contains micro posts (home, search, taxonomies).
	 *
	 * @since 0.4.0
	 *
	 * @return bool
	 */
	private static function main_query_has_micro_posts(): bool {
		global $wp_query;

		if ( ! $wp_query instanceof \WP_Query || ! is_array( $wp_query->posts ) ) {
			return false;
		}

		foreach ( $wp_query->posts as $post ) {
			if ( $post instanceof \WP_Post && PostType::NAME === $post->post_type ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether this is the Bricks builder panel (not the canvas).
	 *
	 * @since 0.4.0
	 *
	 * @return bool
	 */
	private static function is_builder_panel(): bool {
		return function_exists( 'bricks_is_builder_main' ) && bricks_is_builder_main();
	}
}
