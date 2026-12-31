<?php
/**
 * Adds camera data and microformats to rendered blocks of micro posts.
 *
 * - core/image (also inside galleries): a camera data line
 *   <p class="hej-microblog-camera"> at the end of the figure, separate from the
 *   caption; class u-photo on the image.
 * - core/post-date: dt-published (dt-updated for the modified date) on
 *   <time> and u-url on the link.
 * - core/paragraph: empty paragraphs (only whitespace, &nbsp; or <br>) are
 *   not rendered; the stored content stays unchanged.
 * - core/group with the class hej-microblog-entry: format-<slug> and
 *   data-micro-format="<slug>" as selectors.
 * - core/comment-date: dt-published on <time> and u-url on the link
 *   (comments of micro posts).
 * - Federation: while ActivityPub generates the content, an image block
 *   outside a gallery that ActivityPub sends as attachment is replaced by
 *   its caption (no duplicate image).
 *
 * Runs after other render_block filters (priority 30, Bricks adds its
 * lightbox at 20), only for blocks of micro posts.
 *
 * @package hej-microblog
 * @since   0.4.0
 * @since   0.6.0 Added the comment date and the attachments of federated content.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Output;

use HejChris\HejMicroblog\Display;
use HejChris\HejMicroblog\Fediverse\Attachments;
use WP_HTML_Tag_Processor;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Filters of rendered image and date blocks.
 *
 * @since 0.4.0
 */
final class ContentFilters {

	/**
	 * Priority of the render_block filters.
	 *
	 * @since 0.4.0
	 * @var int
	 */
	public const int PRIORITY = 30;

	/**
	 * Registers the hooks.
	 *
	 * @since 0.4.0
	 * @since 0.6.0 Added the comment date.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'render_block_core/image', array( self::class, 'filter_image' ), self::PRIORITY, 3 );
		add_filter( 'render_block_core/post-date', array( self::class, 'filter_post_date' ), self::PRIORITY, 3 );
		add_filter( 'render_block_core/paragraph', array( self::class, 'filter_paragraph' ), self::PRIORITY, 3 );
		add_filter( 'render_block_core/group', array( self::class, 'filter_group' ), self::PRIORITY, 3 );
		add_filter( 'render_block_core/comment-date', array( self::class, 'filter_comment_date' ), self::PRIORITY, 3 );
	}

	/**
	 * Adds the camera data line and u-photo to an image block.
	 *
	 * In federated content, an image that is an attachment becomes its caption.
	 *
	 * @since 0.4.0
	 * @since 0.6.0 Leaves out images that ActivityPub sends as attachments.
	 *
	 * @param mixed $content  Rendered block.
	 * @param mixed $block    Parsed block.
	 * @param mixed $instance Block instance.
	 * @return mixed
	 */
	public static function filter_image( $content, $block, $instance = null ) {
		if ( ! is_string( $content ) || '' === $content || ! is_array( $block ) ) {
			return $content;
		}

		$post = RenderContext::micro_post( $instance );

		if ( null === $post ) {
			return $content;
		}

		$attachment_id = self::attachment_id( $block, $content );

		if ( self::is_federated_attachment( $post, $attachment_id, $instance ) ) {
			return self::caption_paragraph( $content );
		}

		$content = self::add_class_to_first( $content, 'img', 'u-photo' );

		if ( 0 === $attachment_id || ! Display::show_details( $post ) || ! self::auto_camera_data( $post, $attachment_id ) ) {
			return $content;
		}

		$line = PostData::image_camera( $post, $attachment_id );
		$end  = strripos( $content, '</figure>' );

		if ( '' === $line || false === $end ) {
			return $content;
		}

		FrontendAssets::enqueue_style();

		return substr( $content, 0, $end ) . self::camera_markup( $line ) . substr( $content, $end );
	}

	/**
	 * Adds dt-published/dt-updated and u-url to a post date block.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $content  Rendered block.
	 * @param mixed $block    Parsed block.
	 * @param mixed $instance Block instance.
	 * @return mixed
	 */
	public static function filter_post_date( $content, $block, $instance = null ) {
		if ( ! is_string( $content ) || '' === $content || null === RenderContext::micro_post( $instance ) ) {
			return $content;
		}

		$attrs      = is_array( $block ) && isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$date_class = isset( $attrs['displayType'] ) && 'modified' === $attrs['displayType'] ? 'dt-updated' : 'dt-published';

		$content = self::add_class_to_first( $content, 'time', $date_class );

		return self::add_class_to_first( $content, 'a', 'u-url' );
	}

	/**
	 * Adds dt-published to the <time> and u-url to the link of a comment date.
	 *
	 * Only for comments of micro posts (the post of the comments block).
	 *
	 * @since 0.6.0
	 *
	 * @param mixed $content  Rendered block.
	 * @param mixed $block    Parsed block (unused).
	 * @param mixed $instance Block instance.
	 * @return mixed
	 */
	public static function filter_comment_date( $content, $block, $instance = null ) {
		unset( $block );

		if ( ! is_string( $content ) || '' === $content || null === RenderContext::micro_post( $instance ) ) {
			return $content;
		}

		$content = self::add_class_to_first( $content, 'time', 'dt-published' );

		return self::add_class_to_first( $content, 'a', 'u-url' );
	}

	/**
	 * Returns the caption of an image figure as paragraph.
	 *
	 * @since 0.6.0
	 *
	 * @param string $figure Rendered image figure.
	 * @return string '<p>Caption</p>', '' without caption.
	 */
	public static function caption_paragraph( string $figure ): string {
		if ( ! preg_match( '#<figcaption\b[^>]*>(.*?)</figcaption>#is', $figure, $match ) ) {
			return '';
		}

		$caption = trim( $match[1] );

		return '' === $caption ? '' : '<p>' . $caption . '</p>';
	}

	/**
	 * Whether a single image (not in a gallery) is an attachment of federated content.
	 *
	 * Images of galleries are handled by FeedContent::gallery(); the gallery
	 * provides the context imageCrop to its images.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_Post $post          Micro post.
	 * @param int     $attachment_id Attachment ID.
	 * @param mixed   $instance      Block instance.
	 * @return bool
	 */
	private static function is_federated_attachment( WP_Post $post, int $attachment_id, $instance ): bool {
		if ( 0 === $attachment_id || ! Attachments::dedupe_now( $post ) ) {
			return false;
		}

		if ( $instance instanceof \WP_Block && is_array( $instance->context ) && array_key_exists( 'imageCrop', $instance->context ) ) {
			return false;
		}

		return Attachments::is_attached( $post, $attachment_id );
	}

	/**
	 * Drops empty paragraphs of micro posts (e.g. the empty one of a template).
	 *
	 * Empty: nothing but whitespace, &nbsp; and <br> inside the <p>. Other
	 * tags (images, empty spans) count as content.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $content  Rendered block.
	 * @param mixed $block    Parsed block (unused).
	 * @param mixed $instance Block instance.
	 * @return mixed
	 */
	public static function filter_paragraph( $content, $block, $instance = null ) {
		unset( $block );

		if ( ! is_string( $content ) || null === RenderContext::micro_post( $instance ) ) {
			return $content;
		}

		return self::is_empty_paragraph( $content ) ? '' : $content;
	}

	/**
	 * Whether rendered paragraph markup is empty.
	 *
	 * @since 0.4.0
	 *
	 * @param string $html Rendered paragraph.
	 * @return bool
	 */
	public static function is_empty_paragraph( string $html ): bool {
		$rest = preg_replace( '#</?p\b[^>]*>|<br\s*/?>|&nbsp;|&\#0*160;|&\#x0*a0;#i', '', $html );
		$rest = is_string( $rest ) ? preg_replace( '/[\s\x{00A0}]+/u', '', $rest ) : null;

		return '' === $rest;
	}

	/**
	 * Adds format-<slug> and data-micro-format to the entry group of templates.
	 *
	 * Only groups with the class hej-microblog-entry (templates of the plugin),
	 * so the format is available as selector on the single page too, where
	 * no post_class() is rendered.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $content  Rendered block.
	 * @param mixed $block    Parsed block (unused).
	 * @param mixed $instance Block instance.
	 * @return mixed
	 */
	public static function filter_group( $content, $block, $instance = null ) {
		unset( $block );

		if ( ! is_string( $content ) || ! str_contains( $content, 'hej-microblog-entry' ) ) {
			return $content;
		}

		$post = RenderContext::micro_post( $instance );

		if ( null === $post ) {
			return $content;
		}

		$processor = new WP_HTML_Tag_Processor( $content );

		if ( ! $processor->next_tag() || ! $processor->has_class( 'hej-microblog-entry' ) ) {
			return $content;
		}

		$format = PostData::format( $post );

		$processor->add_class( 'format-' . sanitize_html_class( $format ) );
		$processor->set_attribute( 'data-micro-format', $format );

		return $processor->get_updated_html();
	}

	/**
	 * Returns the markup of a camera data line.
	 *
	 * @since 0.4.0
	 *
	 * @param string $line Plain text.
	 * @return string
	 */
	public static function camera_markup( string $line ): string {
		return '<p class="hej-microblog-camera">' . esc_html( $line ) . '</p>';
	}

	/**
	 * Whether the camera data line is added automatically.
	 *
	 * @since 0.4.0
	 *
	 * @param WP_Post $post          Micro post.
	 * @param int     $attachment_id Attachment ID.
	 * @return bool
	 */
	private static function auto_camera_data( WP_Post $post, int $attachment_id ): bool {
		/**
		 * Filters whether images of micro posts get a camera data line automatically.
		 *
		 * Return false if the template places the camera data itself (block
		 * "Camera data", Bricks tag {hejmicroblog_camera}). The line is only shown
		 * if the camera data of the post is shown (hejmicroblog_show_exif()).
		 *
		 * @since 0.4.0
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool    $auto          Default true.
		 * @param WP_Post $post          Micro post.
		 * @param int     $attachment_id Attachment ID.
		 */
		return (bool) apply_filters( 'hejmicroblog_auto_camera_data', true, $post, $attachment_id );
	}

	/**
	 * Returns the attachment ID of an image block.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string, mixed> $block   Parsed block.
	 * @param string               $content Rendered block.
	 * @return int 0 if unknown.
	 */
	private static function attachment_id( array $block, string $content ): int {
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

		if ( isset( $attrs['id'] ) && is_numeric( $attrs['id'] ) && (int) $attrs['id'] > 0 ) {
			return (int) $attrs['id'];
		}

		return preg_match( '/\bwp-image-(\d+)\b/', $content, $matches ) ? (int) $matches[1] : 0;
	}

	/**
	 * Adds a class to the first tag of a name.
	 *
	 * @since 0.4.0
	 *
	 * @param string $html  Markup.
	 * @param string $tag   Tag name.
	 * @param string $class_name Class name.
	 * @return string
	 */
	private static function add_class_to_first( string $html, string $tag, string $class_name ): string {
		$processor = new WP_HTML_Tag_Processor( $html );

		if ( ! $processor->next_tag( $tag ) ) {
			return $html;
		}

		$processor->add_class( $class_name );

		return $processor->get_updated_html();
	}
}
