<?php
/**
 * WP-CLI: wp hej-microblog gps status|strip|inspect.
 *
 * @package hej-microblog
 * @since   0.3.0
 * @since   1.0.0-rc.1 Also videos and motion photos.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Cli;

use HejChris\HejMicroblog\Gps\FileProcessor;
use HejChris\HejMicroblog\Gps\Report;
use HejChris\HejMicroblog\Media\AttachmentGps;
use HejChris\HejMicroblog\Media\AttachmentMeta;
use HejChris\HejMicroblog\Media\PostImages;
use HejChris\HejMicroblog\PostType;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Diagnoses and removes location data (GPS, place names) of images and videos.
 *
 * @since 0.3.0
 */
final class GpsCommand {

	/**
	 * Registers the command (only in WP-CLI).
	 *
	 * @since 0.3.0
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'hej-microblog gps', self::class );
		}
	}

	/**
	 * Shows the status of an image or video and which files still contain location data.
	 *
	 * ## OPTIONS
	 *
	 * <attachment-id>
	 * : ID of the image or video.
	 *
	 * [--show-coordinates]
	 * : Also show the stored location data (private).
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-microblog gps status 123
	 *     wp hej-microblog gps status 123 --show-coordinates
	 *
	 * @since 0.3.0
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function status( array $args, array $assoc_args ): void {
		$id = $this->attachment_id( $args );

		$status = AttachmentMeta::get_status( $id );
		$report = AttachmentMeta::get_report( $id );

		WP_CLI::log( sprintf( 'Status:  %s (%s)', '' === $status ? 'unchecked' : $status, AttachmentMeta::status_label( $status ) ) );
		if ( '' !== $report['reason'] ) {
			WP_CLI::log( sprintf( 'Reason:  %s – %s', $report['reason'], AttachmentMeta::reason_message( $report['reason'] ) ) );
		}
		if ( $report['time'] > 0 ) {
			WP_CLI::log( 'Checked: ' . gmdate( 'Y-m-d H:i:s', $report['time'] ) . ' UTC' );
		}
		WP_CLI::log( 'Stored location data: ' . ( null === AttachmentMeta::get_location( $id ) ? 'no' : 'yes' ) );

		$rows = array();
		foreach ( AttachmentGps::inspect_attachment( $id ) as $path => $file_report ) {
			$rows[] = $this->row( $path, $file_report );
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'file', 'format', 'gps', 'place', 'sources', 'errors' ) );

		if ( isset( $assoc_args['show-coordinates'] ) ) {
			$this->print_location( AttachmentMeta::get_location( $id ) ?? array() );
		}
	}

	/**
	 * Removes the location data again (and stores it before, if not done yet).
	 *
	 * ## OPTIONS
	 *
	 * [<attachment-id>...]
	 * : IDs of the images and videos.
	 *
	 * [--all-micro]
	 * : All images and videos attached to or used in micro posts of this site.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-microblog gps strip 123 124
	 *     wp hej-microblog gps strip --all-micro
	 *
	 * @since 0.3.0
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function strip( array $args, array $assoc_args ): void {
		$ids = isset( $assoc_args['all-micro'] ) ? $this->micro_attachment_ids() : array_map( 'absint', $args );

		if ( array() === $ids ) {
			WP_CLI::error( 'Give attachment IDs or --all-micro.' );
		}

		$failed = 0;

		foreach ( $ids as $id ) {
			if ( ! AttachmentGps::is_supported( $id ) ) {
				WP_CLI::warning( sprintf( '%d: not a supported image or video, skipped.', $id ) );
				continue;
			}

			$result = AttachmentGps::process_attachment( $id );
			$line   = sprintf( '%d: %s', $id, $result['status'] );

			if ( AttachmentMeta::STATUS_FAILED === $result['status'] ) {
				++$failed;
				WP_CLI::warning( $line . ' – ' . AttachmentMeta::reason_message( $result['reason'] ) );
			} else {
				WP_CLI::log( $line );
			}
		}

		if ( $failed > 0 ) {
			WP_CLI::error( sprintf( '%d of %d images and videos failed.', $failed, count( $ids ) ) );
		}

		WP_CLI::success( sprintf( '%d images and videos checked.', count( $ids ) ) );
	}

	/**
	 * Shows the location data (EXIF, XMP, IPTC, video metadata) of a file, e.g. a test image.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path of the image or video file.
	 *
	 * [--show-coordinates]
	 * : Show coordinates and place names.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-microblog gps inspect wp-content/uploads/sites/2/2026/12/IMG_0001.jpeg --show-coordinates
	 *
	 * @since 0.3.0
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function inspect( array $args, array $assoc_args ): void {
		$path = (string) ( $args[0] ?? '' );

		if ( '' === $path || ! is_file( $path ) ) {
			WP_CLI::error( 'File not found.' );
		}

		$report = ( new FileProcessor() )->inspect( $path );

		WP_CLI\Utils\format_items( 'table', array( $this->row( $path, $report ) ), array( 'file', 'format', 'gps', 'place', 'sources', 'errors' ) );

		$camera = $report->camera;
		if ( array() !== $camera ) {
			WP_CLI::log( 'Camera data:' );
			foreach ( $camera as $key => $value ) {
				WP_CLI::log( sprintf( '  %-18s %s', $key, (string) $value ) );
			}
		}

		if ( isset( $assoc_args['show-coordinates'] ) ) {
			$this->print_location( $report->gps + ( array() !== $report->place ? array( 'place' => $report->place ) : array() ) );
		}
	}

	/**
	 * Validates the attachment ID argument.
	 *
	 * @since 0.3.0
	 *
	 * @param string[] $args Positional arguments.
	 * @return int
	 */
	private function attachment_id( array $args ): int {
		$id = absint( $args[0] ?? 0 );

		if ( 'attachment' !== get_post_type( $id ) ) {
			WP_CLI::error( 'Not an attachment ID.' );
		}

		return $id;
	}

	/**
	 * Table row of a file report.
	 *
	 * @since 0.3.0
	 *
	 * @param string $path   Path.
	 * @param Report $report Report.
	 * @return array<string, string>
	 */
	private function row( string $path, Report $report ): array {
		return array(
			'file'    => wp_basename( $path ),
			'format'  => '' === $report->format ? 'unknown' : $report->format,
			'gps'     => $report->gps_found ? 'YES' : 'no',
			'place'   => $report->place_found ? 'YES' : 'no',
			'sources' => implode( ',', $report->sources ),
			'errors'  => implode( ',', $report->errors ),
		);
	}

	/**
	 * Prints location data.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string, mixed> $location Location data.
	 * @return void
	 */
	private function print_location( array $location ): void {
		if ( array() === $location ) {
			WP_CLI::log( 'No location data.' );
			return;
		}

		WP_CLI::log( 'Location data:' );
		foreach ( $location as $key => $value ) {
			WP_CLI::log( sprintf( '  %-14s %s', $key, is_array( $value ) ? (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE ) : (string) $value ) );
		}
	}

	/**
	 * IDs of all images and videos attached to or used in micro posts.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Also videos (PostImages::media_ids()).
	 *
	 * @return int[]
	 */
	private function micro_attachment_ids(): array {
		$ids   = array();
		$posts = get_posts(
			array(
				'post_type'        => PostType::NAME,
				'post_status'      => 'any',
				'numberposts'      => -1,
				'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Maintenance command: every micro post, whatever query filters other plugins add (e.g. by language).
			)
		);

		foreach ( $posts as $post ) {
			$ids = array_merge( $ids, PostImages::media_ids( $post ) );

			$children = get_posts(
				array(
					'post_type'        => 'attachment',
					'post_parent'      => $post->ID,
					'post_status'      => 'inherit',
					'numberposts'      => -1,
					'fields'           => 'ids',
					'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Maintenance command: every attached image and video, whatever query filters other plugins add.
				)
			);
			$ids      = array_merge( $ids, array_map( 'intval', $children ) );
		}

		return array_values( array_unique( $ids ) );
	}
}
