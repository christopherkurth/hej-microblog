<?php
/**
 * Result of reading the location data of one image file.
 *
 * Plain PHP without WordPress functions, so it can be tested on its own.
 *
 * @package hej-microblog
 * @since   0.3.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Gps;

defined( 'ABSPATH' ) || exit;

/**
 * Location data, camera data and problems found in one file.
 *
 * @since 0.3.0
 */
final class Report {

	/**
	 * Detected container format: jpeg, png, webp, isobmff, video, gif or '' (unknown).
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Added video (MP4, MOV, M4V, 3GP).
	 * @var string
	 */
	public string $format = '';

	/**
	 * Whether GPS data was found (even if it could not be decoded).
	 *
	 * @since 0.3.0
	 * @var bool
	 */
	public bool $gps_found = false;

	/**
	 * Whether place names (city, region, country …) were found.
	 *
	 * @since 0.3.0
	 * @var bool
	 */
	public bool $place_found = false;

	/**
	 * Decoded GPS values: latitude, longitude, altitude, direction, direction_ref, timestamp.
	 *
	 * @since 0.3.0
	 * @var array<string, float|string>
	 */
	public array $gps = array();

	/**
	 * Place names: city, region, country, country_code, sublocation.
	 *
	 * @since 0.3.0
	 * @var array<string, string>
	 */
	public array $place = array();

	/**
	 * Camera and exposure data (keys like WordPress image_meta plus extras).
	 *
	 * @since 0.3.0
	 * @var array<string, string|int|float>
	 */
	public array $camera = array();

	/**
	 * Where location data was found: exif, xmp, xmp-extended, iptc, quicktime.
	 *
	 * The source quicktime stands for the metadata of a video (udta,
	 * keys/ilst, loci), also of the video of a motion photo.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Added quicktime.
	 * @var string[]
	 */
	public array $sources = array();

	/**
	 * Problems that prevent a complete check or removal (reason codes).
	 *
	 * @since 0.3.0
	 * @var string[]
	 */
	public array $errors = array();

	/**
	 * Whether the file contains any location data (GPS or place names).
	 *
	 * @since 0.3.0
	 *
	 * @return bool
	 */
	public function has_location(): bool {
		return $this->gps_found || $this->place_found;
	}

	/**
	 * Records a source of location data.
	 *
	 * @since 0.3.0
	 *
	 * @param string $source exif, xmp, xmp-extended or iptc.
	 * @return void
	 */
	public function add_source( string $source ): void {
		if ( ! in_array( $source, $this->sources, true ) ) {
			$this->sources[] = $source;
		}
	}

	/**
	 * Records a problem.
	 *
	 * @since 0.3.0
	 *
	 * @param string $code Reason code.
	 * @return void
	 */
	public function add_error( string $code ): void {
		if ( ! in_array( $code, $this->errors, true ) ) {
			$this->errors[] = $code;
		}
	}

	/**
	 * Merges values that were read from one metadata block.
	 *
	 * Values that are already set win: the first block (the main EXIF of a
	 * file) is the most reliable one.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string, mixed> $values Keys gps_found, place_found, gps, place, camera.
	 * @param string               $source Source name for add_source().
	 * @return void
	 */
	public function merge( array $values, string $source ): void {
		$gps_found   = ! empty( $values['gps_found'] );
		$place_found = ! empty( $values['place_found'] );

		if ( $gps_found || $place_found ) {
			$this->add_source( $source );
		}

		$this->gps_found   = $this->gps_found || $gps_found;
		$this->place_found = $this->place_found || $place_found;

		foreach ( array( 'gps', 'place', 'camera' ) as $key ) {
			if ( isset( $values[ $key ] ) && is_array( $values[ $key ] ) ) {
				$this->$key += array_filter(
					$values[ $key ],
					static fn( $value ): bool => '' !== $value && null !== $value
				);
			}
		}
	}

	/**
	 * Merges another report (e.g. of an embedded image).
	 *
	 * @since 0.3.0
	 *
	 * @param Report $other Other report.
	 * @return void
	 */
	public function merge_report( Report $other ): void {
		foreach ( $other->sources as $source ) {
			$this->add_source( $source );
		}
		foreach ( $other->errors as $code ) {
			$this->add_error( $code );
		}

		$this->gps_found   = $this->gps_found || $other->gps_found;
		$this->place_found = $this->place_found || $other->place_found;
		$this->gps        += $other->gps;
		$this->place      += $other->place;
		$this->camera     += $other->camera;
	}

	/**
	 * Merges the location data and problems of another report, not its camera data.
	 *
	 * For the video of a motion photo or the cover image of a video: their
	 * camera fields describe another recording and must not mix with the
	 * camera data of the file.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param Report $other Other report.
	 * @return void
	 */
	public function merge_location( Report $other ): void {
		$camera = $this->camera;
		$this->merge_report( $other );
		$this->camera = $camera;
	}
}
