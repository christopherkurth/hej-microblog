<?php
/**
 * System status on Settings → Microblog, tab "Advanced", and admin notices.
 *
 * Checks what the removal of location data needs. The removal itself is
 * built in (no library, no PHP extension). Required is only a writable
 * uploads folder; everything else changes what WordPress can do with the
 * images and is explained.
 *
 * @package hej-microblog
 * @since   0.3.0
 * @since   1.0.0-beta.2 Output after the form of the tab "Advanced" instead of a settings section; a list with the state in words.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Admin;

use HejChris\HejMicroblog\Gps\FileProcessor;
use HejChris\HejMicroblog\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * System status.
 *
 * @since 0.3.0
 */
final class SystemStatus {

	/**
	 * Registers the hooks.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-beta.2 No settings section any more; SettingsPage outputs the status.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render_notices' ) );
	}

	/**
	 * Runs the checks.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 An uploads folder that WordPress can still create counts as writable.
	 *
	 * @return array<string, array{label: string, ok: bool, required: bool, message: string}>
	 */
	public static function checks(): array {
		$uploads  = wp_upload_dir( null, false );
		$basedir  = is_array( $uploads ) && empty( $uploads['error'] ) && isset( $uploads['basedir'] ) && is_string( $uploads['basedir'] ) ? $uploads['basedir'] : '';
		$writable = self::uploads_writable( $basedir );
		$imagick  = extension_loaded( 'imagick' ) && class_exists( 'Imagick' );
		$heic     = $imagick && self::imagick_supports( 'HEIC' );
		$client   = function_exists( 'wp_is_client_side_media_processing_enabled' ) && wp_is_client_side_media_processing_enabled();

		$checks = array(
			'cleaner' => array(
				'label'    => __( 'Location data cleaner', 'hej-microblog' ),
				'ok'       => class_exists( FileProcessor::class ),
				'required' => true,
				'message'  => __( 'Built into the plugin, without an external library. Removes GPS data and place names from JPEG, HEIC/HEIF, AVIF, WebP and PNG, from MP4, MOV, M4V and 3GP videos and from motion photos, without re-encoding.', 'hej-microblog' ),
			),
			'uploads' => array(
				'label'    => __( 'Uploads folder writable', 'hej-microblog' ),
				'ok'       => $writable,
				'required' => true,
				'message'  => $writable
					? ( is_dir( $basedir )
						? __( 'Cleaned files can replace the originals.', 'hej-microblog' )
						: __( 'WordPress creates the folder with the first upload. Cleaned files can then replace the originals.', 'hej-microblog' ) )
					: __( 'Location data cannot be removed: cleaned files cannot be written. Images and videos keep their location data.', 'hej-microblog' ),
			),
			'exif'    => array(
				'label'    => __( 'PHP extension exif', 'hej-microblog' ),
				'ok'       => function_exists( 'exif_read_data' ),
				'required' => false,
				'message'  => function_exists( 'exif_read_data' )
					? __( 'WordPress reads camera data of JPEG images itself.', 'hej-microblog' )
					: __( 'WordPress cannot read camera data itself. For micro posts the plugin fills it in; removing location data is not affected.', 'hej-microblog' ),
			),
			'imagick' => array(
				'label'    => __( 'Imagick with HEIC support', 'hej-microblog' ),
				'ok'       => $heic,
				'required' => false,
				'message'  => $heic
					? __( 'WordPress converts HEIC photos to JPEG on the server. Imagick keeps metadata in resized images; the plugin removes the location data from every size.', 'hej-microblog' )
					: ( $client
						? __( 'The server cannot convert HEIC photos. The block editor converts them in the browser (client-side media processing is active).', 'hej-microblog' )
						: __( 'The server cannot convert HEIC photos, and client-side media processing is not active: WordPress rejects HEIC uploads. JPEG works.', 'hej-microblog' ) ),
			),
			'gd'      => array(
				'label'    => __( 'GD', 'hej-microblog' ),
				'ok'       => extension_loaded( 'gd' ),
				'required' => false,
				'message'  => extension_loaded( 'gd' )
					? __( 'Fallback image editor: resized images contain no metadata at all. Also used to decode cleaned files before they replace the originals.', 'hej-microblog' )
					: __( 'Without GD (and without Imagick) cleaned files are checked only structurally before they replace the originals.', 'hej-microblog' ),
			),
		);

		/**
		 * Filters the checks of the system status.
		 *
		 * @since 0.3.0
		 *
		 * @param array<string, array{label: string, ok: bool, required: bool, message: string}> $checks Checks.
		 */
		$filtered = apply_filters( 'hejmicroblog_system_status', $checks );

		return is_array( $filtered ) ? $filtered : $checks;
	}

	/**
	 * Whether the uploads folder is writable, or WordPress can create it with the first upload.
	 *
	 * On a new site the folder does not exist yet. Then the nearest existing parent decides, as in
	 * wp_mkdir_p(). The folder is not created here: showing the status must not change anything.
	 *
	 * @since 1.0.0-rc.1
	 *
	 * @param string $basedir Path of the uploads folder.
	 * @return bool
	 */
	public static function uploads_writable( string $basedir ): bool {
		if ( is_dir( $basedir ) ) {
			return wp_is_writable( $basedir );
		}

		// With a trailing slash, file_exists() does not find a file in place of the folder.
		$path = rtrim( $basedir, '/\\' );

		// wp_mkdir_p() creates no path with "../" either.
		if ( '' === $path || str_contains( $path, '../' ) || str_contains( $path, '..\\' ) ) {
			return false;
		}

		// is_link(): a broken link does not "exist", but nothing can be created in its place.
		while ( ! file_exists( $path ) && ! is_link( $path ) ) {
			$parent = dirname( $path );

			// The top of the path; "." for relative paths and for Windows paths on other systems.
			if ( $parent === $path || '.' === $parent ) {
				return false;
			}

			$path = $parent;
		}

		return is_dir( $path ) && wp_is_writable( $path );
	}

	/**
	 * Labels of the required checks that fail.
	 *
	 * @since 0.3.0
	 *
	 * @return string[]
	 */
	public static function missing_requirements(): array {
		$missing = array();

		foreach ( self::checks() as $check ) {
			if ( ! empty( $check['required'] ) && empty( $check['ok'] ) ) {
				$missing[] = (string) $check['label'];
			}
		}

		return $missing;
	}

	/**
	 * Renders the checks.
	 *
	 * The state is stated in words; the icon only repeats it.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-beta.2 A list like the system status of HEJ Location instead of a coloured table.
	 *
	 * @return void
	 */
	public static function render_section(): void {
		echo '<p>' . esc_html__( 'What the removal of location data from images and videos of micro posts needs on this server.', 'hej-microblog' ) . '</p>';
		echo '<ul class="hej-microblog-status">';

		foreach ( self::checks() as $check ) {
			if ( ! empty( $check['ok'] ) ) {
				$state = __( 'Available', 'hej-microblog' );
				$icon  = 'dashicons-yes-alt';
				$class = 'is-ok';
			} elseif ( ! empty( $check['required'] ) ) {
				$state = __( 'Missing (required)', 'hej-microblog' );
				$icon  = 'dashicons-warning';
				$class = 'is-missing';
			} else {
				$state = __( 'Not available', 'hej-microblog' );
				$icon  = 'dashicons-info';
				$class = 'is-optional';
			}

			printf(
				'<li class="%1$s"><span class="dashicons %2$s" aria-hidden="true"></span> <strong>%3$s:</strong> %4$s – %5$s</li>',
				esc_attr( $class ),
				esc_attr( $icon ),
				esc_html( (string) $check['label'] ),
				esc_html( $state ),
				esc_html( (string) $check['message'] )
			);
		}

		echo '</ul>';
	}

	/**
	 * Shows a notice if a requirement is missing, only on the screens of micro posts and the settings page.
	 *
	 * @since 0.3.0
	 * @since 1.0.0-rc.1 Neither after activation nor in the media library.
	 *
	 * @return void
	 */
	public static function render_notices(): void {
		if ( ! current_user_can( 'upload_files' ) || ! self::is_relevant_screen() ) {
			return;
		}

		$missing = self::missing_requirements();

		if ( array() === $missing ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'HEJ Microblog cannot remove location data from images and videos.', 'hej-microblog' ),
			esc_html(
				sprintf(
					/* translators: %s: list of missing requirements */
					__( 'Missing: %s.', 'hej-microblog' ),
					implode( ', ', $missing )
				)
			),
			esc_url( SettingsPage::url( SettingsPage::TAB_ADVANCED ) ),
			esc_html__( 'System status', 'hej-microblog' )
		);
	}

	/**
	 * Whether the current screen is a micro post screen or the settings page.
	 *
	 * @since 0.3.0
	 *
	 * @return bool
	 */
	private static function is_relevant_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen instanceof \WP_Screen ) {
			return false;
		}

		return PostType::NAME === $screen->post_type || 'settings_page_' . SettingsPage::PAGE === $screen->id;
	}

	/**
	 * Whether Imagick supports a format.
	 *
	 * @since 0.3.0
	 *
	 * @param string $format Format, e.g. HEIC.
	 * @return bool
	 */
	private static function imagick_supports( string $format ): bool {
		try {
			return array() !== \Imagick::queryFormats( $format );
		} catch ( \Throwable $e ) {
			unset( $e );
			return false;
		}
	}
}
