<?php
/**
 * Integration with the ActivityPub plugin (Automattic, checked with 9.5.0).
 *
 * ActivityPub is optional: HEJ Microblog works fully without it. Whether
 * micro posts are federated is decided only by the post types selected in
 * the ActivityPub settings (Settings → ActivityPub → Supported post types).
 * All filters below only act if the plugin is active and supports micro
 * posts (supports_micro()); otherwise every filter returns its value
 * unchanged.
 *
 * - Support: not added by HEJ Microblog. The filter
 *   hejmicroblog_activitypub_support (default false) can add it in code.
 * - Object type: always "Note" (activitypub_post_object_type), so no name
 *   and no summary; the content template has no [ap_title]
 *   (activitypub_object_content_template).
 * - Context: while ActivityPub transforms a micro post, Display returns the
 *   syndication context "federation". ActivityPub sets the filter
 *   activitypub_is_activitypub_request to true around all getters of a
 *   transformation (content and attachments), and get_content() is wrapped
 *   by activitypub_before_get_content / activitypub_the_content.
 * - Location: only if it is public by HEJ Microblog's rules
 *   (activitypub_post_location; ActivityPub itself sends it unless
 *   geo_public is "0").
 * - EXIF: the exifData of image attachments only if the camera data of the
 *   post is shown (activitypub_image_exif).
 *
 * Nothing here changes how or when ActivityPub sends. All filters are
 * registered always and only act on micro posts; without the plugin they
 * never run.
 *
 * @package hej-microblog
 * @since   0.6.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Fediverse;

use HejChris\HejMicroblog\Display;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\PostType;
use WP_Comment;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * ActivityPub integration.
 *
 * @since 0.6.0
 */
final class ActivityPub {

	/**
	 * Default maximum of media attachments of ActivityPub (ACTIVITYPUB_MAX_IMAGE_ATTACHMENTS).
	 *
	 * @since 0.6.0
	 * @var int
	 */
	private const int DEFAULT_MAX_ATTACHMENTS = 4;

	/**
	 * Open get_content() calls of ActivityPub: true for a micro post, false for others.
	 *
	 * The post argument of activitypub_the_content cannot tell which call ends:
	 * get_content() calls wp_reset_postdata() before the filter and passes the
	 * global post, which is then the post of the main query (ActivityPub 9.5.0).
	 *
	 * @since 0.6.0
	 * @var list<bool>
	 */
	private static array $content_stack = array();

	/**
	 * ID of the micro post ActivityPub transforms (0 if none).
	 *
	 * @since 0.6.0
	 * @var int
	 */
	private static int $post_id = 0;

	/**
	 * Registers the hooks.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function register(): void {
		// After ActivityPub adds the support of its option (init, priority 11).
		add_action( 'init', array( self::class, 'add_support' ), 12 );

		add_filter( 'activitypub_transformer', array( self::class, 'remember_post' ), 1, 2 );
		add_filter( 'activitypub_post_object_type', array( self::class, 'object_type' ), 10, 2 );
		add_filter( 'activitypub_object_content_template', array( self::class, 'content_template' ), 10, 2 );
		add_filter( 'activitypub_post_location', array( self::class, 'location' ), 10, 2 );
		add_filter( 'activitypub_image_exif', array( self::class, 'image_exif' ), 10, 3 );
		add_action( 'activitypub_before_get_content', array( self::class, 'begin_content' ), PHP_INT_MIN );
		add_filter( 'activitypub_the_content', array( self::class, 'end_content' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Whether the ActivityPub plugin is loaded.
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		return defined( 'ACTIVITYPUB_PLUGIN_VERSION' );
	}

	/**
	 * Version of the ActivityPub plugin.
	 *
	 * @since 0.6.0
	 *
	 * @return string '' if not loaded.
	 */
	public static function version(): string {
		return self::is_active() ? (string) constant( 'ACTIVITYPUB_PLUGIN_VERSION' ) : '';
	}

	/**
	 * Adds the support of ActivityPub to micro posts if a filter asks for it.
	 *
	 * By default the selection in the ActivityPub settings decides.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function add_support(): void {
		/**
		 * Filters whether HEJ Microblog adds the support of ActivityPub to micro posts.
		 *
		 * By default the post types selected in the ActivityPub settings
		 * (Settings → ActivityPub → Supported post types) decide. Return true
		 * to federate micro posts regardless of that selection.
		 *
		 * @since 0.6.0
		 *
		 * @param bool $support Default false.
		 */
		if ( self::is_active() && true === apply_filters( 'hejmicroblog_activitypub_support', false ) ) {
			add_post_type_support( PostType::NAME, 'activitypub' );
		}
	}

	/**
	 * Whether micro posts are federated by ActivityPub.
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	public static function supports_micro(): bool {
		return self::is_active() && post_type_supports( PostType::NAME, 'activitypub' );
	}

	/**
	 * Whether a value is a micro post that ActivityPub federates.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $post Post.
	 * @return bool
	 * @phpstan-assert-if-true WP_Post $post
	 */
	public static function handles( $post ): bool {
		return self::is_micro( $post ) && self::supports_micro();
	}

	/**
	 * Whether ActivityPub transforms a micro post right now (content, attachments …).
	 *
	 * Always false if ActivityPub does not federate micro posts.
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	public static function is_transforming(): bool {
		if ( self::in_content() ) {
			return true;
		}

		// ActivityPub adds __return_true to this filter around all getters of a transformation.
		return self::supports_micro() && true === apply_filters( 'activitypub_is_activitypub_request', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Reads the filter of the ActivityPub plugin.
	}

	/**
	 * Whether ActivityPub generates the content (get_content()) of a micro post right now.
	 *
	 * Only then images that are attachments are removed from the content.
	 * ActivityPub renders the content a second time for the attachments
	 * (to check which images are visible); there they must stay.
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	public static function in_content(): bool {
		return in_array( true, self::$content_stack, true );
	}

	/**
	 * Returns the micro post ActivityPub transforms.
	 *
	 * @since 0.6.0
	 *
	 * @return WP_Post|null
	 */
	public static function current_post(): ?WP_Post {
		return self::$post_id > 0 ? PostData::micro_post( self::$post_id ) : null;
	}

	/**
	 * Returns the maximum number of media attachments of a post.
	 *
	 * ActivityPub reads the post meta activitypub_max_image_attachments, then
	 * the option of the same name (default 4), then the filter
	 * activitypub_max_image_attachments. It applies to images, audio and
	 * video together.
	 *
	 * @since 0.6.0
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	public static function max_attachments( int $post_id ): int {
		if ( function_exists( '\Activitypub\get_max_attachments' ) ) {
			return max( 0, (int) \Activitypub\get_max_attachments( $post_id ) );
		}

		return self::DEFAULT_MAX_ATTACHMENTS;
	}

	/**
	 * URL of the ActivityPub settings.
	 *
	 * @since 0.6.0
	 *
	 * @return string
	 */
	public static function settings_url(): string {
		return admin_url( 'options-general.php?page=activitypub&tab=settings' );
	}

	/**
	 * Remembers the micro post of a transformer (the transformer stays unchanged).
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $transformer Transformer of another plugin, null for the default.
	 * @param mixed $data        Object to transform.
	 * @return mixed
	 */
	public static function remember_post( $transformer, $data ) {
		self::$post_id = self::handles( $data ) ? (int) $data->ID : 0;

		return $transformer;
	}

	/**
	 * Micro posts are always a Note, whatever the global setting.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $object_type Computed object type.
	 * @param mixed $post        Post.
	 * @return mixed
	 */
	public static function object_type( $object_type, $post ) {
		return self::handles( $post ) ? 'Note' : $object_type;
	}

	/**
	 * Removes the title from the content template of micro posts.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $template Template with shortcodes.
	 * @param mixed $post     Post.
	 * @return mixed
	 */
	public static function content_template( $template, $post ) {
		if ( ! is_string( $template ) || ! self::handles( $post ) ) {
			return $template;
		}

		$template = trim( (string) preg_replace( '/\[ap_title\b[^\]]*\]\s*/', '', $template ) );

		return '' === $template ? '[ap_content]' : $template;
	}

	/**
	 * Location of a micro post only if it is public, never of a post with a password.
	 *
	 * @since 0.6.0
	 * @since 1.0.0-rc.1 Null for posts with a password.
	 *
	 * @param mixed $place Place object of ActivityPub.
	 * @param mixed $post  Post.
	 * @return mixed Place array or null.
	 */
	public static function location( $place, $post ) {
		if ( ! self::handles( $post ) ) {
			return $place;
		}

		// Not post_password_required(): it is false for an author who saves in the editor (REST),
		// but nobody on another server has entered the password.
		$location = '' === (string) $post->post_password ? PostData::location( $post ) : null;

		if ( null === $location || null === $location['latitude'] || null === $location['longitude'] ) {
			return null;
		}

		$micro_place = array(
			'type'      => 'Place',
			'latitude'  => $location['latitude'],
			'longitude' => $location['longitude'],
		);

		if ( '' !== $location['address'] ) {
			$micro_place['name'] = $location['address'];
		}

		/**
		 * Filters the ActivityStreams Place of a micro post (only public locations).
		 *
		 * @since 0.6.0
		 *
		 * @param array<string, mixed>|null $place Place with type, latitude, longitude and name; null for none.
		 * @param WP_Post                   $post  Micro post.
		 */
		return apply_filters( 'hejmicroblog_activitypub_location', $micro_place, $post );
	}

	/**
	 * Drops the EXIF data of image attachments if the camera data of the micro post is hidden or the post has a password.
	 *
	 * @since 0.6.0
	 * @since 1.0.0-rc.1 None for posts with a password.
	 *
	 * @param mixed $exif_data     PropertyValue objects.
	 * @param mixed $image_meta    Image meta (unused).
	 * @param mixed $attachment_id Attachment ID (unused).
	 * @return mixed
	 */
	public static function image_exif( $exif_data, $image_meta = null, $attachment_id = 0 ) {
		unset( $image_meta, $attachment_id );

		$post = self::current_post();

		// The stored password, not the cookie: see location().
		return null !== $post && ( '' !== (string) $post->post_password || ! Display::show_exif( $post ) ) ? array() : $exif_data;
	}

	/**
	 * Starts the content of a post.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $post Post.
	 * @return void
	 */
	public static function begin_content( $post ): void {
		$micro                 = self::handles( $post );
		self::$content_stack[] = $micro;
		if ( $micro ) {
			self::$post_id = (int) $post->ID;
		}
	}

	/**
	 * Ends the content of the post that began last.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $content Content.
	 * @param mixed $post    Post.
	 * @return mixed
	 */
	public static function end_content( $content, $post = null ) {
		// Comments run this filter without activitypub_before_get_content.
		if ( ! $post instanceof WP_Comment && array() !== self::$content_stack ) {
			array_pop( self::$content_stack );
		}

		return $content;
	}

	/**
	 * Whether a value is a micro post.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $post Post.
	 * @return bool
	 * @phpstan-assert-if-true WP_Post $post
	 */
	private static function is_micro( $post ): bool {
		return $post instanceof WP_Post && PostType::NAME === $post->post_type;
	}
}
