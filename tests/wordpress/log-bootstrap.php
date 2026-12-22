<?php
/**
 * WP-CLI bootstrap of tests/wordpress/run.sh: copies everything WP-CLI logs
 * into the file named by the constant HEJ_MICROBLOG_TEST_LOG.
 *
 * The Playground CLI shows the output of a blueprint step only when the step
 * fails; with this copy run.sh can show the result of every pass.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

// phpcs:disable -- Test bootstrap, never shipped (.distignore).

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

WP_CLI::set_logger(
	new class( false ) extends \WP_CLI\Loggers\Regular {
		/**
		 * Writes to the log file and to the original handle.
		 *
		 * @param resource $handle STDOUT or STDERR.
		 * @param string   $str    Message.
		 */
		protected function write( $handle, $str ) {
			// Checked here: --exec may define the constant after this file.
			if ( defined( 'HEJ_MICROBLOG_TEST_LOG' ) ) {
				file_put_contents( (string) HEJ_MICROBLOG_TEST_LOG, $str, FILE_APPEND );
			}
			parent::write( $handle, $str );
		}
	}
);
