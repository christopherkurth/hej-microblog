<?php
/**
 * Holds back the federation of micro posts with unclean images or videos.
 *
 * If an image or video of a published micro post still has the location
 * status failed, pending or was never checked, ActivityPub must not send the post:
 * other servers would receive the location. activitypub_is_post_disabled
 * returns true for such a post (Scheduler\Post::triage() on
 * wp_after_insert_post, priority 33, and the transformer factory skip it).
 *
 * The removal runs on save_post (priority 5) before; a post whose images
 * and videos are clean federates normally. Videos in formats the plugin
 * cannot check (WebM, Ogg, AVI, WMV …) do not hold anything back. After "Remove location data again" the
 * post federates with the next save: ActivityPub then sends a Create (for
 * posts older than a month only if the editor sends the federation
 * setting, which the block editor does).
 *
 * Only switches "not disabled" to "disabled" for published posts: the
 * Delete of a post that becomes non-public is never blocked.
 *
 * Option hejmicroblog_hold_federation_on_gps_failure (default on). Only active
 * if ActivityPub federates micro posts; otherwise nothing is held back.
 *
 * @package hej-microblog
 * @since   0.6.0
 * @since   1.0.0-rc.1 Also videos.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Fediverse;

use HejChris\HejMicroblog\Media\AttachmentGps;
use HejChris\HejMicroblog\Media\AttachmentMeta;
use HejChris\HejMicroblog\Media\PostImages;
use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\PostType;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Federation gate.
 *
 * @since 0.6.0
 */
final class FederationGate {

	/**
	 * Registers the hooks.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'activitypub_is_post_disabled', array( self::class, 'filter_disabled' ), 10, 2 );
	}

	/**
	 * Disables ActivityPub for micro posts with unclean images.
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $disabled Whether ActivityPub skips the post.
	 * @param mixed $post     Post.
	 * @return mixed
	 */
	public static function filter_disabled( $disabled, $post ) {
		if ( true === $disabled || ! ActivityPub::handles( $post ) ) {
			return $disabled;
		}

		return self::is_held( $post ) ? true : $disabled;
	}

	/**
	 * Returns the images and videos of a micro post that are not clean yet.
	 *
	 * Supported images (JPEG, PNG, WebP, HEIC/HEIF, AVIF) and videos (MP4,
	 * MOV, M4V, 3GP) with the status failed or pending or without status
	 * (never checked).
	 *
	 * @since 0.6.0
	 * @since 1.0.0-rc.1 Also videos (PostImages::media_ids()).
	 *
	 * @param WP_Post $post Micro post.
	 * @return int[] Attachment IDs.
	 */
	public static function unclean_images( WP_Post $post ): array {
		return array_values(
			array_filter(
				PostImages::media_ids( $post ),
				static function ( int $id ): bool {
					if ( ! AttachmentGps::is_supported( $id ) ) {
						return false;
					}

					return in_array( AttachmentMeta::get_status( $id ), array( AttachmentMeta::STATUS_FAILED, AttachmentMeta::STATUS_PENDING, '' ), true );
				}
			)
		);
	}

	/**
	 * Whether the federation of a micro post is held back.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Post $post Micro post.
	 * @return bool
	 */
	public static function is_held( WP_Post $post ): bool {
		$held = PostType::NAME === $post->post_type
			&& ActivityPub::supports_micro()
			&& 'publish' === $post->post_status
			&& Options::hold_federation()
			&& array() !== self::unclean_images( $post );

		/**
		 * Filters whether the federation of a micro post is held back.
		 *
		 * @since 0.6.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool    $held Default: ActivityPub federates micro posts, the option is on and an image or video still has location data or was not checked.
		 * @param WP_Post $post Micro post.
		 */
		return (bool) apply_filters( 'hejmicroblog_hold_federation', $held, $post );
	}
}
