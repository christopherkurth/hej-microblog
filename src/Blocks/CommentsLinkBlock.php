<?php
/**
 * Block hej-microblog/comments-link: link to the comments of the micro post.
 *
 * Same data as the Bricks tags {hejmicroblog_comments_label} and {hejmicroblog_comments_url}
 * (PostData::comments_label(), PostData::comments_url()): "Write a comment"
 * links to #respond, "1 comment" / "3 comments" to #comments. Nothing is
 * rendered if comments are closed and there are none.
 *
 * @package hej-microblog
 * @since   0.6.1
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Blocks;

use HejChris\HejMicroblog\Assets;
use HejChris\HejMicroblog\Formats;
use HejChris\HejMicroblog\Output\FrontendAssets;
use HejChris\HejMicroblog\Output\PostData;
use HejChris\HejMicroblog\Output\RenderContext;

defined( 'ABSPATH' ) || exit;

/**
 * Render callback of hej-microblog/comments-link.
 *
 * @since 0.6.1
 */
final class CommentsLinkBlock {

	/**
	 * Icon (Tabler Icons "message", MIT), relative to the plugin folder.
	 *
	 * @since 0.6.1
	 * @var string
	 */
	private const string ICON_FILE = 'assets/icons/comments.svg';

	/**
	 * Sanitized icon, null until read.
	 *
	 * @since 0.6.1
	 * @var string|null
	 */
	private static ?string $icon = null;

	/**
	 * Renders the block.
	 *
	 * @since 0.6.1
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

		$url   = PostData::comments_url( $post );
		$label = PostData::comments_label( $post );

		if ( '' === $url || '' === $label ) {
			return '';
		}

		$count = (int) get_comments_number( $post );
		$state = $count > 0 ? 'has-comments' : 'no-comments';

		FrontendAssets::enqueue_style();

		return sprintf(
			'<div %1$s>%2$s</div>',
			get_block_wrapper_attributes( array( 'class' => 'hej-microblog-comments-link hej-microblog-comments-link--' . $state ) ),
			self::markup( $url, $label, Blocks::flag( $attributes, 'showIcon', false ) )
		);
	}

	/**
	 * Returns the link with optional icon.
	 *
	 * @since 0.6.1
	 *
	 * @param string $url       Link target (not escaped).
	 * @param string $label     Label (plain text).
	 * @param bool   $show_icon Whether to show the icon.
	 * @return string
	 */
	public static function markup( string $url, string $label, bool $show_icon ): string {
		$icon  = $show_icon ? self::icon() : '';
		$inner = '' === $icon ? '' : '<span class="hej-microblog-comments-link__icon">' . $icon . '</span>';

		$inner .= '<span class="hej-microblog-comments-link__label">' . esc_html( $label ) . '</span>';

		return '<a class="hej-microblog-comments-link__link" href="' . esc_url( $url ) . '">' . $inner . '</a>';
	}

	/**
	 * Returns the sanitized inline SVG of the icon.
	 *
	 * @since 0.6.1
	 *
	 * @return string '' if the file is missing.
	 */
	private static function icon(): string {
		self::$icon ??= Formats::read_svg( Assets::path( self::ICON_FILE ) );

		return self::$icon;
	}
}
