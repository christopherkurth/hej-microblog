<?php
/**
 * Checks that the compiled translations match the current .po files.
 *
 * Usage: php bin/check-translations.php [<plugin folder>]   (default: this repository)
 *
 * For every languages/hej-microblog-<locale>.po:
 * - the .mo holds exactly the translated entries of the .po that PHP uses, with the same
 *   translations (a stale .mo, e.g. after editing the .po without wp i18n make-mo, fails).
 *   wp i18n make-mo leaves out entries referenced only by scripts: they live in the JSON files;
 * - every script the .po references (#: assets/js/…) has its JSON
 *   (<domain>-<locale>-<md5 of the path>.json, what wp i18n make-json writes), and that JSON holds
 *   exactly the translated entries that reference the script; a JSON file of the locale that no
 *   such script needs fails as well.
 *
 * Translated means a non-empty msgstr. Fuzzy entries count as translated, because wp i18n make-mo
 * and make-json compile them too.
 *
 * Plain PHP without gettext tools or WordPress, so it runs the same locally and in CI. Called by
 * bin/build-release.sh before anything is copied.
 *
 * @package hej-microblog
 */

declare(strict_types=1);

'cli' === PHP_SAPI || exit( 1 );

const HEJ_MICROBLOG_I18N_DOMAIN = 'hej-microblog';

/**
 * Decodes a quoted PO string ("…" with C escapes).
 *
 * @param string $quoted The string with its quotes.
 * @return string
 */
function hej_microblog_i18n_unquote( string $quoted ): string {
	$inner = substr( trim( $quoted ), 1, -1 );

	return strtr(
		$inner,
		array(
			'\\n'  => "\n",
			'\\t'  => "\t",
			'\\r'  => "\r",
			'\\"'  => '"',
			'\\\\' => '\\',
		)
	);
}

/**
 * Reads the translated entries of a .po file (fuzzy ones included, as WP-CLI compiles them).
 *
 * @param string $file Path.
 * @return array<string, array{translations: string[], references: string[]}> Keyed like the MO
 *     key: msgctxt EOT msgid (without the plural).
 */
function hej_microblog_i18n_read_po( string $file ): array {
	$lines   = file( $file, FILE_IGNORE_NEW_LINES );
	$entries = array();
	$entry   = null;
	$field   = '';

	$flush = static function () use ( &$entry, &$entries ): void {
		if ( null === $entry ) {
			return;
		}

		$translations = $entry['msgstr'];
		ksort( $translations );
		$translated = array() !== array_filter( $translations, static fn( string $value ): bool => '' !== $value );

		if ( '' !== $entry['msgid'] && $translated ) {
			$key             = ( null === $entry['msgctxt'] ? '' : $entry['msgctxt'] . "\4" ) . $entry['msgid'];
			$entries[ $key ] = array(
				'translations' => array_values( $translations ),
				'references'   => $entry['references'],
			);
		}

		$entry = null;
	};

	$new = static function (): array {
		return array(
			'msgctxt'    => null,
			'msgid'      => '',
			'msgstr'     => array(),
			'references' => array(),
			'started'    => false,
		);
	};

	foreach ( false === $lines ? array() : $lines as $line ) {
		$line = trim( $line );

		if ( '' === $line ) {
			$flush();
			continue;
		}

		// Obsolete entries (#~) are not compiled.
		if ( str_starts_with( $line, '#~' ) ) {
			continue;
		}

		if ( str_starts_with( $line, '#' ) ) {
			// A comment after a complete entry starts the next one.
			if ( null !== $entry && $entry['started'] ) {
				$flush();
			}
			$entry ??= $new();

			if ( str_starts_with( $line, '#:' ) ) {
				foreach ( preg_split( '/\s+/', trim( substr( $line, 2 ) ) ) as $reference ) {
					$entry['references'][] = (string) preg_replace( '/:\d+$/', '', $reference );
				}
			}
			continue;
		}

		if ( preg_match( '/^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+(".*")$/', $line, $match ) ) {
			// msgctxt or msgid after a msgstr starts the next entry (no blank line between).
			if ( null !== $entry && array() !== $entry['msgstr'] && in_array( $match[1], array( 'msgctxt', 'msgid' ), true ) ) {
				$flush();
			}
			$entry          ??= $new();
			$entry['started'] = true;
			$value            = hej_microblog_i18n_unquote( $match[3] );

			if ( 'msgctxt' === $match[1] ) {
				$entry['msgctxt'] = $value;
				$field            = 'msgctxt';
			} elseif ( 'msgid' === $match[1] ) {
				$entry['msgid'] = $value;
				$field          = 'msgid';
			} elseif ( 'msgid_plural' === $match[1] ) {
				$field = 'msgid_plural';
			} else {
				$index                     = isset( $match[2] ) && '' !== $match[2] ? (int) $match[2] : 0;
				$entry['msgstr'][ $index ] = $value;
				$field                     = 'msgstr:' . $index;
			}
			continue;
		}

		// Continuation of the previous string.
		if ( null !== $entry && str_starts_with( $line, '"' ) ) {
			$value = hej_microblog_i18n_unquote( $line );

			if ( 'msgctxt' === $field ) {
				$entry['msgctxt'] .= $value;
			} elseif ( 'msgid' === $field ) {
				$entry['msgid'] .= $value;
			} elseif ( str_starts_with( $field, 'msgstr:' ) ) {
				$entry['msgstr'][ (int) substr( $field, 7 ) ] .= $value;
			}
		}
	}

	$flush();

	return $entries;
}

/**
 * Reads the entries of a .mo file.
 *
 * @param string $file Path.
 * @return array<string, string[]>|null Translations by key (msgctxt EOT msgid), null if unreadable.
 */
function hej_microblog_i18n_read_mo( string $file ): ?array {
	$data = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- CLI script without WordPress.

	if ( false === $data || strlen( $data ) < 28 ) {
		return null;
	}

	$magic = unpack( 'V', substr( $data, 0, 4 ) )[1];
	$order = match ( $magic ) {
		0x950412de => 'V',
		0xde120495 => 'N',
		default    => '',
	};

	if ( '' === $order ) {
		return null;
	}

	list( , $count, $originals, $translations ) = array_values( unpack( "{$order}4", substr( $data, 4, 16 ) ) );

	$entries = array();
	for ( $i = 0; $i < $count; $i++ ) {
		list( $length, $offset ) = array_values( unpack( "{$order}2", substr( $data, $originals + 8 * $i, 8 ) ) );
		$original                = substr( $data, $offset, $length );
		list( $length, $offset ) = array_values( unpack( "{$order}2", substr( $data, $translations + 8 * $i, 8 ) ) );
		$translation             = substr( $data, $offset, $length );

		if ( '' === $original ) {
			continue;
		}

		// msgid NUL msgid_plural: the key is the singular.
		$key             = explode( "\0", $original )[0];
		$entries[ $key ] = explode( "\0", $translation );
	}

	return $entries;
}

/**
 * Compares expected and actual entries.
 *
 * @param array<string, string[]> $expected From the .po.
 * @param array<string, string[]> $actual   From the compiled file.
 * @return string[] Differences, readable.
 */
function hej_microblog_i18n_diff( array $expected, array $actual ): array {
	$problems = array();
	$label    = static fn( string $key ): string => '"' . str_replace( "\4", '" (context) "', $key ) . '"';

	foreach ( $expected as $key => $translations ) {
		if ( ! array_key_exists( $key, $actual ) ) {
			$problems[] = 'missing ' . $label( $key );
		} elseif ( $actual[ $key ] !== $translations ) {
			$problems[] = 'other translation for ' . $label( $key );
		}
	}

	foreach ( array_diff_key( $actual, $expected ) as $key => $unused ) {
		$problems[] = 'not in the .po (or untranslated there) ' . $label( $key );
	}

	return $problems;
}

/**
 * Prints the differences of one file, at most a few.
 *
 * @param string   $file     Compiled file.
 * @param string   $po       Source .po.
 * @param string   $fix      Command that fixes it.
 * @param string[] $problems Differences.
 * @return void
 */
function hej_microblog_i18n_report( string $file, string $po, string $fix, array $problems ): void {
	fwrite( STDERR, "{$file} does not match {$po} (" . count( $problems ) . " differences): run {$fix}.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	foreach ( array_slice( $problems, 0, 5 ) as $problem ) {
		fwrite( STDERR, "  - {$problem}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	}
}

$hej_microblog_i18n_root = $argv[1] ?? dirname( __DIR__ );
if ( ! is_dir( $hej_microblog_i18n_root ) || ! chdir( $hej_microblog_i18n_root ) ) {
	fwrite( STDERR, "No such folder: {$hej_microblog_i18n_root}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	exit( 2 );
}

$hej_microblog_i18n_status = 0;
$hej_microblog_i18n_files  = glob( 'languages/' . HEJ_MICROBLOG_I18N_DOMAIN . '-*.po' );

foreach ( false === $hej_microblog_i18n_files ? array() : $hej_microblog_i18n_files as $hej_microblog_i18n_po ) {
	$hej_microblog_i18n_base    = substr( $hej_microblog_i18n_po, 0, -3 );
	$hej_microblog_i18n_entries = hej_microblog_i18n_read_po( $hej_microblog_i18n_po );
	$hej_microblog_i18n_php     = array();
	foreach ( $hej_microblog_i18n_entries as $hej_microblog_i18n_key => $hej_microblog_i18n_entry ) {
		$hej_microblog_i18n_refs = $hej_microblog_i18n_entry['references'];
		if ( array() === $hej_microblog_i18n_refs || array() !== array_filter( $hej_microblog_i18n_refs, static fn( string $reference ): bool => ! str_ends_with( $reference, '.js' ) ) ) {
			$hej_microblog_i18n_php[ $hej_microblog_i18n_key ] = $hej_microblog_i18n_entry['translations'];
		}
	}

	// .mo
	$hej_microblog_i18n_mo = hej_microblog_i18n_read_mo( $hej_microblog_i18n_base . '.mo' );
	if ( null === $hej_microblog_i18n_mo ) {
		fwrite( STDERR, "{$hej_microblog_i18n_base}.mo is missing or unreadable: run wp i18n make-mo languages.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
		$hej_microblog_i18n_status = 1;
	} else {
		$hej_microblog_i18n_problems = hej_microblog_i18n_diff( $hej_microblog_i18n_php, $hej_microblog_i18n_mo );
		if ( array() !== $hej_microblog_i18n_problems ) {
			hej_microblog_i18n_report( $hej_microblog_i18n_base . '.mo', $hej_microblog_i18n_po, 'wp i18n make-mo languages', $hej_microblog_i18n_problems );
			$hej_microblog_i18n_status = 1;
		}
	}

	// Script JSON, one per referenced script.
	$hej_microblog_i18n_scripts = array();
	foreach ( $hej_microblog_i18n_entries as $hej_microblog_i18n_key => $hej_microblog_i18n_entry ) {
		foreach ( $hej_microblog_i18n_entry['references'] as $hej_microblog_i18n_reference ) {
			if ( str_ends_with( $hej_microblog_i18n_reference, '.js' ) ) {
				$hej_microblog_i18n_scripts[ $hej_microblog_i18n_reference ][ $hej_microblog_i18n_key ] = $hej_microblog_i18n_entry['translations'];
			}
		}
	}

	// JSON files of this locale that no script with strings in the .po needs any more.
	$hej_microblog_i18n_needed = array_map( static fn( string $script ): string => $hej_microblog_i18n_base . '-' . md5( $script ) . '.json', array_keys( $hej_microblog_i18n_scripts ) );
	$hej_microblog_i18n_found  = glob( $hej_microblog_i18n_base . '-*.json' );
	foreach ( array_diff( false === $hej_microblog_i18n_found ? array() : $hej_microblog_i18n_found, $hej_microblog_i18n_needed ) as $hej_microblog_i18n_stale ) {
		fwrite( STDERR, "{$hej_microblog_i18n_stale} belongs to no script with strings in {$hej_microblog_i18n_po}: remove it and run wp i18n make-json languages.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
		$hej_microblog_i18n_status = 1;
	}

	foreach ( $hej_microblog_i18n_scripts as $hej_microblog_i18n_script => $hej_microblog_i18n_expected ) {
		$hej_microblog_i18n_json = $hej_microblog_i18n_base . '-' . md5( $hej_microblog_i18n_script ) . '.json';

		if ( ! is_file( $hej_microblog_i18n_script ) ) {
			fwrite( STDERR, "{$hej_microblog_i18n_po} references {$hej_microblog_i18n_script}, which does not exist: update the .pot and .po.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
			$hej_microblog_i18n_status = 1;
			continue;
		}

		$hej_microblog_i18n_raw  = is_file( $hej_microblog_i18n_json ) ? file_get_contents( $hej_microblog_i18n_json ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- CLI script without WordPress.
		$hej_microblog_i18n_data = false === $hej_microblog_i18n_raw ? null : json_decode( $hej_microblog_i18n_raw, true );

		if ( ! is_array( $hej_microblog_i18n_data ) || ! isset( $hej_microblog_i18n_data['locale_data']['messages'] ) || ! is_array( $hej_microblog_i18n_data['locale_data']['messages'] ) ) {
			fwrite( STDERR, "{$hej_microblog_i18n_json} ({$hej_microblog_i18n_script}) is missing or unreadable: run wp i18n make-json languages.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
			$hej_microblog_i18n_status = 1;
			continue;
		}

		$hej_microblog_i18n_actual = $hej_microblog_i18n_data['locale_data']['messages'];
		unset( $hej_microblog_i18n_actual[''] );

		$hej_microblog_i18n_problems = hej_microblog_i18n_diff( $hej_microblog_i18n_expected, $hej_microblog_i18n_actual );
		if ( ( $hej_microblog_i18n_data['source'] ?? '' ) !== $hej_microblog_i18n_script ) {
			$hej_microblog_i18n_problems[] = 'source is "' . ( $hej_microblog_i18n_data['source'] ?? '' ) . '", not "' . $hej_microblog_i18n_script . '"';
		}
		if ( array() !== $hej_microblog_i18n_problems ) {
			hej_microblog_i18n_report( $hej_microblog_i18n_json . " ({$hej_microblog_i18n_script})", $hej_microblog_i18n_po, 'wp i18n make-json languages', $hej_microblog_i18n_problems );
			$hej_microblog_i18n_status = 1;
		}
	}
}

if ( 0 === $hej_microblog_i18n_status ) {
	echo 'Translations match their .po files.', "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
}

exit( $hej_microblog_i18n_status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Exit code.
