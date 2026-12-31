<?php
/**
 * REST endpoints for the location data status of images and videos.
 *
 * - GET  hej-microblog/v1/images?ids=1,2,3   status of several attachments
 * - GET  hej-microblog/v1/images/<id>        status of one attachment
 * - POST hej-microblog/v1/images/<id>/strip  remove the location data again
 *
 * The route keeps its name "images"; since 1.0.0-rc.1 it serves videos as
 * well. Every attachment needs edit_post. Cookie authentication
 * needs the REST nonce (X-WP-Nonce, sent by wp.apiFetch). Responses never
 * contain coordinates. Since 0.6.0 they contain the stored place name
 * (place_label) for the selection "Location from photo": only editors of
 * the image get it.
 *
 * @package hej-microblog
 * @since   0.3.0
 * @since   0.6.0 Responses contain the title, the place name and whether the image has coordinates.
 * @since   1.0.0-rc.1 Also videos.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Rest;

use HejChris\HejMicroblog\Location\FromImage;
use HejChris\HejMicroblog\Media\AttachmentGps;
use HejChris\HejMicroblog\Media\AttachmentMeta;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller.
 *
 * @since 0.3.0
 */
final class GpsController {

	/**
	 * Namespace of the routes.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string NAMESPACE = 'hej-microblog/v1';

	/**
	 * Base of the routes.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public const string BASE = 'images';

	/**
	 * Maximum number of IDs per list request.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	private const int MAX_IDS = 100;

	/**
	 * Registers the hooks.
	 *
	 * @since 0.3.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Path of the routes for scripts, e.g. "/hej-microblog/v1/images".
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public static function path(): string {
		return '/' . self::NAMESPACE . '/' . self::BASE;
	}

	/**
	 * Registers the routes.
	 *
	 * @since 0.3.0
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/' . self::BASE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_items' ),
				'permission_callback' => static fn(): bool => current_user_can( 'upload_files' ),
				'args'                => array(
					'ids' => array(
						'description'       => __( 'Attachment IDs, comma separated.', 'hej-microblog' ),
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => array( self::class, 'sanitize_ids' ),
					),
				),
			)
		);

		$id_arg = array(
			'id' => array(
				'description' => __( 'Attachment ID.', 'hej-microblog' ),
				'type'        => 'integer',
				'minimum'     => 1,
				'required'    => true,
			),
		);

		register_rest_route(
			self::NAMESPACE,
			'/' . self::BASE . '/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'get_item' ),
				'permission_callback' => array( self::class, 'can_edit_item' ),
				'args'                => $id_arg,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/' . self::BASE . '/(?P<id>\d+)/strip',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'strip_item' ),
				'permission_callback' => array( self::class, 'can_edit_item' ),
				'args'                => $id_arg,
			)
		);
	}

	/**
	 * Sanitizes the list of IDs.
	 *
	 * @since 0.3.0
	 *
	 * @param mixed $value Raw value ("1,2,3" or array).
	 * @return int[]
	 */
	public static function sanitize_ids( $value ): array {
		$ids = is_array( $value ) ? $value : explode( ',', (string) $value );
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );

		return array_slice( $ids, 0, self::MAX_IDS );
	}

	/**
	 * Permission: the attachment exists and the user may edit it.
	 *
	 * @since 0.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_edit_item( WP_REST_Request $request ) {
		$id = (int) $request['id'];

		if ( 'attachment' !== get_post_type( $id ) ) {
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid attachment ID.', 'hej-microblog' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to edit this attachment.', 'hej-microblog' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return true;
	}

	/**
	 * Returns the status of several images (only those the user may edit).
	 *
	 * @since 0.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_items( WP_REST_Request $request ): WP_REST_Response {
		$items = array();

		foreach ( (array) $request['ids'] as $id ) {
			$id = (int) $id;

			if ( 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) {
				$items[] = self::item( $id );
			}
		}

		return rest_ensure_response( $items );
	}

	/**
	 * Returns the status of one image.
	 *
	 * @since 0.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_item( WP_REST_Request $request ): WP_REST_Response {
		return rest_ensure_response( self::item( (int) $request['id'] ) );
	}

	/**
	 * Removes the location data again.
	 *
	 * @since 0.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function strip_item( WP_REST_Request $request ) {
		$id = (int) $request['id'];

		if ( ! AttachmentGps::is_supported( $id ) ) {
			return new WP_Error( 'hejmicroblog_unsupported', __( 'This file type cannot contain location data that the plugin removes.', 'hej-microblog' ), array( 'status' => 400 ) );
		}

		AttachmentGps::process_attachment( $id );

		return rest_ensure_response( self::item( $id ) );
	}

	/**
	 * Builds the response of one image, without coordinates.
	 *
	 * The field has_location_data tells whether the image has stored location
	 * data at all, has_coordinates whether it can become the location of a
	 * post, place_label is the stored place name ("City, Region, Country"),
	 * '' if none.
	 *
	 * @since 0.3.0
	 * @since 0.6.0 Added title, has_coordinates and place_label.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string, mixed>
	 */
	public static function item( int $id ): array {
		$status = AttachmentMeta::get_status( $id );
		$report = AttachmentMeta::get_report( $id );
		$file   = get_attached_file( $id, true );

		return array(
			'id'                  => $id,
			'filename'            => is_string( $file ) ? wp_basename( $file ) : '',
			'title'               => (string) get_post_field( 'post_title', $id, 'raw' ),
			'supported'           => AttachmentGps::is_supported( $id ),
			'status'              => $status,
			'status_label'        => AttachmentMeta::status_label( $status ),
			'reason'              => $report['reason'],
			'reason_message'      => AttachmentMeta::reason_message( $report['reason'] ),
			'checked'             => $report['time'] > 0 ? gmdate( 'c', $report['time'] ) : null,
			'files_with_problems' => $report['files'],
			'has_location_data'   => null !== AttachmentMeta::get_location( $id ),
			'has_coordinates'     => FromImage::has_coordinates( $id ),
			'place_label'         => FromImage::place_label( $id ),
		);
	}
}
