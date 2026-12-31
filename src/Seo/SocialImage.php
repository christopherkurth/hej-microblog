<?php
/**
 * Source of the social image of micro posts (og:image, twitter:image).
 *
 * The only place that decides where the image of a micro post comes from.
 * In this order:
 *
 * 1. An image set in the post in SEOPress (per network) always wins.
 * 2. An image chosen in the post in Image Socialiser, if available.
 * 3. Option hejmicroblog_social_image:
 *    - first_image_then_plugin (default): first image of the post, otherwise
 *      Image Socialiser, otherwise the SEOPress value.
 *    - first_image: first image of the post, otherwise the SEOPress value.
 *    - plugin: Image Socialiser for every micro post.
 *
 * Without Image Socialiser (inactive, micro posts not enabled there, or not
 * connected to SEOPress) every setting behaves like first_image.
 *
 * A post with a password never uses its images or a generated card (which may
 * show its photo or text): only "own" or "seopress", see SeoPress::filter_image().
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Seo;

use HejChris\HejMicroblog\Options;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Decides the source of the social image of a micro post.
 *
 * @since 0.5.0
 */
final class SocialImage {

	/**
	 * Network: Open Graph (og:image).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string OG = 'og';

	/**
	 * Network: Twitter / X (twitter:image).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string TWITTER = 'twitter';

	/**
	 * Source: image set in the post in SEOPress.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string OWN = 'own';

	/**
	 * Source: first image of the micro post.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string FIRST_IMAGE = 'first_image';

	/**
	 * Source: Image Socialiser.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string PLUGIN = 'plugin';

	/**
	 * Source: the value of SEOPress (its default image, if any).
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SEOPRESS = 'seopress';

	/**
	 * SEOPress meta of the image of a post, per network.
	 *
	 * @since 0.5.0
	 * @var array<string, string[]>
	 */
	private const array OWN_META = array(
		self::OG      => array( '_seopress_social_fb_img', '_seopress_social_fb_img_attachment_id' ),
		self::TWITTER => array( '_seopress_social_twitter_img', '_seopress_social_twitter_img_attachment_id' ),
	);

	/**
	 * Returns the source of the social image of a micro post.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Post $post    Micro post.
	 * @param string  $network Optional. self::OG (default) or self::TWITTER.
	 * @return string self::OWN, self::FIRST_IMAGE, self::PLUGIN or self::SEOPRESS.
	 */
	public static function source( WP_Post $post, string $network = self::OG ): string {
		$setting = Options::social_image();
		$source  = self::resolve( $post, $network, $setting );

		/**
		 * Filters the source of the social image of a micro post.
		 *
		 * @since 0.5.0
		 *
		 * @param string  $source  "own", "first_image", "plugin" or "seopress".
		 * @param WP_Post $post    Micro post.
		 * @param string  $network "og" or "twitter".
		 * @param string  $setting Value of the option hejmicroblog_social_image.
		 */
		$filtered = apply_filters( 'hejmicroblog_social_image_source', $source, $post, $network, $setting );

		return in_array( $filtered, array( self::OWN, self::FIRST_IMAGE, self::PLUGIN, self::SEOPRESS ), true ) ? $filtered : $source;
	}

	/**
	 * Whether an image is set in the post in SEOPress for a network.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $network self::OG or self::TWITTER.
	 * @return bool
	 */
	public static function has_own( WP_Post $post, string $network ): bool {
		foreach ( self::OWN_META[ $network ] ?? array() as $key ) {
			$value = trim( (string) get_post_meta( $post->ID, $key, true ) );

			if ( '' !== $value && '0' !== $value ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Applies the rules without the filter.
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Post $post    Micro post.
	 * @param string  $network Network.
	 * @param string  $setting Option hejmicroblog_social_image.
	 * @return string
	 */
	private static function resolve( WP_Post $post, string $network, string $setting ): string {
		if ( self::has_own( $post, $network ) ) {
			return self::OWN;
		}

		if ( '' !== (string) $post->post_password ) {
			return self::SEOPRESS;
		}

		$plugin = ImageSocialiser::available();

		if ( $plugin && ( Options::SOCIAL_PLUGIN === $setting || ImageSocialiser::has_override( $post ) ) ) {
			return self::PLUGIN;
		}

		if ( null !== SeoPress::social_image( $post ) ) {
			return self::FIRST_IMAGE;
		}

		return $plugin && Options::SOCIAL_FIRST_IMAGE_THEN_PLUGIN === $setting ? self::PLUGIN : self::SEOPRESS;
	}
}
