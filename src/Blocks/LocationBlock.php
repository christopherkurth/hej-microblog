<?php
/**
 * Block hej-microblog/location: public location of the micro post.
 *
 * Microformats: p-location h-geo with p-name and, if known, p-latitude and
 * p-longitude.
 *
 * @package hej-microblog
 * @since   0.4.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Blocks;

use HejChris\HejMicroblog\Display;
use HejChris\HejMicroblog\Output\FrontendAssets;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\Output\RenderContext;

defined( 'ABSPATH' ) || exit;

/**
 * Render callback of hej-microblog/location.
 *
 * @since 0.4.0
 */
final class LocationBlock {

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
		$location   = null === $post || ! Display::show_details( $post ) ? null : PostData::location( $post );

		if ( null === $location ) {
			return '';
		}

		$text = self::text( $location, Blocks::choice( $attributes, 'display', array( 'auto', 'address', 'coordinates' ) ) );

		if ( '' === $text ) {
			return '';
		}

		FrontendAssets::enqueue_style();

		return sprintf(
			'<p %1$s>%2$s</p>',
			get_block_wrapper_attributes( array( 'class' => 'hej-microblog-location' ) ),
			self::markup( $location, $text )
		);
	}

	/**
	 * Returns the microformats markup of a location.
	 *
	 * @since 0.4.0
	 *
	 * @param array{address: string, latitude: float|null, longitude: float|null, text: string} $location Location.
	 * @param string                                                                            $text     Visible text.
	 * @return string
	 */
	public static function markup( array $location, string $text ): string {
		$geo = '';

		if ( null !== $location['latitude'] && null !== $location['longitude'] ) {
			$geo = sprintf(
				'<data class="p-latitude" value="%1$s"></data><data class="p-longitude" value="%2$s"></data>',
				esc_attr( (string) $location['latitude'] ),
				esc_attr( (string) $location['longitude'] )
			);
		}

		return '<span class="p-location h-geo"><span class="p-name">' . esc_html( $text ) . '</span>' . $geo . '</span>';
	}

	/**
	 * Returns the text for a display mode.
	 *
	 * @since 0.4.0
	 *
	 * @param array{address: string, latitude: float|null, longitude: float|null, text: string} $location Location.
	 * @param string                                                                            $display  auto, address or coordinates.
	 * @return string
	 */
	private static function text( array $location, string $display ): string {
		$coordinates = null !== $location['latitude'] && null !== $location['longitude']
			? PostData::coordinates_text( $location['latitude'], $location['longitude'] )
			: '';

		return match ( $display ) {
			'address'     => $location['address'],
			'coordinates' => $coordinates,
			default       => $location['text'],
		};
	}
}
