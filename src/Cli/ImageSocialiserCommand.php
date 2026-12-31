<?php
/**
 * WP-CLI: wp hej-microblog image-socialiser sync-titles.
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Cli;

use HejChris\HejMicroblog\PostType;
use HejChris\HejMicroblog\Seo\ImageSocialiser;
use WP_CLI;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the card titles of existing micro posts to Image Socialiser.
 *
 * @since 0.5.0
 */
final class ImageSocialiserCommand {

	/**
	 * Registers the command (only in WP-CLI).
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'hej-microblog image-socialiser', self::class );
		}
	}

	/**
	 * Writes the fallback title of every micro post to the card title field of Image Socialiser.
	 *
	 * Only where the field is empty or still holds the title HEJ Microblog
	 * wrote; titles set by hand stay. Image Socialiser regenerates the cards
	 * of changed posts with "wp image-socialiser regenerate <ids>".
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Only show what would change.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-microblog image-socialiser sync-titles --dry-run
	 *     wp hej-microblog image-socialiser sync-titles
	 *
	 * @subcommand sync-titles
	 * @since 0.5.0
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 * @return void
	 */
	public function sync_titles( array $args, array $assoc_args ): void {
		unset( $args );
		$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );

		if ( ! ImageSocialiser::enabled_for_micro() ) {
			WP_CLI::warning( 'Image Socialiser is not active or micro posts are not enabled there; only posts allowed by the filter hejmicroblog_image_socialiser_sync_title are synced.' );
		}

		$ids     = get_posts(
			array(
				'post_type'        => PostType::NAME,
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Maintenance command: every micro post, whatever query filters other plugins add (e.g. by language).
			)
		);
		$counts  = array_fill_keys( array( ImageSocialiser::SYNC_WRITTEN, ImageSocialiser::SYNC_CURRENT, ImageSocialiser::SYNC_OWN, ImageSocialiser::SYNC_SKIPPED ), 0 );
		$changed = array();

		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );

			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$result = ImageSocialiser::sync_title( $post, $dry_run );
			++$counts[ $result ];

			if ( ImageSocialiser::SYNC_WRITTEN === $result ) {
				$changed[] = $post->ID;
				WP_CLI::log( sprintf( '%d: %s', $post->ID, $dry_run ? 'would be written' : 'written' ) );
			} elseif ( ImageSocialiser::SYNC_OWN === $result ) {
				WP_CLI::log( sprintf( '%d: own title, kept', $post->ID ) );
			}
		}

		WP_CLI::success(
			sprintf(
				'%1$d %2$s, %3$d up to date, %4$d own titles kept, %5$d skipped.',
				$counts[ ImageSocialiser::SYNC_WRITTEN ],
				$dry_run ? 'would be written' : 'written',
				$counts[ ImageSocialiser::SYNC_CURRENT ],
				$counts[ ImageSocialiser::SYNC_OWN ],
				$counts[ ImageSocialiser::SYNC_SKIPPED ]
			)
		);

		if ( ! $dry_run && array() !== $changed ) {
			WP_CLI::log( 'Regenerate the cards: wp image-socialiser regenerate ' . implode( ' ', $changed ) );
		}
	}
}
