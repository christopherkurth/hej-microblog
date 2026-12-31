<?php
/**
 * Post meta of micro posts.
 *
 * _hejmicroblog_show_exif: whether the camera data (EXIF) of the images is shown,
 * '' = default of the site (option hejmicroblog_show_exif), 'show' or 'hide'.
 * _hejmicroblog_robots: indexing of the micro post, '' = default of its format
 * (option hejmicroblog_robots), 'index' or 'noindex'.
 *
 * Edited in the editor sidebar "Microblog" via the REST API.
 *
 * @package hej-microblog
 * @since   0.2.0
 * @since   0.5.0 Added the meta _hejmicroblog_robots.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the post meta.
 *
 * @since 0.2.0
 */
final class PostMeta {

	/**
	 * Meta key: show camera data ('', 'show', 'hide').
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const string SHOW_EXIF = '_hejmicroblog_show_exif';

	/**
	 * Allowed values of SHOW_EXIF.
	 *
	 * @since 0.2.0
	 * @var string[]
	 */
	public const array SHOW_EXIF_VALUES = array( '', 'show', 'hide' );

	/**
	 * Meta key: indexing ('', 'index', 'noindex').
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string ROBOTS = '_hejmicroblog_robots';

	/**
	 * Allowed values of ROBOTS.
	 *
	 * @since 0.5.0
	 * @var string[]
	 */
	public const array ROBOTS_VALUES = array( '', 'index', 'noindex' );

	/**
	 * Registers the hooks.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_meta' ), 10 );
	}

	/**
	 * Registers the meta keys for the post type.
	 *
	 * @since 0.2.0
	 * @since 0.5.0 Added _hejmicroblog_robots.
	 *
	 * @return void
	 */
	public static function register_meta(): void {
		register_post_meta(
			PostType::NAME,
			self::SHOW_EXIF,
			array(
				'type'              => 'string',
				'description'       => __( 'Whether the camera data of the images is shown.', 'hej-microblog' ),
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => array( self::class, 'sanitize_show_exif' ),
				'auth_callback'     => array( self::class, 'can_edit' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type' => 'string',
						'enum' => self::SHOW_EXIF_VALUES,
					),
				),
			)
		);

		register_post_meta(
			PostType::NAME,
			self::ROBOTS,
			array(
				'type'              => 'string',
				'description'       => __( 'Whether search engines may index the micro post.', 'hej-microblog' ),
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => array( self::class, 'sanitize_robots' ),
				'auth_callback'     => array( self::class, 'can_edit' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type' => 'string',
						'enum' => self::ROBOTS_VALUES,
					),
				),
			)
		);
	}

	/**
	 * Sanitizes the value of ROBOTS; unknown values become ''.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_robots( $value ): string {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';

		return in_array( $value, self::ROBOTS_VALUES, true ) ? $value : '';
	}

	/**
	 * Returns the stored value of ROBOTS.
	 *
	 * @since 0.5.0
	 *
	 * @param int $post_id Post ID.
	 * @return string '', 'index' or 'noindex'.
	 */
	public static function get_robots( int $post_id ): string {
		return self::sanitize_robots( get_post_meta( $post_id, self::ROBOTS, true ) );
	}

	/**
	 * Sanitizes the value of SHOW_EXIF; unknown values become ''.
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_show_exif( $value ): string {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';

		return in_array( $value, self::SHOW_EXIF_VALUES, true ) ? $value : '';
	}

	/**
	 * Whether a user may edit the meta of a post.
	 *
	 * @since 0.2.0
	 * @since 1.0.0-rc.1 Checks the given user instead of the current one.
	 *
	 * @param mixed  $allowed  Whether the user can add the meta. Unused.
	 * @param string $meta_key Meta key. Unused.
	 * @param int    $post_id  Post ID.
	 * @param int    $user_id  User ID.
	 * @return bool
	 */
	public static function can_edit( $allowed, $meta_key, $post_id, $user_id ): bool {
		unset( $allowed, $meta_key );

		return user_can( (int) $user_id, 'edit_post', (int) $post_id );
	}

	/**
	 * Returns the stored value of SHOW_EXIF.
	 *
	 * @since 0.2.0
	 *
	 * @param int $post_id Post ID.
	 * @return string '', 'show' or 'hide'.
	 */
	public static function get_show_exif( int $post_id ): string {
		return self::sanitize_show_exif( get_post_meta( $post_id, self::SHOW_EXIF, true ) );
	}
}
