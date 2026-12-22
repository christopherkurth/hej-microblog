<?php
/**
 * Block hej-micro/camera-data: camera data of the micro post.
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Blocks;

use HejChris\Microblog\Display;
use HejChris\Microblog\Output\FrontendAssets;
use HejChris\Microblog\Output\PostData;
use HejChris\Microblog\Output\RenderContext;

defined( 'ABSPATH' ) || exit;

/**
 * Render callback of hej-micro/camera-data.
 *
 * @since 0.4.0
 */
final class CameraDataBlock {

	/**
	 * Renders the block: the first image of the post with camera data.
	 *
	 * Empty if the post has none or the camera data is hidden
	 * (hej_microblog_show_exif()) or a list does not show details
	 * (hej_microblog_show_details()); the editor shows a placeholder then.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $attributes Block attributes (unused).
	 * @param mixed $content    Inner content (unused).
	 * @param mixed $block      Block instance.
	 * @return string
	 */
	public static function render( $attributes, $content = '', $block = null ): string {
		unset( $attributes, $content );

		$post = RenderContext::micro_post( $block );
		$line = null === $post || ! Display::show_details( $post ) ? '' : PostData::camera( $post );

		if ( '' === $line ) {
			return '';
		}

		FrontendAssets::enqueue_style();

		return sprintf(
			'<p %1$s>%2$s</p>',
			get_block_wrapper_attributes( array( 'class' => 'hej-micro-camera' ) ),
			esc_html( $line )
		);
	}
}
