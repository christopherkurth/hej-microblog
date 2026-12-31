<?php
/**
 * Optional integration of the plugin Image Socialiser (Simon Kraft).
 *
 * Image Socialiser generates branded Open Graph images per post and passes
 * them to SEOPress (filters seopress_social_og_thumb and
 * seopress_social_twitter_card_thumb, priority 10, plus its own og:image on
 * wp_head 99 if SEOPress never called these filters). Checked against
 * 1.0.0-beta.3:
 *
 * - Detection: constant IMAGE_SOCIALISER_VERSION, class
 *   happyhappy\ImageSocialiser\Generation\Post_Types. Micro posts only use it
 *   if the post type is enabled there (Post_Types::is_supported(), option
 *   image_socialiser_post_types, filter image_socialiser_supported_post_types)
 *   and its SEO adapter is the one of SEOPress (Seo_Handler::get_active_adapter()).
 * - image_socialiser_resolved_image: every image Image Socialiser resolves
 *   for a post (SEOPress filters, its wp_head fallback, oEmbed) runs through
 *   this filter. For micro posts whose social image does not come from
 *   Image Socialiser (SocialImage::source()), it returns null; Image
 *   Socialiser then leaves the SEOPress value alone and prints nothing.
 * - Card title: Image Socialiser reads its field _image_socialiser_title,
 *   then get_the_title() (empty for micro posts). Its content hash and its
 *   editor preview read the same, unfiltered. When a micro post is saved
 *   (save_post_hejmicroblog priority 10, after the location data removal at 5,
 *   and again on rest_after_insert_hejmicroblog, because the block editor
 *   writes meta after save_post), the field gets the current fallback title,
 *   remembered in _hejmicroblog_is_title. A value set by the user (different
 *   from the remembered one) is never changed. Both run before
 *   wp_after_insert_post, where Image Socialiser may render synchronously;
 *   its queue on save_post 20 already sees the new title. Filter
 *   hejmicroblog_image_socialiser_sync_title, WP-CLI
 *   "wp hej-microblog image-socialiser sync-titles" for existing posts.
 * - image_socialiser_binding_text: stays as a fallback for an empty field
 *   (posts not synced yet, sync switched off); then only the rendered text
 *   is right, not the hash.
 *
 * Generation itself stays in Image Socialiser (settings → post types).
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Seo;

use HejChris\HejMicroblog\FallbackTitle;
use HejChris\HejMicroblog\PostType;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Detects Image Socialiser and steers it for micro posts.
 *
 * @since 0.5.0
 */
final class ImageSocialiser {

	/**
	 * Post types of Image Socialiser.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string POST_TYPES_CLASS = 'happyhappy\\ImageSocialiser\\Generation\\Post_Types';

	/**
	 * SEO handler of Image Socialiser.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string SEO_HANDLER_CLASS = 'happyhappy\\ImageSocialiser\\Seo\\Seo_Handler';

	/**
	 * Meta of the manual image chosen in Image Socialiser (Resolver::META_OVERRIDE_ID).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string OVERRIDE_META = '_image_socialiser_override_id';

	/**
	 * Card title field of Image Socialiser (Binding::META_TITLE).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string TITLE_META = '_image_socialiser_title';

	/**
	 * The card title HEJ Microblog wrote last (to tell it from a value of the user).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string OUR_TITLE_META = '_hejmicroblog_is_title';

	/**
	 * Result of sync_title(): the field was (or would be) written.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SYNC_WRITTEN = 'written';

	/**
	 * Result of sync_title(): the field already holds the current fallback title.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SYNC_CURRENT = 'current';

	/**
	 * Result of sync_title(): the user set a title of their own, nothing changed.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SYNC_OWN = 'own';

	/**
	 * Result of sync_title(): not synced (switched off, not a micro post, auto draft).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SYNC_SKIPPED = 'skipped';

	/**
	 * Our card title before our last write in this request, per post ID.
	 *
	 * The block editor may send the old value back in the same save (REST
	 * meta is written after save_post); that value still counts as ours.
	 *
	 * @since 0.5.0
	 * @var array<int, string>
	 */
	private static array $previous = array();

	/**
	 * Settings page of Image Socialiser.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SETTINGS_PAGE = 'options-general.php?page=image-socialiser';

	/**
	 * Registers the hooks (only used when Image Socialiser runs them).
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'image_socialiser_resolved_image', array( self::class, 'filter_resolved_image' ), PHP_INT_MAX, 2 );
		add_filter( 'image_socialiser_binding_text', array( self::class, 'filter_text' ), 10, 3 );
		add_action( 'save_post_' . PostType::NAME, array( self::class, 'on_save' ), 10, 2 );
		add_action( 'rest_after_insert_' . PostType::NAME, array( self::class, 'on_rest_insert' ) );
	}

	/**
	 * Whether Image Socialiser is active.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public static function active(): bool {
		return defined( 'IMAGE_SOCIALISER_VERSION' ) && class_exists( self::POST_TYPES_CLASS );
	}

	/**
	 * Whether micro posts are enabled in Image Socialiser (settings → post types).
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public static function enabled_for_micro(): bool {
		$class = self::POST_TYPES_CLASS;

		return self::active() && method_exists( $class, 'is_supported' ) && (bool) $class::is_supported( PostType::NAME );
	}

	/**
	 * Whether Image Socialiser passes its images to SEOPress.
	 *
	 * Its first active SEO adapter wins; with another SEO plugin it uses that one.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public static function uses_seopress(): bool {
		$class = self::SEO_HANDLER_CLASS;

		if ( ! self::active() || ! class_exists( $class ) || ! method_exists( $class, 'get_active_adapter' ) ) {
			return false;
		}

		$adapter = $class::get_active_adapter();

		return is_object( $adapter ) && method_exists( $adapter, 'get_id' ) && 'seopress' === $adapter->get_id();
	}

	/**
	 * Whether Image Socialiser can provide the social image of micro posts.
	 *
	 * Active, enabled for micro posts and connected to SEOPress.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public static function available(): bool {
		$available = self::enabled_for_micro() && self::uses_seopress();

		/**
		 * Filters whether Image Socialiser provides social images of micro posts.
		 *
		 * @since 0.5.0
		 *
		 * @param bool $available Active, enabled for micro posts and connected to SEOPress.
		 */
		return (bool) apply_filters( 'hejmicroblog_image_socialiser_available', $available );
	}

	/**
	 * Whether an image was chosen for the post in Image Socialiser.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function has_override( WP_Post $post ): bool {
		return (int) get_post_meta( $post->ID, self::OVERRIDE_META, true ) > 0;
	}

	/**
	 * Drops the image of Image Socialiser for micro posts that use another source.
	 *
	 * Only while Image Socialiser is available (enabled for micro posts and
	 * connected to SEOPress): with another SEO plugin or without one, HEJ
	 * Microblog outputs no social image and leaves Image Socialiser alone.
	 *
	 * Always for a micro post with a password: a card may show its photo
	 * (featured image) or, until it is generated again, its former text.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-rc.1 No image for posts with a password.
	 *
	 * @param mixed $image Image data of Image Socialiser or null.
	 * @param mixed $post  Post.
	 * @return mixed
	 */
	public static function filter_resolved_image( $image, $post = null ) {
		if ( ! $post instanceof WP_Post || PostType::NAME !== $post->post_type ) {
			return $image;
		}

		if ( '' !== (string) $post->post_password ) {
			return null;
		}

		if ( ! self::available() ) {
			return $image;
		}

		return SocialImage::PLUGIN === SocialImage::source( $post, SocialImage::OG ) ? $image : null;
	}

	/**
	 * Uses the fallback title for an empty title of a micro post on the card.
	 *
	 * Fallback for an empty card title field (not synced yet or sync switched
	 * off). A title set in Image Socialiser or in the post always wins.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $value  Text of the source.
	 * @param mixed $source Text source of the template ("title", "subtitle", …).
	 * @param mixed $post   Post or null (archives, terms).
	 * @return mixed
	 */
	public static function filter_text( $value, $source = '', $post = null ) {
		if ( 'title' !== $source || ! $post instanceof WP_Post || PostType::NAME !== $post->post_type || ! is_string( $value ) || '' !== trim( $value ) ) {
			return $value;
		}

		return FallbackTitle::get( $post );
	}

	/**
	 * Whether the card title of a micro post is written to Image Socialiser.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Post $post Micro post.
	 * @return bool
	 */
	public static function sync_title_enabled( WP_Post $post ): bool {
		/**
		 * Filters whether the fallback title is written to the card title field of Image Socialiser.
		 *
		 * @since 0.5.0
		 *
		 * @param bool    $sync Default: Image Socialiser is active and micro posts are enabled there.
		 * @param WP_Post $post Micro post.
		 */
		return (bool) apply_filters( 'hejmicroblog_image_socialiser_sync_title', self::enabled_for_micro(), $post );
	}

	/**
	 * Syncs the card title when a micro post is saved.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $post    Post.
	 * @return void
	 */
	public static function on_save( $post_id, $post = null ): void {
		if ( ! $post instanceof WP_Post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}

		self::sync_title( $post );
	}

	/**
	 * Syncs the card title again after the REST API wrote the meta of the request.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $post Post.
	 * @return void
	 */
	public static function on_rest_insert( $post ): void {
		$post = $post instanceof WP_Post ? get_post( $post->ID ) : null;

		if ( $post instanceof WP_Post ) {
			self::sync_title( $post );
		}
	}

	/**
	 * Writes the current fallback title to the card title field of Image Socialiser.
	 *
	 * Only if the field is empty or still holds the value HEJ Microblog wrote.
	 * A title from the text is also replaced while the sync is switched off if
	 * the post has a password: Image Socialiser shows the field in the REST API.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-rc.1 Replaces a stored title once the post has a password.
	 *
	 * @param WP_Post $post    Micro post.
	 * @param bool    $dry_run Optional. Only report what would happen.
	 * @return string One of the SYNC_* values.
	 */
	public static function sync_title( WP_Post $post, bool $dry_run = false ): string {
		if ( PostType::NAME !== $post->post_type || 'auto-draft' === $post->post_status ) {
			return self::SYNC_SKIPPED;
		}

		$current = (string) get_post_meta( $post->ID, self::TITLE_META, true );
		$ours    = (string) get_post_meta( $post->ID, self::OUR_TITLE_META, true );
		$protect = '' !== $ours && '' !== (string) $post->post_password;

		if ( ! $protect && ! self::sync_title_enabled( $post ) ) {
			return self::SYNC_SKIPPED;
		}

		$previous = self::$previous[ $post->ID ] ?? null;

		if ( '' !== trim( $current ) && $current !== $ours && $current !== $previous ) {
			return self::SYNC_OWN;
		}

		// Same sanitizing as Image Socialiser registers for the field.
		$title = sanitize_text_field( FallbackTitle::get( $post ) );

		if ( $current === $title && $ours === $title ) {
			return self::SYNC_CURRENT;
		}

		if ( $dry_run ) {
			return self::SYNC_WRITTEN;
		}

		if ( '' !== $ours ) {
			self::$previous[ $post->ID ] = $ours;
		}

		update_post_meta( $post->ID, self::TITLE_META, $title );
		update_post_meta( $post->ID, self::OUR_TITLE_META, (string) get_post_meta( $post->ID, self::TITLE_META, true ) );

		return self::SYNC_WRITTEN;
	}
}
