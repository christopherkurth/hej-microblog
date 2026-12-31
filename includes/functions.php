<?php
/**
 * Public functions of HEJ Microblog.
 *
 * Small, stable entry points for themes and integrations (e.g. SEO plugins
 * or Bricks echo tags). They delegate to the classes in src/.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   0.2.0 Added hejmicroblog_show_exif().
 * @since   0.3.0 Added hejmicroblog_get_attachment_gps() and hejmicroblog_get_gps_status().
 * @since   0.4.0 Added hejmicroblog_get_format(), hejmicroblog_get_format_url(), hejmicroblog_get_camera_data(), hejmicroblog_get_location() and hejmicroblog_show_details().
 * @since   0.5.0 Added hejmicroblog_is_indexable().
 * @since   0.6.0 Added hejmicroblog_get_comments_url(), hejmicroblog_get_comments_label() and hejmicroblog_is_federation_held().
 * @since   1.0.0-rc.1 Renamed every function to the prefix hejmicroblog_, without aliases (old names in CHANGELOG.md).
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Returns the display title of a micro post.
 *
 * The stored post title stays empty: this is the first words of the content,
 * otherwise "Micro post from {date}, {time}". Filterable with hejmicroblog_fallback_title.
 *
 * @since 0.1.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Default the current post.
 * @return string Plain text title, empty if the post does not exist.
 */
function hejmicroblog_get_fallback_title( $post = null ): string {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post ) {
		return '';
	}

	return \HejChris\HejMicroblog\FallbackTitle::get( $post );
}

/**
 * Returns the URL base of the microblog (option hejmicroblog_slug).
 *
 * @since 0.1.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @return string Slug, e.g. "micro".
 */
function hejmicroblog_get_slug(): string {
	return \HejChris\HejMicroblog\Options::get_slug();
}

/**
 * Whether the camera data (EXIF) of a micro post is shown.
 *
 * Resolves the meta _hejmicroblog_show_exif ("show", "hide") against the option
 * hejmicroblog_show_exif (Settings → Microblog → General → Display). Filterable with
 * hejmicroblog_show_exif.
 *
 * @since 0.2.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Default the current post.
 * @return bool False if the post does not exist or is no micro post.
 */
function hejmicroblog_show_exif( $post = null ): bool {
	$post = get_post( $post );

	if ( ! $post instanceof WP_Post || \HejChris\HejMicroblog\PostType::NAME !== $post->post_type ) {
		return false;
	}

	return \HejChris\HejMicroblog\Display::show_exif( $post );
}

/**
 * Returns the stored location data of an image or video (for location integrations).
 *
 * The data is read from the uploaded file before the plugin removes it from
 * all files, and is stored privately (meta _hejmicroblog_gps, not in the REST
 * API). Never output it without the author's decision.
 *
 * Keys (each optional): latitude, longitude (decimal degrees), altitude
 * (meters), direction (degrees), direction_ref ("T" true north, "M"
 * magnetic), timestamp (GPS time, ISO 8601 UTC), place (city, region,
 * country, country_code, sublocation), sources (exif, xmp, iptc, quicktime),
 * read_at. Filterable with hejmicroblog_attachment_gps.
 *
 * @since 0.3.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 * @since 1.0.0-rc.1 Also videos (source quicktime).
 *
 * @param int $attachment_id Attachment ID.
 * @return array<string, mixed>|null Null if the attachment has no stored location data.
 */
function hejmicroblog_get_attachment_gps( int $attachment_id ): ?array {
	$location = \HejChris\HejMicroblog\Media\AttachmentMeta::get_location( $attachment_id );

	/**
	 * Filters the stored location data of an image or video.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
	 *
	 * @param array<string, mixed>|null $location      Location data, null if none.
	 * @param int                       $attachment_id Attachment ID.
	 */
	$location = apply_filters( 'hejmicroblog_attachment_gps', $location, $attachment_id );

	return is_array( $location ) ? $location : null;
}

/**
 * Returns the status of the location data removal of an image or video.
 *
 * @since 0.3.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int $attachment_id Attachment ID.
 * @return string none, pending, removed, failed or '' (never checked).
 */
function hejmicroblog_get_gps_status( int $attachment_id ): string {
	return \HejChris\HejMicroblog\Media\AttachmentMeta::get_status( $attachment_id );
}

/**
 * Returns the post format of a micro post.
 *
 * @since 0.4.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Default the current post.
 * @return string Format slug, "standard" if the post has no format, '' if it is no micro post.
 */
function hejmicroblog_get_format( $post = null ): string {
	$post = \HejChris\HejMicroblog\Output\PostData::micro_post( $post );

	return null === $post ? '' : \HejChris\HejMicroblog\Output\PostData::format( $post );
}

/**
 * Returns the URL of a format archive, e.g. /micro/image/.
 *
 * @since 0.4.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param string $format Format slug.
 * @return string URL (not escaped), '' for "standard" or unknown formats.
 */
function hejmicroblog_get_format_url( string $format ): string {
	return \HejChris\HejMicroblog\Output\PostData::format_url( $format );
}

/**
 * Returns the formatted camera data of an image, e.g. "Fujifilm X100VI · 23 mm · f/2.8 · 1/250 s · ISO 400".
 *
 * With a micro post, only if its camera data is shown (hejmicroblog_show_exif()).
 * Filterable with hejmicroblog_camera_data_parts and hejmicroblog_camera_data_separator.
 *
 * @since 0.4.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int              $attachment_id Attachment ID.
 * @param int|WP_Post|null $post          Optional. Micro post the image is shown in; null to skip the display check.
 * @return string Plain text (not escaped), '' if there is none or it is hidden.
 */
function hejmicroblog_get_camera_data( int $attachment_id, $post = null ): string {
	if ( null === $post ) {
		return \HejChris\HejMicroblog\Output\CameraData::line( $attachment_id );
	}

	$post = \HejChris\HejMicroblog\Output\PostData::micro_post( $post );

	return null === $post ? '' : \HejChris\HejMicroblog\Output\PostData::image_camera( $post, $attachment_id );
}

/**
 * Returns the public location of a micro post (Geodata fields, only if geo_public is true).
 *
 * @since 0.4.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Default the current post.
 * @return array{address: string, latitude: float|null, longitude: float|null, text: string}|null
 *         Null if it is not public, empty or no micro post. Values are not escaped.
 */
function hejmicroblog_get_location( $post = null ): ?array {
	$post = \HejChris\HejMicroblog\Output\PostData::micro_post( $post );

	return null === $post ? null : \HejChris\HejMicroblog\Output\PostData::location( $post );
}

/**
 * Whether the details (camera data, location) of a micro post are shown here.
 *
 * Always on the page of the micro post itself, in lists (archives, query
 * loops, other pages) only with the option hejmicroblog_details_in_lists.
 * Filterable with hejmicroblog_show_details. The data functions
 * hejmicroblog_get_camera_data() and hejmicroblog_get_location() do not check it.
 *
 * @since 0.4.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Default the current post.
 * @return bool False for anything but a micro post.
 */
function hejmicroblog_show_details( $post = null ): bool {
	$post = \HejChris\HejMicroblog\Output\PostData::micro_post( $post );

	return null !== $post && \HejChris\HejMicroblog\Display::show_details( $post );
}

/**
 * Whether search engines may index a micro post.
 *
 * The post meta _hejmicroblog_robots wins, otherwise the default of the post
 * format (Settings → Microblog → Search engines). With SEOPress, its
 * checkbox "noindex" of the post applies as well. Filterable with
 * hejmicroblog_indexable.
 *
 * @since 0.5.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Default the current post.
 * @return bool False for anything but a published micro post without a password.
 */
function hejmicroblog_is_indexable( $post = null ): bool {
	$post = \HejChris\HejMicroblog\Output\PostData::micro_post( $post );

	return null !== $post && \HejChris\HejMicroblog\Seo\Robots::is_indexable( $post );
}

/**
 * Returns the link to the comments of a micro post.
 *
 * The permalink with #comments, or #respond (the comment form) while the
 * post has no comments.
 *
 * @since 0.6.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Default the current post.
 * @return string URL (not escaped), '' for anything but a micro post or if comments are closed and there are none.
 */
function hejmicroblog_get_comments_url( $post = null ): string {
	$post = \HejChris\HejMicroblog\Output\PostData::micro_post( $post );

	return null === $post ? '' : \HejChris\HejMicroblog\Output\PostData::comments_url( $post );
}

/**
 * Returns the label of the comments link of a micro post.
 *
 * "Write a comment" without comments, otherwise "1 comment" or "3 comments".
 * Filterable with hejmicroblog_comments_label.
 *
 * @since 0.6.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Default the current post.
 * @return string Plain text, '' for anything but a micro post or if comments are closed and there are none.
 */
function hejmicroblog_get_comments_label( $post = null ): string {
	$post = \HejChris\HejMicroblog\Output\PostData::micro_post( $post );

	return null === $post ? '' : \HejChris\HejMicroblog\Output\PostData::comments_label( $post );
}

/**
 * Whether the federation (ActivityPub) of a micro post is held back.
 *
 * True while ActivityPub federates micro posts, an image or video of the
 * published post still has location data or was not checked, and the option
 * hejmicroblog_hold_federation_on_gps_failure is on. Always false without
 * ActivityPub. Filterable with hejmicroblog_hold_federation.
 *
 * @since 0.6.0
 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
 *
 * @param int|WP_Post|null $post Optional. Post ID or object. Default the current post.
 * @return bool False for anything but a micro post.
 */
function hejmicroblog_is_federation_held( $post = null ): bool {
	$post = \HejChris\HejMicroblog\Output\PostData::micro_post( $post );

	return null !== $post && \HejChris\HejMicroblog\Fediverse\FederationGate::is_held( $post );
}
