<?php
/**
 * Block hej-microblog/format-nav: navigation over the format archives.
 *
 * On a format archive the format is marked with aria-current="page", on the
 * microblog archive the item "All"; on a single micro post its format gets
 * the class is-active (without aria-current).
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Blocks;

use HejChris\HejMicroblog\Formats;
use HejChris\HejMicroblog\Output\FrontendAssets;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Render callback of hej-microblog/format-nav.
 *
 * @since 0.4.0
 */
final class FormatNavBlock {

	/**
	 * Renders the block.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $attributes Block attributes.
	 * @param mixed $content    Inner content (unused).
	 * @param mixed $block      Block instance (unused).
	 * @return string
	 */
	public static function render( $attributes, $content = '', $block = null ): string {
		unset( $content, $block );

		$attributes = is_array( $attributes ) ? $attributes : array();
		$formats    = Blocks::flag( $attributes, 'onlyWithPosts', false ) ? PostData::formats_with_posts() : Formats::available();
		$show_icons = Blocks::flag( $attributes, 'showIcons', true );
		$items      = '';

		list( $current, $is_page ) = self::current();

		if ( Blocks::flag( $attributes, 'showAll', true ) ) {
			$url = PostData::archive_url();
			if ( '' !== $url ) {
				$items .= self::item( $url, _x( 'All', 'all post formats', 'hej-microblog' ), '', 'all', '' === $current && $is_page, $is_page );
			}
		}

		foreach ( $formats as $format ) {
			$url = PostData::format_url( $format );
			if ( '' !== $url ) {
				$items .= self::item( $url, PostData::format_label( $format ), $show_icons ? PostData::format_icon( $format ) : '', $format, $format === $current, $is_page );
			}
		}

		if ( '' === $items ) {
			return '';
		}

		FrontendAssets::enqueue_style();

		return sprintf(
			'<nav %1$s><ul class="hej-microblog-format-nav__list">%2$s</ul></nav>',
			get_block_wrapper_attributes(
				array(
					'class'      => 'hej-microblog-format-nav',
					'aria-label' => __( 'Post formats', 'hej-microblog' ),
				)
			),
			$items
		);
	}

	/**
	 * Returns the current format and whether the page is its archive.
	 *
	 * @since 0.4.0
	 *
	 * @return array{0: string, 1: bool} Format ('' for all or none) and whether it is the archive page.
	 */
	private static function current(): array {
		if ( is_post_type_archive( PostType::NAME ) ) {
			return array( PostData::current_archive_format(), true );
		}

		if ( is_singular( PostType::NAME ) ) {
			$post = PostData::micro_post( get_queried_object_id() );

			return array( null === $post ? '' : PostData::format( $post ), false );
		}

		return array( '', false );
	}

	/**
	 * Returns one item.
	 *
	 * @since 0.4.0
	 *
	 * @param string $url     Archive URL.
	 * @param string $label   Label (plain text).
	 * @param string $icon    Inline SVG, '' for none.
	 * @param string $slug    Format slug or "all".
	 * @param bool   $active  Whether the item is the current one.
	 * @param bool   $is_page Whether the current page is the archive of the active item.
	 * @return string
	 */
	private static function item( string $url, string $label, string $icon, string $slug, bool $active, bool $is_page ): string {
		$classes = 'hej-microblog-format-nav__item hej-microblog-format-nav__item--' . sanitize_html_class( $slug ) . ( $active ? ' is-active' : '' );
		$current = $active && $is_page ? ' aria-current="page"' : '';
		$icon    = '' === $icon ? '' : '<span class="hej-microblog-format-nav__icon">' . $icon . '</span>';

		return sprintf(
			'<li class="%1$s"><a class="hej-microblog-format-nav__link" href="%2$s"%3$s>%4$s<span class="hej-microblog-format-nav__label">%5$s</span></a></li>',
			esc_attr( $classes ),
			esc_url( $url ),
			$current,
			$icon,
			esc_html( $label )
		);
	}
}
