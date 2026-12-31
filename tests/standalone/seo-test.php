<?php
/**
 * Unit tests of the indexing rules of HEJ Microblog (no WordPress).
 *
 * Covers HejChris\HejMicroblog\Seo\Robots::resolve() (meta over format
 * default, default noindex) and HejChris\HejMicroblog\Seo\SitemapQuery::plan()
 * (all index, all noindex, mixed with "standard", SEOPress exclusion).
 *
 * Run: composer test (or php tests/standalone/seo-test.php).
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

// phpcs:disable -- Test script outside of WordPress, never shipped (.distignore).

define( 'ABSPATH', __DIR__ . '/' );
define( 'HEJMICROBLOG_TEST_SRC', dirname( __DIR__, 2 ) . '/src/' );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'HejChris\\HejMicroblog\\';
		if ( str_starts_with( $class_name, $prefix ) ) {
			$file = HEJMICROBLOG_TEST_SRC . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
);

use HejChris\HejMicroblog\Seo\Robots;
use HejChris\HejMicroblog\Seo\SitemapQuery;

error_reporting( E_ALL );
set_error_handler(
	static function ( int $errno, string $message, string $file, int $line ): bool {
		// Deprecations and warnings of the plugin are test failures.
		if ( str_starts_with( $file, HEJMICROBLOG_TEST_SRC ) ) {
			fail( sprintf( 'PHP error %d in %s:%d: %s', $errno, basename( $file ), $line, $message ) );
		}
		return false;
	}
);

$GLOBALS['failures'] = 0;
$GLOBALS['passes']   = 0;

function fail( string $message ): void {
	++$GLOBALS['failures'];
	fwrite( STDOUT, "  \033[31mFAIL\033[0m {$message}\n" );
}

function check( bool $condition, string $message ): void {
	if ( $condition ) {
		++$GLOBALS['passes'];
		return;
	}
	fail( $message );
}

function section( string $title ): void {
	fwrite( STDOUT, "\n{$title}\n" );
}

/**
 * Finds a meta clause with key and compare anywhere in a meta_query.
 */
function has_clause( array $query, string $key, string $compare, ?string $value = null ): bool {
	foreach ( $query as $name => $clause ) {
		if ( 'relation' === $name || ! is_array( $clause ) ) {
			continue;
		}
		if ( isset( $clause['key'] ) ) {
			if ( $key === $clause['key'] && $compare === ( $clause['compare'] ?? '=' ) && ( null === $value || $value === ( $clause['value'] ?? null ) ) ) {
				return true;
			}
			continue;
		}
		if ( has_clause( $clause, $key, $compare, $value ) ) {
			return true;
		}
	}
	return false;
}

$formats = array( 'aside', 'gallery', 'link', 'image', 'quote', 'status', 'video', 'audio', 'chat' );

section( 'Robots::resolve()' );

check( false === Robots::resolve( '', 'image', array() ), 'No settings: noindex' );
check( false === Robots::resolve( '', 'standard', array() ), 'No settings, without format: noindex' );
check( true === Robots::resolve( '', 'image', array( 'image' => 'index' ) ), 'Format default index' );
check( false === Robots::resolve( '', 'status', array( 'image' => 'index' ) ), 'Other format stays noindex' );
check( false === Robots::resolve( 'noindex', 'image', array( 'image' => 'index' ) ), 'Post noindex wins over format index' );
check( true === Robots::resolve( 'index', 'status', array( 'status' => 'noindex' ) ), 'Post index wins over format noindex' );
check( true === Robots::resolve( '', 'standard', array( 'standard' => 'index' ) ), 'Without format: own default' );
check( false === Robots::resolve( 'bogus', 'image', array( 'image' => 'bogus' ) ), 'Unknown values: noindex' );

section( 'SitemapQuery::plan()' );

$all = array_fill_keys( array_merge( array( 'standard' ), $formats ), 'index' );

$plan = SitemapQuery::plan( $all, $formats, false );
check( SitemapQuery::ALL === $plan['mode'], 'All formats index: mode all' );
check( array() === $plan['queries'], 'All formats index: no extra queries' );
check( has_clause( $plan['args']['meta_query'], '_hejmicroblog_robots', 'NOT EXISTS' ) && has_clause( $plan['args']['meta_query'], '_hejmicroblog_robots', '!=', 'noindex' ), 'All formats index: meta not noindex' );
check( ! has_clause( $plan['args']['meta_query'], '_seopress_robots_index', '!=', 'yes' ), 'Without SEOPress: no SEOPress clause' );
check( ! isset( $plan['args']['tax_query'] ), 'All formats index: no tax_query' );

$plan = SitemapQuery::plan( array(), $formats, false );
check( SitemapQuery::NONE === $plan['mode'], 'No settings: mode none' );
check( has_clause( $plan['args']['meta_query'], '_hejmicroblog_robots', '=', 'index' ), 'No settings: only meta index' );

$plan = SitemapQuery::plan( array( 'image' => 'index', 'standard' => 'index' ), $formats, true );
check( SitemapQuery::MIXED === $plan['mode'], 'Mixed: mode mixed' );
check( 2 === count( $plan['queries'] ), 'Mixed: two queries' );
$tax = $plan['queries'][0]['tax_query'];
check( 'OR' === ( $tax['relation'] ?? '' ), 'Mixed: formats OR without format' );
check( array( 'post-format-image' ) === ( $tax[0]['terms'] ?? null ) && 'IN' === ( $tax[0]['operator'] ?? '' ), 'Mixed: index formats as terms' );
check( 'NOT EXISTS' === ( $tax[1]['operator'] ?? '' ), 'Mixed: "standard" as NOT EXISTS' );
check( has_clause( $plan['queries'][0]['meta_query'], '_hejmicroblog_robots', '!=', 'noindex' ), 'Mixed A: meta not noindex' );
check( has_clause( $plan['queries'][1]['meta_query'], '_hejmicroblog_robots', '=', 'index' ), 'Mixed B: meta index' );
check( ! isset( $plan['queries'][1]['tax_query'] ), 'Mixed B: any format' );
check( has_clause( $plan['queries'][0]['meta_query'], '_seopress_robots_index', '!=', 'yes' ) && has_clause( $plan['queries'][1]['meta_query'], '_seopress_robots_index', '!=', 'yes' ), 'With SEOPress: checkbox excluded in both queries' );

$plan = SitemapQuery::plan( array( 'image' => 'index' ), $formats, false );
$tax  = $plan['queries'][0]['tax_query'];
check( ! isset( $tax['relation'] ) && 1 === count( $tax ) && array( 'post-format-image' ) === $tax[0]['terms'], 'Mixed without "standard": one tax clause' );

check( array( array( 'taxonomy' => 'post_format', 'operator' => 'NOT EXISTS' ) ) === SitemapQuery::format_tax_query( array( 'standard' ) ), 'format_tax_query(): only "standard"' );

fwrite( STDOUT, sprintf( "\n%d passed, %d failed\n", $GLOBALS['passes'], $GLOBALS['failures'] ) );
exit( $GLOBALS['failures'] > 0 ? 1 : 0 );
