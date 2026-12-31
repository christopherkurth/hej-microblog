<?php
/**
 * Uninstall routine of HEJ Microblog (runs when the plugin is deleted).
 *
 * Runs on every site of a network:
 * - always: removes all options with the prefix hejmicroblog_,
 * - only if the site enabled "Also remove all content" (option
 *   hejmicroblog_delete_data_on_uninstall): deletes every hejmicroblog post with its
 *   meta and revisions, and its attached files unless another post uses them
 *   (featured image or reference in the content), and the location data
 *   meta of all images (_hejmicroblog_gps, _hejmicroblog_gps_status,
 *   _hejmicroblog_gps_report), and the card titles written for Image Socialiser
 *   (_hejmicroblog_is_title; _image_socialiser_title only where it still holds
 *   that value).
 *
 * The option hejmicroblog_hold_federation_on_gps_failure goes with the prefix.
 * The Geodata fields geo_* of micro posts go with the posts; on other posts
 * they belong to other plugins and are never touched.
 *
 * Declares nothing: the routine is a closure.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   0.3.0 Also deletes the location data meta of images (only with the switch).
 * @since   0.5.0 Also deletes the card titles written for Image Socialiser (only with the switch).
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$hejmicroblog_uninstall = static function (): void {
	global $wpdb;

	if ( (bool) get_option( 'hejmicroblog_delete_data_on_uninstall', false ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall, includes every status.
		$post_ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'hejmicroblog' ) ) );

		// Whether an attachment is used outside of the micro posts.
		$used_elsewhere = static function ( int $attachment_id ) use ( $wpdb ): bool {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall.
			$thumbnail = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value = %s AND p.post_type NOT IN (%s, %s) LIMIT 1",
					(string) $attachment_id,
					'hejmicroblog',
					'revision'
				)
			);
			if ( null !== $thumbnail ) {
				return true;
			}

			// Block markup and classic editor: "wp-image-<id>" class or "id":<id> in block attributes.
			$patterns = array(
				'wp-image-' . $attachment_id . '"',
				'wp-image-' . $attachment_id . ' ',
				'"id":' . $attachment_id . ',',
				'"id":' . $attachment_id . '}',
			);
			$likes    = array_map( static fn( string $pattern ): string => '%' . $wpdb->esc_like( $pattern ) . '%', $patterns );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall.
			$content = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN (%s, %s) AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s) LIMIT 1",
					'hejmicroblog',
					'revision',
					$likes[0],
					$likes[1],
					$likes[2],
					$likes[3]
				)
			);

			return null !== $content;
		};

		// Card titles written for Image Socialiser: only where they are still the remembered value.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall.
		$card_titles = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", '_hejmicroblog_is_title' ) );

		foreach ( $card_titles as $card_title ) {
			if ( (string) get_post_meta( (int) $card_title->post_id, '_image_socialiser_title', true ) === (string) $card_title->meta_value ) {
				delete_post_meta( (int) $card_title->post_id, '_image_socialiser_title' );
			}
		}

		delete_post_meta_by_key( '_hejmicroblog_is_title' );

		foreach ( $post_ids as $post_id ) {
			$attachment_ids = get_posts(
				array(
					'post_type'        => 'attachment',
					'post_parent'      => $post_id,
					'post_status'      => 'any',
					'numberposts'      => -1,
					'fields'           => 'ids',
					'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Uninstall must find every attachment, whatever query filters other plugins add.
				)
			);

			foreach ( $attachment_ids as $attachment_id ) {
				if ( ! $used_elsewhere( (int) $attachment_id ) ) {
					wp_delete_attachment( (int) $attachment_id, true );
				}
			}

			// Meta, revisions and comments go with the post; remaining attachments are detached.
			wp_delete_post( $post_id, true );
		}

		// Location data of images that stay (stored privately by the plugin).
		foreach ( array( '_hejmicroblog_gps', '_hejmicroblog_gps_status', '_hejmicroblog_gps_report' ) as $meta_key ) {
			delete_post_meta_by_key( $meta_key );
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall.
	$options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'hejmicroblog_' ) . '%' ) );

	foreach ( $options as $option ) {
		delete_option( (string) $option );
	}
};

if ( is_multisite() ) {
	$hejmicroblog_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $hejmicroblog_site_ids as $hejmicroblog_site_id ) {
		switch_to_blog( (int) $hejmicroblog_site_id );
		$hejmicroblog_uninstall();
		restore_current_blog();
	}
} else {
	$hejmicroblog_uninstall();
}
