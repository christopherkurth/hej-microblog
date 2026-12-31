<?php
/**
 * Location data status in the media library.
 *
 * - list view: column "Location data" for images and videos in scope,
 * - attachment details (modal and edit screen): field with status, reason
 *   and the button "Remove location data again" (assets/js/media.js, REST).
 *
 * Both only for media the user may edit: "removed" tells that a photo contained
 * a location.
 *
 * @package hej-microblog
 * @since   0.3.0
 * @since   1.0.0-rc.1 Also videos.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Admin;

use HejChris\HejMicroblog\Assets;
use HejChris\HejMicroblog\I18n;
use HejChris\HejMicroblog\Media\AttachmentGps;
use HejChris\HejMicroblog\Media\AttachmentMeta;
use HejChris\HejMicroblog\Rest\GpsController;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Media library integration.
 *
 * @since 0.3.0
 */
final class MediaLibrary {

	/**
	 * Column key.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const string COLUMN = 'hejmicroblog_gps';

	/**
	 * Script handle.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string SCRIPT = 'hejmicroblog-media';

	/**
	 * Script file, relative to the plugin folder.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string SCRIPT_FILE = 'assets/js/media.js';

	/**
	 * Stylesheet file, relative to the plugin folder.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string STYLE_FILE = 'assets/css/media.css';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.3.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'manage_media_columns', array( self::class, 'add_column' ) );
		add_action( 'manage_media_custom_column', array( self::class, 'render_column' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( self::class, 'add_field' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_on_screens' ) );
		add_action( 'wp_enqueue_media', array( self::class, 'enqueue' ) );
	}

	/**
	 * Adds the column.
	 *
	 * @since 0.3.0
	 *
	 * @param mixed $columns Columns.
	 * @return mixed
	 */
	public static function add_column( $columns ) {
		if ( is_array( $columns ) ) {
			$columns[ self::COLUMN ] = __( 'Location data', 'hej-microblog' );
		}

		return $columns;
	}

	/**
	 * Renders the column.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 A dash for media the user may not edit.
	 *
	 * @param mixed $column  Column key.
	 * @param mixed $post_id Attachment ID.
	 * @return void
	 */
	public static function render_column( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$post_id = (int) $post_id;

		if ( ! current_user_can( 'edit_post', $post_id ) || ! AttachmentGps::is_supported( $post_id ) || ! AttachmentGps::in_scope( $post_id ) ) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}

		echo self::status_html( $post_id, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in status_html().
	}

	/**
	 * Adds the field to the attachment details.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Not for media the user may not edit.
	 *
	 * @param mixed $fields Fields.
	 * @param mixed $post   Attachment.
	 * @return mixed
	 */
	public static function add_field( $fields, $post ) {
		if ( ! is_array( $fields ) || ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post->ID ) || ! AttachmentGps::is_supported( $post->ID ) || ! AttachmentGps::in_scope( $post->ID ) ) {
			return $fields;
		}

		$fields[ self::COLUMN ] = array(
			'label' => __( 'Location data', 'hej-microblog' ),
			'input' => 'html',
			'html'  => self::status_html( $post->ID, false ),
		);

		return $fields;
	}

	/**
	 * Builds the status markup with the button.
	 *
	 * @since 0.3.0
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $compact       Whether to use the compact column layout.
	 * @return string Escaped HTML.
	 */
	public static function status_html( int $attachment_id, bool $compact ): string {
		$status = AttachmentMeta::get_status( $attachment_id );
		$report = AttachmentMeta::get_report( $attachment_id );
		$reason = AttachmentMeta::reason_message( $report['reason'] );
		$button = '';

		if ( AttachmentMeta::STATUS_FAILED === $status || '' === $status || AttachmentMeta::STATUS_PENDING === $status ) {
			$button = sprintf(
				'<button type="button" class="button %1$s hej-microblog-gps-strip" data-id="%2$d">%3$s</button>',
				$compact ? 'button-small' : '',
				$attachment_id,
				esc_html__( 'Remove location data again', 'hej-microblog' )
			);
		}

		$details = '';
		if ( ! $compact && '' !== $reason ) {
			$details = '<span class="hej-microblog-gps__reason">' . esc_html( $reason ) . '</span>';
		}

		return sprintf(
			'<div class="hej-microblog-gps hej-microblog-gps--%1$s" data-id="%2$d"><span class="hej-microblog-gps__status" role="status">%3$s</span>%4$s%5$s</div>',
			esc_attr( '' === $status ? 'unchecked' : $status ),
			$attachment_id,
			esc_html( AttachmentMeta::status_label( $status ) ),
			$details,
			$button
		);
	}

	/**
	 * Enqueues the assets on the media library and the attachment edit screen.
	 *
	 * @since 0.3.0
	 *
	 * @param mixed $hook_suffix Admin page.
	 * @return void
	 */
	public static function enqueue_on_screens( $hook_suffix ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( 'upload.php' === $hook_suffix || ( 'post.php' === $hook_suffix && $screen instanceof \WP_Screen && 'attachment' === $screen->post_type ) ) {
			self::enqueue();
		}
	}

	/**
	 * Enqueues script and stylesheet (also wherever the media modal is used in the admin).
	 *
	 * @since 0.3.0
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		if ( ! is_admin() || ! current_user_can( 'upload_files' ) ) {
			return;
		}

		if ( wp_script_is( self::SCRIPT, 'enqueued' ) ) {
			return;
		}

		wp_enqueue_script( self::SCRIPT, Assets::url( self::SCRIPT_FILE ), array( 'wp-api-fetch', 'wp-i18n' ), Assets::version( self::SCRIPT_FILE ), array( 'in_footer' => true ) );
		wp_add_inline_script( self::SCRIPT, 'window.hejmicroblogMediaConfig = ' . wp_json_encode( array( 'path' => GpsController::path() ), JSON_UNESCAPED_SLASHES ) . ';', 'before' );
		wp_set_script_translations( self::SCRIPT, I18n::DOMAIN, HEJMICROBLOG_DIR . '/languages' );
		wp_enqueue_style( self::SCRIPT, Assets::url( self::STYLE_FILE ), array(), Assets::version( self::STYLE_FILE ) );
	}
}
