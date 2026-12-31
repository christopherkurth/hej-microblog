<?php
/**
 * Block templates per post format.
 *
 * Single source for PHP (template of new posts) and the editor script
 * (format switch), passed to the script as JSON. A template uses the core
 * format of block templates: list of array( name, attributes, inner blocks ).
 * The main block of a template is locked against moving and removing.
 *
 * @package hej-microblog
 * @since   0.2.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Editor;

use HejChris\HejMicroblog\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Format templates.
 *
 * @since 0.2.0
 */
final class FormatTemplates {

	/**
	 * Key of the template for formats without their own template.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const string FALLBACK = '_default';

	/**
	 * Format of new micro posts.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const string DEFAULT_FORMAT = 'status';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'register_post_type_args', array( self::class, 'filter_post_type_args' ), 10, 2 );
	}

	/**
	 * Sets the template of new micro posts (template of the default format).
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $args      Post type arguments.
	 * @param mixed $post_type Post type key.
	 * @return mixed
	 */
	public static function filter_post_type_args( $args, $post_type ) {
		if ( PostType::NAME !== $post_type || ! is_array( $args ) ) {
			return $args;
		}

		$args['template']      = self::for_format( self::default_format() );
		$args['template_lock'] = false;

		return $args;
	}

	/**
	 * Returns the format of new micro posts.
	 *
	 * @since 0.2.0
	 *
	 * @return string "status" if it is allowed, otherwise '' (standard).
	 */
	public static function default_format(): string {
		return in_array( self::DEFAULT_FORMAT, PostType::formats(), true ) ? self::DEFAULT_FORMAT : '';
	}

	/**
	 * Returns the template of a format.
	 *
	 * @since 0.2.0
	 *
	 * @param string $format Format slug, '' or "standard" for the fallback.
	 * @return array<int, array<int, mixed>>
	 */
	public static function for_format( string $format ): array {
		$templates = self::all();

		return $templates[ $format ] ?? $templates[ self::FALLBACK ];
	}

	/**
	 * Returns all templates, keyed by format (plus FALLBACK).
	 *
	 * @since 0.2.0
	 *
	 * @return array<string, array<int, array<int, mixed>>>
	 */
	public static function all(): array {
		$defaults = self::defaults();

		/**
		 * Filters the block templates per post format of micro posts.
		 *
		 * Keys are format slugs, "_default" is used for formats without their
		 * own template. A template is a list of array( name, attributes,
		 * inner blocks ). Blocks that are not allowed in micro posts
		 * (hejmicroblog_allowed_blocks) are removed.
		 *
		 * @since 0.2.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param array<string, array> $templates Templates by format.
		 */
		$templates = apply_filters( 'hejmicroblog_format_templates', $defaults );
		$templates = is_array( $templates ) ? $templates : $defaults;
		$allowed   = BlockTypes::allowed();
		$result    = array();

		foreach ( $templates as $format => $template ) {
			if ( ! is_string( $format ) || ! is_array( $template ) ) {
				continue;
			}
			$clean = self::sanitize( $template, $allowed );
			if ( array() !== $clean ) {
				$result[ $format ] = $clean;
			}
		}

		if ( ! isset( $result[ self::FALLBACK ] ) ) {
			$result[ self::FALLBACK ] = self::sanitize( $defaults[ self::FALLBACK ], $allowed );
		}

		return $result;
	}

	/**
	 * Returns the default templates.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string, array<int, array<int, mixed>>>
	 */
	private static function defaults(): array {
		$lock      = array(
			'lock' => array(
				'move'   => true,
				'remove' => true,
			),
		);
		$paragraph = array( 'core/paragraph', array( 'placeholder' => __( 'What’s happening?', 'hej-microblog' ) ) );
		$caption   = array( 'core/paragraph', array( 'placeholder' => __( 'Say something about it…', 'hej-microblog' ) ) );

		return array(
			self::FALLBACK => array( $paragraph ),
			'status'       => array( $paragraph ),
			'image'        => array( array( 'core/image', $lock ), $caption ),
			'gallery'      => array( array( 'core/gallery', $lock ), $caption ),
			'audio'        => array( array( 'core/embed', $lock ), $caption ),
			'video'        => array( array( 'core/video', $lock ), $caption ),
			'quote'        => array(
				array(
					'core/quote',
					$lock,
					array( array( 'core/paragraph', array( 'placeholder' => __( 'Add a quote…', 'hej-microblog' ) ) ) ),
				),
			),
			'link'         => array( array( 'core/paragraph', array( 'placeholder' => __( 'Paste a link and say something about it…', 'hej-microblog' ) ) ) ),
		);
	}

	/**
	 * Normalizes a template and removes blocks that are not allowed.
	 *
	 * @since 0.2.0
	 *
	 * @param array<int|string, mixed> $template Raw template.
	 * @param string[]                 $allowed  Allowed block names.
	 * @return array<int, array<int, mixed>>
	 */
	private static function sanitize( array $template, array $allowed ): array {
		$result = array();

		foreach ( $template as $block ) {
			if ( ! is_array( $block ) || ! isset( $block[0] ) || ! is_string( $block[0] ) ) {
				continue;
			}

			// The allowed block types also apply to inner blocks.
			if ( ! in_array( $block[0], $allowed, true ) ) {
				continue;
			}

			// An object, so empty attributes are encoded as {} for the editor.
			$attributes = isset( $block[1] ) && is_array( $block[1] ) ? $block[1] : array();
			$inner      = isset( $block[2] ) && is_array( $block[2] ) ? self::sanitize( $block[2], $allowed ) : array();
			$result[]   = array( $block[0], (object) $attributes, $inner );
		}

		return $result;
	}
}
