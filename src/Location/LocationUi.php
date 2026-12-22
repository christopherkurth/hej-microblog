<?php
/**
 * Whether HEJ Microblog manages the location of a micro post.
 *
 * One decision for the sidebar panel and for "Location from photo": while a
 * location plugin hides the panel (filter hej_microblog_location_ui), the
 * REST route must not write geo_* either, or it would bypass that plugin
 * (e.g. its output precision) with exact coordinates.
 *
 * @package hej-microblog
 * @since   1.0.0-beta.2
 */

declare(strict_types=1);

namespace HejChris\Microblog\Location;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Location interface switch.
 *
 * @since 1.0.0-beta.2
 */
final class LocationUi {

	/**
	 * Whether the location panel and "Location from photo" are active.
	 *
	 * @since 1.0.0-beta.2 Moved here from Editor::location_config(); also used by the REST route.
	 *
	 * @param WP_Post|null $post Micro post, null if unknown.
	 * @return bool
	 */
	public static function enabled( ?WP_Post $post ): bool {
		/**
		 * Filters whether HEJ Microblog manages the location of a micro post.
		 *
		 * Return false if a location plugin (e.g. HEJ Location) offers its
		 * own interface. This hides the location panel of the sidebar
		 * "Microblog", and the REST route "location-from-image" then
		 * refuses to write the Geodata fields.
		 *
		 * @since 0.6.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md); also stops the REST route.
		 *
		 * @param bool         $ui   Default true.
		 * @param WP_Post|null $post Micro post.
		 */
		return (bool) apply_filters( 'hej_microblog_location_ui', true, $post );
	}
}
