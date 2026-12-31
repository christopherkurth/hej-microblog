<?php
/**
 * Turns galleries of micro posts into an accessible slider.
 *
 * The rendered core/gallery keeps its outer <figure> (alignment, spacing and
 * classes of block supports and Bricks stay; the gallery and layout classes of
 * core are replaced by hej-microblog-slider), becomes a labelled region with
 * aria-roledescription "carousel" and gets a scroll-snap track with one
 * slide (group "2 of 5") per image. Captions of the images, the gallery
 * caption, srcset/sizes and lightbox links stay. Controls (previous/next,
 * dots, counter, live status) are rendered hidden and shown by
 * assets/js/slider.js; without JavaScript the track scrolls and snaps.
 *
 * The aspect ratio comes from the first image (attachment metadata, then the
 * width/height attributes, fallback 4 / 3) as the inline custom property
 * --hej-microblog-slider-aspect-ratio.
 *
 * In syndication contexts (feeds) the gallery becomes a plain sequence of
 * images with their captions instead (FeedContent::gallery()).
 *
 * Icons: chevron-left and chevron-right from Tabler Icons (MIT), see
 * assets/icons/NOTICE.md.
 *
 * @package hej-microblog
 * @since   0.4.0
 * @since   0.5.0 Plain sequence of images in feeds.
 * @since   0.6.0 Leaves out the attachments of federated content.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Output;

use HejChris\HejMicroblog\Display;
use HejChris\HejMicroblog\Fediverse\Attachments;
use HejChris\HejMicroblog\Feed\FeedContent;
use WP_HTML_Tag_Processor;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Gallery slider.
 *
 * @since 0.4.0
 */
final class GallerySlider {

	/**
	 * Aspect ratio if the first image has no dimensions.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	public const string FALLBACK_RATIO = '4 / 3';

	/**
	 * Most images that get a dot; more only show the counter.
	 *
	 * @since 0.4.0
	 * @var int
	 */
	public const int MAX_DOTS = 10;

	/**
	 * Gallery and layout classes of core whose styles would lay out the slides
	 * as a grid (also the legacy rules of .wp-block-gallery:not(.has-nested-images)
	 * with margin: 0).
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string GRID_CLASSES = '/^(wp-block-gallery|has-nested-images|is-cropped|columns-(default|\d+)|is-layout-[a-z]+|wp-block-gallery-is-layout-[a-z]+)$/';

	/**
	 * Tabler icon chevron-left (MIT), unchanged apart from the attributes.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string ICON_PREV = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 6l-6 6l6 6"/></svg>';

	/**
	 * Tabler icon chevron-right (MIT), unchanged apart from the attributes.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string ICON_NEXT = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 6l6 6l-6 6"/></svg>';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'render_block_core/gallery', array( self::class, 'filter_gallery' ), ContentFilters::PRIORITY, 3 );
	}

	/**
	 * Renders a gallery of a micro post as a slider.
	 *
	 * @since 0.4.0
	 * @since 0.5.0 Plain sequence of images in syndication contexts.
	 * @since 0.6.0 Leaves out the attachments of federated content.
	 *
	 * @param mixed $content  Rendered block.
	 * @param mixed $block    Parsed block.
	 * @param mixed $instance Block instance.
	 * @return mixed
	 */
	public static function filter_gallery( $content, $block, $instance = null ) {
		if ( ! is_string( $content ) || '' === $content || ! is_array( $block ) ) {
			return $content;
		}

		$post = RenderContext::micro_post( $instance );

		if ( null === $post ) {
			return $content;
		}

		if ( Display::is_syndication( Display::details_context( $post ) ) ) {
			return FeedContent::gallery( $content, Attachments::dedupe_now( $post ) ? Attachments::ids( $post ) : array() );
		}

		/**
		 * Filters whether a gallery of a micro post becomes a slider.
		 *
		 * @since 0.4.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool                 $slider Default true.
		 * @param WP_Post              $post   Micro post.
		 * @param array<string, mixed> $block  Parsed core/gallery block.
		 */
		if ( ! apply_filters( 'hejmicroblog_gallery_slider', true, $post, $block ) ) {
			return $content;
		}

		$html = self::build( $content, $post, $block );

		if ( null === $html ) {
			return $content;
		}

		FrontendAssets::enqueue_slider();

		return $html;
	}

	/**
	 * Builds the slider markup.
	 *
	 * @since 0.4.0
	 *
	 * @param string               $content Rendered gallery.
	 * @param WP_Post              $post    Micro post.
	 * @param array<string, mixed> $block   Parsed block.
	 * @return string|null Null if the markup is not a gallery with at least two images.
	 */
	public static function build( string $content, WP_Post $post, array $block ): ?string {
		if ( ! preg_match( '#^\s*(<figure\b[^>]*>)(.*)</figure>\s*$#is', $content, $parts ) ) {
			return null;
		}

		$opening = $parts[1];
		$inner   = $parts[2];
		$caption = '';

		if ( preg_match( '#(<figcaption\b[^>]*\bblocks-gallery-caption\b[^>]*>.*?</figcaption>)\s*$#is', $inner, $match, PREG_OFFSET_CAPTURE ) ) {
			$caption = $match[1][0];
			$inner   = substr( $inner, 0, (int) $match[0][1] );
		}

		$count = self::count_slides( $inner );

		if ( $count < 2 ) {
			return null;
		}

		$slides = self::mark_slides( $inner, $count );
		$ratio  = self::aspect_ratio( $post, $block, $slides );

		$opening = self::mark_region( $opening, $count, $ratio, PostData::format( $post ) );

		if ( null === $opening ) {
			return null;
		}

		return $opening
			. '<div class="hej-microblog-slider__track" tabindex="0">' . $slides . '</div>'
			. $caption
			. self::controls( $count )
			. '</figure>';
	}

	/**
	 * Returns the aspect ratio of the slider.
	 *
	 * @since 0.4.0
	 *
	 * @param WP_Post              $post   Micro post.
	 * @param array<string, mixed> $block  Parsed block.
	 * @param string               $slides Markup of the slides.
	 * @return string E.g. "3 / 2", '' for none (no inline value).
	 */
	public static function aspect_ratio( WP_Post $post, array $block, string $slides ): string {
		list( $width, $height ) = self::first_image_size( $block, $slides );

		$ratio = $width > 0 && $height > 0 ? self::reduce( $width, $height ) : self::FALLBACK_RATIO;

		/**
		 * Filters the aspect ratio of a gallery slider.
		 *
		 * Default: the ratio of the first image, otherwise 4 / 3. Set as the
		 * inline custom property --hej-microblog-slider-aspect-ratio on the
		 * slider; return '' to leave it to the stylesheet.
		 *
		 * @since 0.4.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param string               $ratio CSS ratio, e.g. "3 / 2".
		 * @param WP_Post              $post  Micro post.
		 * @param array<string, mixed> $block Parsed core/gallery block.
		 */
		$ratio = apply_filters( 'hejmicroblog_gallery_slider_aspect_ratio', $ratio, $post, $block );

		if ( ! is_string( $ratio ) ) {
			return self::FALLBACK_RATIO;
		}

		$ratio = trim( $ratio );

		// Only plain ratios: "3 / 2", "1.5", "auto".
		return preg_match( '#^(auto|\d+(\.\d+)?(\s*/\s*\d+(\.\d+)?)?)$#', $ratio ) ? $ratio : '';
	}

	/**
	 * Counts the image figures of the gallery.
	 *
	 * @since 0.4.0
	 *
	 * @param string $inner Inner markup of the gallery.
	 * @return int
	 */
	private static function count_slides( string $inner ): int {
		$processor = new WP_HTML_Tag_Processor( $inner );
		$count     = 0;

		while ( $processor->next_tag(
			array(
				'tag_name'   => 'figure',
				'class_name' => 'wp-block-image',
			)
		) ) {
			++$count;
		}

		return $count;
	}

	/**
	 * Marks the image figures as slides and sets the loading of the images.
	 *
	 * @since 0.4.0
	 *
	 * @param string $inner Inner markup of the gallery.
	 * @param int    $count Number of slides.
	 * @return string
	 */
	private static function mark_slides( string $inner, int $count ): string {
		$processor = new WP_HTML_Tag_Processor( $inner );
		$index     = 0;

		while ( $processor->next_tag(
			array(
				'tag_name'   => 'figure',
				'class_name' => 'wp-block-image',
			)
		) ) {
			++$index;
			$processor->add_class( 'hej-microblog-slider__slide' );
			$processor->set_attribute( 'role', 'group' );
			$processor->set_attribute( 'aria-roledescription', _x( 'slide', 'aria-roledescription of a slider image', 'hej-microblog' ) );
			/* translators: 1: number of the image, 2: number of images. */
			$processor->set_attribute( 'aria-label', sprintf( __( '%1$d of %2$d', 'hej-microblog' ), $index, $count ) );
		}

		$processor = new WP_HTML_Tag_Processor( $processor->get_updated_html() );
		$first     = true;

		while ( $processor->next_tag( 'img' ) ) {
			$processor->set_attribute( 'loading', $first ? 'eager' : 'lazy' );
			if ( ! $first ) {
				$processor->remove_attribute( 'fetchpriority' );
			}
			$first = false;
		}

		return $processor->get_updated_html();
	}

	/**
	 * Turns the gallery figure into the slider region.
	 *
	 * @since 0.4.0
	 *
	 * @param string $opening Opening <figure> tag.
	 * @param int    $count   Number of slides.
	 * @param string $ratio   Aspect ratio ('' for none).
	 * @param string $format  Post format slug (data-micro-format).
	 * @return string|null
	 */
	private static function mark_region( string $opening, int $count, string $ratio, string $format ): ?string {
		$processor = new WP_HTML_Tag_Processor( $opening );

		if ( ! $processor->next_tag( 'figure' ) ) {
			return null;
		}

		$classes = preg_split( '/\s+/', (string) $processor->get_attribute( 'class' ), -1, PREG_SPLIT_NO_EMPTY );
		$classes = array_filter( is_array( $classes ) ? $classes : array(), static fn( string $name ): bool => ! preg_match( self::GRID_CLASSES, $name ) );

		$classes[] = 'hej-microblog-slider';
		$processor->set_attribute( 'class', implode( ' ', array_unique( $classes ) ) );
		$processor->set_attribute( 'role', 'region' );
		$processor->set_attribute( 'aria-roledescription', _x( 'carousel', 'aria-roledescription of the gallery slider', 'hej-microblog' ) );
		/* translators: %s: number of images. */
		$processor->set_attribute( 'aria-label', sprintf( _n( 'Gallery, %s image', 'Gallery, %s images', $count, 'hej-microblog' ), number_format_i18n( $count ) ) );
		$processor->set_attribute( 'data-hej-microblog-slider', '' );
		$processor->set_attribute( 'data-micro-format', $format );

		if ( '' !== $ratio ) {
			$style = trim( (string) $processor->get_attribute( 'style' ) );
			$style = ( '' === $style ? '' : rtrim( $style, '; ' ) . ';' ) . '--hej-microblog-slider-aspect-ratio:' . $ratio;
			$processor->set_attribute( 'style', $style );
		}

		return $processor->get_updated_html();
	}

	/**
	 * Returns the markup of the controls (hidden until the script runs).
	 *
	 * @since 0.4.0
	 *
	 * @param int $count Number of slides.
	 * @return string
	 */
	private static function controls( int $count ): string {
		$dots = '';

		if ( $count <= self::MAX_DOTS ) {
			for ( $i = 1; $i <= $count; $i++ ) {
				$dots .= sprintf(
					'<button type="button" class="hej-microblog-slider__dot" data-hej-microblog-slider-dot="%1$d"%2$s><span class="hej-microblog-visually-hidden">%3$s</span></button>',
					$i - 1,
					1 === $i ? ' aria-current="true"' : '',
					/* translators: %d: number of the image. */
					esc_html( sprintf( __( 'Show image %d', 'hej-microblog' ), $i ) )
				);
			}
			$dots = '<div class="hej-microblog-slider__dots">' . $dots . '</div>';
		}

		/* translators: 1: number of the current image, 2: number of images. Placeholders are filled in by the script. */
		$status = __( 'Image %1$s of %2$s', 'hej-microblog' );

		return '<div class="hej-microblog-slider__controls" hidden>'
			. self::button( 'prev', __( 'Previous image', 'hej-microblog' ), self::ICON_PREV )
			. $dots
			. '<span class="hej-microblog-slider__counter" aria-hidden="true">1 / ' . esc_html( (string) $count ) . '</span>'
			. self::button( 'next', __( 'Next image', 'hej-microblog' ), self::ICON_NEXT )
			. '</div>'
			. '<span class="hej-microblog-slider__status hej-microblog-visually-hidden" aria-live="polite" aria-atomic="true" data-template="' . esc_attr( $status ) . '"></span>';
	}

	/**
	 * Returns the markup of a previous/next button.
	 *
	 * @since 0.4.0
	 *
	 * @param string $direction prev or next.
	 * @param string $label     Accessible text.
	 * @param string $icon      Inline SVG (constant of this class).
	 * @return string
	 */
	private static function button( string $direction, string $label, string $icon ): string {
		return sprintf(
			'<button type="button" class="hej-microblog-slider__button hej-microblog-slider__button--%1$s" data-hej-microblog-slider-%1$s>%2$s<span class="hej-microblog-visually-hidden">%3$s</span></button>',
			esc_attr( $direction ),
			$icon,
			esc_html( $label )
		);
	}

	/**
	 * Returns width and height of the first image.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $block  Parsed block.
	 * @param string               $slides Markup of the slides.
	 * @return array{0: int, 1: int}
	 */
	private static function first_image_size( array $block, string $slides ): array {
		$inner = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? $block['innerBlocks'] : array();
		$first = $inner[0] ?? null;
		$id    = is_array( $first ) && isset( $first['attrs']['id'] ) && is_numeric( $first['attrs']['id'] ) ? (int) $first['attrs']['id'] : 0;

		$processor = new WP_HTML_Tag_Processor( $slides );
		$has_img   = $processor->next_tag( 'img' );

		if ( 0 === $id && $has_img && preg_match( '/\bwp-image-(\d+)\b/', (string) $processor->get_attribute( 'class' ), $matches ) ) {
			$id = (int) $matches[1];
		}

		if ( $id > 0 ) {
			$metadata = wp_get_attachment_metadata( $id );

			if ( is_array( $metadata ) && ! empty( $metadata['width'] ) && ! empty( $metadata['height'] ) ) {
				return array( (int) $metadata['width'], (int) $metadata['height'] );
			}
		}

		if ( $has_img ) {
			$width  = $processor->get_attribute( 'width' );
			$height = $processor->get_attribute( 'height' );

			if ( is_string( $width ) && is_string( $height ) && ctype_digit( $width ) && ctype_digit( $height ) ) {
				return array( (int) $width, (int) $height );
			}
		}

		return array( 0, 0 );
	}

	/**
	 * Reduces a ratio by the greatest common divisor, e.g. 3000×2000 → "3 / 2".
	 *
	 * @since 0.4.0
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return string
	 */
	private static function reduce( int $width, int $height ): string {
		$a = $width;
		$b = $height;

		while ( 0 !== $b ) {
			list( $a, $b ) = array( $b, $a % $b );
		}

		return ( $width / $a ) . ' / ' . ( $height / $a );
	}
}
