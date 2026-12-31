<?php
/**
 * Whether HEJ Microblog manages the location of a micro post.
 *
 * One decision for the sidebar panel and for "Location from photo": while HEJ
 * Location manages micro posts (HejLocation::is_responsible()) or another
 * location plugin hides the panel (filter hejmicroblog_location_ui), the
 * REST route must not write geo_* either, or it would bypass that plugin
 * (e.g. its output precision) with exact coordinates.
 *
 * @package hej-microblog
 * @since   1.0.0-beta.2
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Location;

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
	 * @since 1.0.0-rc.1 Always false while HEJ Location manages micro posts.
	 *
	 * @param WP_Post|null $post Micro post, null if unknown.
	 * @return bool
	 */
	public static function enabled( ?WP_Post $post ): bool {
		// Before the filter: no other code may switch a second location interface on next to HEJ Location.
		if ( HejLocation::is_responsible() ) {
			return false;
		}

		/**
		 * Filters whether HEJ Microblog manages the location of a micro post.
		 *
		 * Return false if a location plugin offers its own interface. Not
		 * asked while HEJ Location manages micro posts: then it is always
		 * false. This hides the location panel of the sidebar
		 * "Microblog", and the REST route "location-from-image" then
		 * refuses to write the Geodata fields.
		 *
		 * @since 0.6.0
		 * @since 1.0.0-beta.2 Also stops the REST route.
		 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
		 *
		 * @param bool         $ui   Default true.
		 * @param WP_Post|null $post Micro post.
		 */
		return (bool) apply_filters( 'hejmicroblog_location_ui', true, $post );
	}
}
