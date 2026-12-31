<?php
/**
 * REST endpoint "Location from photo".
 *
 * - POST hej-microblog/v1/posts/<id>/location-from-image  (attachment_id)
 *
 * Needs edit_post for the micro post and for the attachment, and the
 * attachment must belong to the post. Writes geo_latitude, geo_longitude,
 * geo_address and geo_public = 0 and returns them, coordinates included:
 * the response is only for editors of the post.
 *
 * @package hej-microblog
 * @since   0.6.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Rest;

use HejChris\HejMicroblog\Location\FromImage;
use HejChris\HejMicroblog\PostType;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller of the location.
 *
 * @since 0.6.0
 */
final class LocationController {

	/**
	 * Base of the routes.
	 *
	 * @since 0.6.0
	 * @var string
	 */
	public const string BASE = 'posts';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Path of the posts routes for scripts, e.g. "/hej-microblog/v1/posts".
	 *
	 * @since 0.6.0
	 *
	 * @return string
	 */
	public static function path(): string {
		return '/' . GpsController::NAMESPACE . '/' . self::BASE;
	}

	/**
	 * Registers the routes.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			GpsController::NAMESPACE,
			'/' . self::BASE . '/(?P<id>\d+)/location-from-image',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'location_from_image' ),
				'permission_callback' => array( self::class, 'can_edit' ),
				'args'                => array(
					'id'            => array(
						'description' => __( 'Micro post ID.', 'hej-microblog' ),
						'type'        => 'integer',
						'minimum'     => 1,
						'required'    => true,
					),
					'attachment_id' => array(
						'description' => __( 'Attachment ID of the image.', 'hej-microblog' ),
						'type'        => 'integer',
						'minimum'     => 1,
						'required'    => true,
					),
				),
			)
		);
	}

	/**
	 * Permission: the user may edit the micro post and the image.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function can_edit( WP_REST_Request $request ) {
		$post_id       = (int) $request['id'];
		$attachment_id = (int) $request['attachment_id'];

		if ( PostType::NAME !== get_post_type( $post_id ) ) {
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid micro post ID.', 'hej-microblog' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to edit this micro post.', 'hej-microblog' ), array( 'status' => rest_authorization_required_code() ) );
		}

		if ( 'attachment' !== get_post_type( $attachment_id ) ) {
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid attachment ID.', 'hej-microblog' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to edit this image.', 'hej-microblog' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return true;
	}

	/**
	 * Writes the location of the image to the micro post.
	 *
	 * @since 0.6.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function location_from_image( WP_REST_Request $request ) {
		$post = get_post( (int) $request['id'] );

		if ( ! $post instanceof \WP_Post ) {
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid micro post ID.', 'hej-microblog' ), array( 'status' => 404 ) );
		}

		$result = FromImage::apply( $post, (int) $request['attachment_id'] );

		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}
}
