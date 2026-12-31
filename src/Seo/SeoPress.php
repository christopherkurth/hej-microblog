<?php
/**
 * SEOPress integration for micro posts.
 *
 * The filters are always registered; they only run when SEOPress calls them.
 * Checked against SEOPress 10.4:
 *
 * - seopress_titles_noindex_bypass: the indexing of micro posts and the
 *   microblog archives (Robots) replaces the SEOPress setting of the post
 *   type. "noindex" from SEOPress still wins for password protected posts,
 *   the global "noindex" (Titles & Metas → Advanced), paginated archives with
 *   "noindex on paged archives" and the checkbox "noindex" of the post.
 * - seopress_titles_template_variables_array / _replace_array: an empty
 *   %%post_title%% / %%title%% becomes the fallback title, an empty
 *   %%post_excerpt%% / %%excerpt%% the generated description.
 * - seopress_titles_title: if the title is still empty or only the site name,
 *   "<fallback title> <separator> <site name>" (also used for og:title, which
 *   SEOPress leaves out for posts without a title otherwise). A title set in
 *   the post (_seopress_titles_title) always wins.
 * - seopress_titles_desc: if empty and the post has no description of its
 *   own (_seopress_titles_desc), the generated description.
 * - seopress_social_og_thumb / seopress_social_twitter_card_thumb: the
 *   source comes from SocialImage::source() (option hejmicroblog_social_image).
 *   The value SEOPress passes in is captured at the lowest priority, the
 *   decision runs at the highest one, so other filters in between (Image
 *   Socialiser uses 10) cannot change the result: "first_image" returns the
 *   first image of the micro post with dimensions and alt text, "own"
 *   (image set in the post in SEOPress) returns the captured SEOPress value,
 *   "plugin" and "seopress" keep the current value (Image Socialiser only
 *   changes it when SocialImage allows it, see ImageSocialiser). Each call
 *   returns exactly one tag block, so og:image and twitter:image appear once.
 *
 * Open Graph and Twitter titles and descriptions use the SEOPress title and
 * description and therefore follow them.
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Seo;

defined( 'ABSPATH' ) || exit;

use HejChris\HejMicroblog\FallbackTitle;
use HejChris\HejMicroblog\Formats;
use HejChris\HejMicroblog\Media\PostImages;
use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\PostType;
use WP_Post;

/**
 * Passes robots, titles, descriptions and images of micro posts to SEOPress.
 *
 * @since 0.5.0
 */
final class SeoPress {

	/**
	 * Option of SEOPress "Titles & Metas".
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string TITLES_OPTION = 'seopress_titles_option_name';

	/**
	 * Option of SEOPress "XML / HTML Sitemap".
	 *
	 * @since 0.5.0
	 * @var string
	 */
	public const string SITEMAP_OPTION = 'seopress_xml_sitemap_option_name';

	/**
	 * Template variables that hold the post title.
	 *
	 * @since 0.5.0
	 * @var string[]
	 */
	private const array TITLE_VARIABLES = array( '%%post_title%%', '%%title%%' );

	/**
	 * Template variables that hold the excerpt.
	 *
	 * @since 0.5.0
	 * @var string[]
	 */
	private const array EXCERPT_VARIABLES = array( '%%post_excerpt%%', '%%excerpt%%' );

	/**
	 * Template variables of the last call of SEOPress (same order as the replacements).
	 *
	 * @since 0.5.0
	 * @var array<int, mixed>
	 */
	private static array $variables = array();

	/**
	 * Image values as SEOPress passed them in, per network (until the decision).
	 *
	 * @since 0.5.0
	 * @var array<string, mixed>
	 */
	private static array $incoming = array();

	/**
	 * Registers the hooks.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'seopress_titles_noindex_bypass', array( self::class, 'filter_noindex' ), 20 );
		add_filter( 'seopress_titles_template_variables_array', array( self::class, 'capture_variables' ), 99 );
		add_filter( 'seopress_titles_template_replace_array', array( self::class, 'filter_replacements' ), 20 );
		add_filter( 'seopress_titles_title', array( self::class, 'filter_title' ), 20, 2 );
		add_filter( 'seopress_titles_desc', array( self::class, 'filter_description' ), 20, 2 );
		add_filter( 'seopress_social_og_thumb', array( self::class, 'capture_og_image' ), PHP_INT_MIN );
		add_filter( 'seopress_social_twitter_card_thumb', array( self::class, 'capture_twitter_image' ), PHP_INT_MIN );
		add_filter( 'seopress_social_og_thumb', array( self::class, 'filter_og_image' ), PHP_INT_MAX );
		add_filter( 'seopress_social_twitter_card_thumb', array( self::class, 'filter_twitter_image' ), PHP_INT_MAX );
	}

	/**
	 * Passes the indexing of micro posts and archives to SEOPress.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $noindex 'noindex' (any non-empty value) or ''.
	 * @return mixed
	 */
	public static function filter_noindex( $noindex ) {
		$ours = Robots::noindex_for_request();

		if ( null === $ours ) {
			return $noindex;
		}

		if ( self::forces_noindex() ) {
			return '' !== (string) $noindex ? $noindex : 'noindex';
		}

		return $ours ? 'noindex' : '';
	}

	/**
	 * Whether SEOPress settings force noindex regardless of the micro post settings.
	 *
	 * Password protected posts, the global "noindex" and paginated archives
	 * with "noindex on paged archives". The checkbox of the post is part of
	 * Robots::is_indexable().
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public static function forces_noindex(): bool {
		$titles = self::titles_option();

		if ( is_singular() && post_password_required() ) {
			return true;
		}

		if ( ! empty( $titles['seopress_titles_noindex'] ) ) {
			return true;
		}

		return is_paged() && ! empty( $titles['seopress_titles_paged_noindex'] );
	}

	/**
	 * Whether the SEOPress checkbox "noindex" is set in a post (only with SEOPress).
	 *
	 * @since 0.5.0
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function post_noindex( WP_Post $post ): bool {
		return Integration::seopress_active() && 'yes' === get_post_meta( $post->ID, '_seopress_robots_index', true );
	}

	/**
	 * Remembers the template variables of SEOPress.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $variables Template variables.
	 * @return mixed
	 */
	public static function capture_variables( $variables ) {
		self::$variables = is_array( $variables ) ? array_values( $variables ) : array();

		return $variables;
	}

	/**
	 * Fills empty title and excerpt variables of micro posts.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $replacements Values in the order of the variables.
	 * @return mixed
	 */
	public static function filter_replacements( $replacements ) {
		$post = self::current_post();

		if ( null === $post || ! is_array( $replacements ) || array_values( $replacements ) !== $replacements ) {
			return $replacements;
		}

		foreach ( self::$variables as $index => $variable ) {
			if ( ! array_key_exists( $index, $replacements ) || ! is_string( $variable ) || '' !== trim( wp_strip_all_tags( (string) $replacements[ $index ] ) ) ) {
				continue;
			}

			if ( in_array( $variable, self::TITLE_VARIABLES, true ) ) {
				$replacements[ $index ] = esc_attr( FallbackTitle::get( $post ) );
			} elseif ( in_array( $variable, self::EXCERPT_VARIABLES, true ) ) {
				$replacements[ $index ] = esc_attr( Description::for_post( $post ) );
			}
		}

		return $replacements;
	}

	/**
	 * Uses the fallback title if SEOPress would render no title or only the site name.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $title   Title.
	 * @param mixed $context Optional. Context of the SEOPress services (with "post").
	 * @return mixed
	 */
	public static function filter_title( $title, $context = null ) {
		$post = self::current_post( $context );

		if ( null === $post || ! is_string( $title ) || '' !== trim( (string) get_post_meta( $post->ID, '_seopress_titles_title', true ) ) ) {
			return $title;
		}

		if ( ! self::only_site_name( $title ) ) {
			return $title;
		}

		$site = (string) get_bloginfo( 'name' );

		return esc_attr( FallbackTitle::get( $post ) . ( '' !== trim( $site ) ? ' ' . self::separator() . ' ' . $site : '' ) );
	}

	/**
	 * Uses the generated description if SEOPress would render none.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $description Description.
	 * @param mixed $context     Optional. Context of the SEOPress services (with "post").
	 * @return mixed
	 */
	public static function filter_description( $description, $context = null ) {
		$post = self::current_post( $context );

		if ( null === $post || ( null !== $description && ! is_string( $description ) ) || '' !== trim( (string) get_post_meta( $post->ID, '_seopress_titles_desc', true ) ) ) {
			return $description;
		}

		if ( '' !== trim( wp_strip_all_tags( (string) $description ) ) ) {
			return $description;
		}

		$generated = Description::for_post( $post );

		return '' !== $generated ? esc_attr( $generated ) : $description;
	}

	/**
	 * Remembers the og:image value of SEOPress (lowest priority).
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $value Meta tags or URL.
	 * @return mixed Unchanged.
	 */
	public static function capture_og_image( $value ) {
		self::$incoming[ SocialImage::OG ] = $value;

		return $value;
	}

	/**
	 * Remembers the twitter:image value of SEOPress (lowest priority).
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $value Meta tag or URL.
	 * @return mixed Unchanged.
	 */
	public static function capture_twitter_image( $value ) {
		self::$incoming[ SocialImage::TWITTER ] = $value;

		return $value;
	}

	/**
	 * Sets og:image of micro posts according to SocialImage (highest priority).
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $value Meta tags (legacy output) or image URL (SEOPress services,
	 *                     which read the URL back from the first content="…").
	 * @return mixed
	 */
	public static function filter_og_image( $value ) {
		return self::filter_image( $value, SocialImage::OG );
	}

	/**
	 * Sets twitter:image of micro posts according to SocialImage (highest priority).
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $value Meta tag (legacy output) or image URL (SEOPress services).
	 * @return mixed
	 */
	public static function filter_twitter_image( $value ) {
		return self::filter_image( $value, SocialImage::TWITTER );
	}

	/**
	 * Returns the image used for social networks: the first image of the micro post.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-rc.1 Null for posts with a password.
	 *
	 * @param WP_Post $post Micro post.
	 * @return array{id: int, url: string, width: int, height: int, alt: string}|null
	 */
	public static function social_image( WP_Post $post ): ?array {
		if ( '' !== (string) $post->post_password ) {
			return null;
		}

		foreach ( PostImages::ids( $post ) as $attachment_id ) {
			if ( ! wp_attachment_is_image( $attachment_id ) ) {
				continue;
			}

			$size = apply_filters( 'seopress_social_image_size', 'full' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook of SEOPress, same size as SEOPress uses.
			$src  = wp_get_attachment_image_src( $attachment_id, is_string( $size ) || is_array( $size ) ? $size : 'full' );

			if ( ! is_array( $src ) || ! isset( $src[0] ) || '' === (string) $src[0] ) {
				continue;
			}

			return array(
				'id'     => $attachment_id,
				'url'    => (string) $src[0],
				'width'  => (int) ( $src[1] ?? 0 ),
				'height' => (int) ( $src[2] ?? 0 ),
				'alt'    => trim( wp_strip_all_tags( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) ),
			);
		}

		return null;
	}

	/**
	 * Returns the meta tags of a social image.
	 *
	 * @since 0.5.0
	 *
	 * @param array{id: int, url: string, width: int, height: int, alt: string} $image   Image.
	 * @param string                                                            $network 'og' or 'twitter'.
	 * @return string
	 */
	public static function image_tags( array $image, string $network ): string {
		if ( 'twitter' === $network ) {
			$html = '<meta name="twitter:image" content="' . esc_url( $image['url'] ) . '">' . "\n";

			if ( '' !== $image['alt'] ) {
				$html .= '<meta name="twitter:image:alt" content="' . esc_attr( $image['alt'] ) . '">' . "\n";
			}

			return $html;
		}

		$html = '<meta property="og:image" content="' . esc_url( $image['url'] ) . '">' . "\n";

		if ( is_ssl() ) {
			$html .= '<meta property="og:image:secure_url" content="' . esc_url( $image['url'] ) . '">' . "\n";
		}

		if ( $image['width'] > 0 && $image['height'] > 0 ) {
			$html .= '<meta property="og:image:width" content="' . esc_attr( (string) $image['width'] ) . '">' . "\n";
			$html .= '<meta property="og:image:height" content="' . esc_attr( (string) $image['height'] ) . '">' . "\n";
		}

		if ( '' !== $image['alt'] ) {
			$html .= '<meta property="og:image:alt" content="' . esc_attr( $image['alt'] ) . '">' . "\n";
		}

		return $html;
	}

	/**
	 * Returns notices where SEOPress settings contradict the indexing of micro posts.
	 *
	 * Reads the settings of SEOPress (Titles & Metas, XML sitemap); empty
	 * without SEOPress.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-rc.1 The robots notices only if SEOPress outputs the robots tag.
	 *
	 * @return string[] Plain text notices.
	 */
	public static function conflicts(): array {
		if ( ! Integration::seopress_active() ) {
			return array();
		}

		// Without "Titles & Metas", SEOPress outputs no robots tag and nothing is replaced there.
		$robots_tag = Integration::SEOPRESS === Integration::mode();

		$titles   = self::titles_option();
		$robots   = Options::robots();
		$formats  = array_merge( array( PostData::STANDARD ), Formats::available() );
		$any      = array_filter( $formats, static fn( string $format ): bool => Options::INDEX === ( $robots[ $format ] ?? Options::NOINDEX ) );
		$notices  = array();
		$single   = $titles['seopress_titles_single_titles'][ PostType::NAME ]['noindex'] ?? '';
		$archive  = $titles['seopress_titles_archive_titles'][ PostType::NAME ]['noindex'] ?? '';
		$sitemap  = get_option( self::SITEMAP_OPTION );
		$included = is_array( $sitemap ) ? (string) ( $sitemap['seopress_xml_sitemap_post_types_list'][ PostType::NAME ]['include'] ?? '' ) : '';

		if ( $robots_tag && ! empty( $titles['seopress_titles_noindex'] ) ) {
			$notices[] = __( 'SEOPress sets the whole site to noindex (Titles & Metas → Advanced). This wins over the settings below.', 'hej-microblog' );
		}

		if ( $robots_tag && ! empty( $single ) && array() !== $any ) {
			$notices[] = __( 'SEOPress sets micro posts to noindex (Titles & Metas → Post Types). HEJ Microblog replaces this setting with the defaults below.', 'hej-microblog' );
		} elseif ( $robots_tag && empty( $single ) && array() === $any ) {
			$notices[] = __( 'SEOPress allows micro posts to be indexed (Titles & Metas → Post Types), but every format below is set to noindex. HEJ Microblog replaces the SEOPress setting.', 'hej-microblog' );
		}

		if ( $robots_tag && ! empty( $archive ) && Options::INDEX === Options::robots_archive() ) {
			$notices[] = __( 'SEOPress sets the archive of micro posts to noindex (Titles & Metas → Archives). HEJ Microblog replaces this setting with the setting below.', 'hej-microblog' );
		}

		if ( Integration::seopress_feature( 'xml-sitemap' ) && array() !== $any && '1' !== $included ) {
			$notices[] = __( 'Micro posts are not included in the SEOPress XML sitemap (XML / HTML Sitemap → Post Types), although some formats may be indexed.', 'hej-microblog' );
		}

		return $notices;
	}

	/**
	 * Returns the separator of SEOPress titles.
	 *
	 * @since 0.5.0
	 *
	 * @return string
	 */
	private static function separator(): string {
		$separator = self::titles_option()['seopress_titles_sep'] ?? '';

		return is_string( $separator ) && '' !== trim( $separator ) ? $separator : '-';
	}

	/**
	 * Whether a title is empty or only consists of the site name, tagline and separators.
	 *
	 * @since 0.5.0
	 *
	 * @param string $title Title (may be escaped).
	 * @return bool
	 */
	private static function only_site_name( string $title ): bool {
		$rest = html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		foreach ( array( get_bloginfo( 'name' ), get_bloginfo( 'description' ) ) as $part ) {
			$part = html_entity_decode( (string) $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			if ( '' !== trim( $part ) ) {
				$rest = str_replace( $part, '', $rest );
			}
		}

		return '' === (string) preg_replace( '/[\p{P}\p{S}\p{Z}\s]+/u', '', $rest );
	}

	/**
	 * Sets the social image of a micro post according to SocialImage::source().
	 *
	 * With a password only the value of SEOPress itself counts: cards generated
	 * by other plugins may show the photo or the text of the post. SEOPress uses
	 * the featured image also for posts with a password, so its value is dropped
	 * if it is an image of the post.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-rc.1 No image of the post if it has a password.
	 *
	 * @param mixed  $value   Meta tags or URL after all other filters.
	 * @param string $network SocialImage::OG or SocialImage::TWITTER.
	 * @return mixed
	 */
	private static function filter_image( $value, string $network ) {
		$original = array_key_exists( $network, self::$incoming ) ? self::$incoming[ $network ] : $value;
		unset( self::$incoming[ $network ] );

		$post = self::current_post();

		if ( null === $post || ( null !== $value && ! is_string( $value ) ) ) {
			return $value;
		}

		// The stored password, not the cookie: the tags end up in caches and on social networks.
		if ( '' !== (string) $post->post_password ) {
			return is_string( $original ) && self::shows_image_of( $post, $original ) ? '' : $original;
		}

		switch ( SocialImage::source( $post, $network ) ) {
			case SocialImage::OWN:
				// The image set in the post in SEOPress always wins.
				return $original;
			case SocialImage::FIRST_IMAGE:
				$image = self::social_image( $post );

				// The SEOPress services pass the URL and read it back from content="…".
				return null !== $image ? self::image_tags( $image, $network ) : $original;
			default:
				return $value;
		}
	}

	/**
	 * Whether meta tags or a URL name a file of an image of the post.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param WP_Post $post  Micro post.
	 * @param string  $value Meta tags or URL.
	 * @return bool
	 */
	private static function shows_image_of( WP_Post $post, string $value ): bool {
		foreach ( PostImages::ids( $post ) as $attachment_id ) {
			$url = wp_get_attachment_url( $attachment_id );

			if ( ! is_string( $url ) || '' === $url ) {
				continue;
			}

			$metadata = wp_get_attachment_metadata( $attachment_id );
			$metadata = is_array( $metadata ) ? $metadata : array();
			$files    = array( $url, $metadata['original_image'] ?? '' );

			foreach ( (array) ( $metadata['sizes'] ?? array() ) as $size ) {
				$files[] = is_array( $size ) ? ( $size['file'] ?? '' ) : '';
			}

			// The path without the host: a CDN may serve the same files from another one.
			$folder = dirname( (string) wp_parse_url( $url, PHP_URL_PATH ) );

			foreach ( $files as $file ) {
				if ( is_string( $file ) && '' !== $file && str_contains( $value, $folder . '/' . wp_basename( $file ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Returns the micro post SEOPress renders tags for.
	 *
	 * @since 0.5.0
	 *
	 * @param mixed $context Optional. Context of the SEOPress services.
	 * @return WP_Post|null
	 */
	private static function current_post( $context = null ): ?WP_Post {
		if ( is_array( $context ) && isset( $context['post'] ) && $context['post'] instanceof WP_Post ) {
			return PostType::NAME === $context['post']->post_type ? $context['post'] : null;
		}

		if ( ! is_singular( PostType::NAME ) ) {
			return null;
		}

		$post = get_queried_object();

		return $post instanceof WP_Post && PostType::NAME === $post->post_type ? $post : null;
	}

	/**
	 * Returns the option "Titles & Metas" of SEOPress.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string, mixed>
	 */
	private static function titles_option(): array {
		$option = get_option( self::TITLES_OPTION );

		return is_array( $option ) ? $option : array();
	}
}
