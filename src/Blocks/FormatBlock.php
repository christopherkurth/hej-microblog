<?php
/**
 * Block hej-microblog/format: post format with icon and label.
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Blocks;

use HejChris\HejMicroblog\Output\FrontendAssets;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\Output\RenderContext;

defined( 'ABSPATH' ) || exit;

/**
 * Render callback of hej-microblog/format.
 *
 * @since 0.4.0
 */
final class FormatBlock {

	/**
	 * Renders the block.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $attributes Block attributes.
	 * @param mixed $content    Inner content (unused).
	 * @param mixed $block      Block instance.
	 * @return string
	 */
	public static function render( $attributes, $content = '', $block = null ): string {
		unset( $content );

		$attributes = is_array( $attributes ) ? $attributes : array();
		$post       = RenderContext::micro_post( $block );

		if ( null === $post ) {
			return '';
		}

		$format = PostData::format( $post );
		$label  = PostData::format_label( $format );

		if ( '' === $label ) {
			return '';
		}

		$display = Blocks::choice( $attributes, 'display', array( 'icon-label', 'icon', 'label' ) );
		$url     = Blocks::flag( $attributes, 'isLink', true ) ? PostData::format_url( $format ) : '';

		FrontendAssets::enqueue_style();

		return sprintf(
			'<div %1$s>%2$s</div>',
			get_block_wrapper_attributes( array( 'class' => 'hej-microblog-format hej-microblog-format--' . sanitize_html_class( $format ) ) ),
			self::markup( $format, $label, $display, $url )
		);
	}

	/**
	 * Returns icon and label, optionally linked.
	 *
	 * @since 0.4.0
	 *
	 * @param string $format  Format slug.
	 * @param string $label   Label (plain text).
	 * @param string $display icon-label, icon or label.
	 * @param string $url     Archive URL, '' for no link.
	 * @return string
	 */
	public static function markup( string $format, string $label, string $display, string $url ): string {
		$icon  = 'label' === $display ? '' : PostData::format_icon( $format );
		$inner = '' === $icon ? '' : '<span class="hej-microblog-format__icon">' . $icon . '</span>';

		$label_class = 'icon' === $display && '' !== $icon ? 'hej-microblog-format__label hej-microblog-visually-hidden' : 'hej-microblog-format__label';
		$inner      .= '<span class="' . esc_attr( $label_class ) . '">' . esc_html( $label ) . '</span>';

		if ( '' === $url ) {
			return $inner;
		}

		return '<a class="hej-microblog-format__link" href="' . esc_url( $url ) . '">' . $inner . '</a>';
	}
}
