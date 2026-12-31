<?php
/**
 * PSR-4 autoloader for the namespace HejChris\HejMicroblog.
 *
 * Maps HejChris\HejMicroblog\Admin\SettingsPage to src/Admin/SettingsPage.php.
 * The layout is the same as a Composer PSR-4 mapping, so Composer can take
 * over later without moving files.
 *
 * @package hej-microblog
 * @since   0.1.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog;

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );

		// Only plain class names: no path tricks.
		if ( ! preg_match( '/^[A-Za-z0-9_\\\\]+$/', $relative ) ) {
			return;
		}

		$file = HEJMICROBLOG_DIR . '/src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
