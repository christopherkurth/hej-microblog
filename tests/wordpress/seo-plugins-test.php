<?php
/**
 * Tests of HEJ Microblog next to other SEO plugins: mode, notices, editor, robots tag, social image.
 *
 * One scenario per process (constant HEJMICROBLOG_TEST_SCENARIO), because the constants that give
 * an SEO plugin away cannot be undefined again. The other SEO plugins, Slim SEO and Image
 * Socialiser are simulated (constants, hooks, stub classes); SEOPress is the real one from
 * WordPress.org. Runs in English and checks the German notice as well (site language de_DE).
 *
 * Runs only in the throwaway WordPress Playground of tests/wordpress/run.sh
 * (composer test:playground, pass seo-plugins), never on a site with real data.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

// No strict_types: wp eval-file runs this file through eval().

// phpcs:disable -- Test script, never shipped (.distignore).

use HejChris\HejMicroblog\Admin\SettingsPage;
use HejChris\HejMicroblog\Editor\Editor;
use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\Seo\Integration;

if ( ! defined( 'WP_CLI' ) || ! defined( 'HEJMICROBLOG_TESTS_PLAYGROUND' ) || ! ( defined( 'SQLITE_DB_DROPIN_VERSION' ) || ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) ) ) {
	fwrite( STDERR, "These tests run only in the WordPress Playground of tests/wordpress/run.sh (composer test:playground).\n" );
	exit( 1 );
}

$GLOBALS['hsp_failures'] = 0;
$GLOBALS['hsp_passes']   = 0;

function hsp_check( bool $condition, string $message, string $detail = '' ): void {
	if ( $condition ) {
		++$GLOBALS['hsp_passes'];
		return;
	}
	++$GLOBALS['hsp_failures'];
	WP_CLI::warning( 'FAIL: ' . $message . ( '' === $detail ? '' : "\n  " . substr( $detail, 0, 2000 ) ) );
}

function hsp_same( $expected, $actual, string $message ): void {
	hsp_check( $expected === $actual, $message, 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

/** Renders the tab "Search engines" as Settings → Microblog does. */
function hsp_tab(): string {
	global $wp_settings_sections, $wp_settings_fields, $new_allowed_options;
	require_once ABSPATH . 'wp-admin/includes/admin.php';

	$tab   = SettingsPage::TAB_SEARCH;
	$page  = 'hsp-page';
	$group = SettingsPage::group( $tab );
	unset( $wp_settings_sections[ $page ], $wp_settings_fields[ $page ], $new_allowed_options[ $group ] );
	\HejChris\HejMicroblog\Admin\SeoSettings::add_section( $tab, $page, $group );
	ob_start();
	do_settings_sections( $page );
	return (string) ob_get_clean();
}

/** Texts of the inline notices, without tags. */
function hsp_notices( string $html ): array {
	preg_match_all( '#<div class="notice[^"]*"><p>(.*?)</p></div>#s', $html, $matches );
	return array_map( static fn( string $text ): string => html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ), $matches[1] );
}

/** The robots tag of a micro post as wp_head() renders it. */
function hsp_robots( int $id ): string {
	$GLOBALS['wp_query']     = new WP_Query( array( 'p' => $id, 'post_type' => 'hejmicroblog' ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	ob_start();
	wp_robots();
	return (string) ob_get_clean();
}

$scenario    = (string) HEJMICROBLOG_TEST_SCENARIO;
$site_locale = get_locale();
$intro_robot = 'get noindex in the robots tag';
$intro_map   = 'are not listed in the sitemaps';
$plugins     = array(
	'yoast'     => array( 'WPSEO_VERSION' => 'Yoast SEO' ),
	'rank-math' => array( 'RANK_MATH_VERSION' => 'Rank Math' ),
	'aioseo'    => array( 'AIOSEO_VERSION' => 'All in One SEO' ),
	'tsf'       => array( 'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework' ),
	'several'   => array( 'WPSEO_VERSION' => 'Yoast SEO', 'RANK_MATH_VERSION' => 'Rank Math', 'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework' ),
	'slim-yoast' => array( 'WPSEO_VERSION' => 'Yoast SEO' ),
	'seopress-yoast' => array( 'WPSEO_VERSION' => 'Yoast SEO' ),
	'seopress-yoast-no-sitemap' => array( 'WPSEO_VERSION' => 'Yoast SEO' ),
);

WP_CLI::log( '— Scenario ' . $scenario );

$active = $plugins[ $scenario ] ?? array();
foreach ( array_keys( $active ) as $constant ) {
	define( $constant, '1.0' );
}
$names = array_values( $active );

$slim = str_starts_with( $scenario, 'slim' );
if ( $slim ) {
	define( 'SLIM_SEO_VER', '1.0' );
	// Like Slim SEO: wp_robots with priority 10, core sitemap removed (unless its own is off).
	add_filter( 'wp_robots', static fn( array $robots ): array => empty( $GLOBALS['hsp_slim_noindex'] ) ? array( 'max-snippet' => '-1' ) + $robots : wp_robots_no_robots( $robots ) );
	if ( 'slim-no-sitemap' !== $scenario ) {
		remove_action( 'init', 'wp_sitemaps_get_server' );
	}
}
if ( 'forced' === $scenario ) {
	add_filter( 'hejmicroblog_seo_mode', static fn() => 'other' );
}

$seopress = str_starts_with( $scenario, 'seopress' );
hsp_same( $seopress, Integration::seopress_active(), 'SEOPress active only where the scenario needs it' );
if ( $seopress ) {
	$toggles                       = (array) get_option( 'seopress_toggle' );
	$toggles['toggle-titles']      = str_starts_with( $scenario, 'seopress-yoast' ) || 'seopress-titles-off' === $scenario ? '0' : '1';
	$toggles['toggle-social']      = str_starts_with( $scenario, 'seopress-social-off' ) ? '0' : '1';
	$toggles['toggle-xml-sitemap'] = 'seopress-yoast-no-sitemap' === $scenario ? '0' : '1';
	update_option( 'seopress_toggle', $toggles );
	// Contradicts the defaults of the plugin: the conflict notices have something to say.
	$titles                            = (array) get_option( 'seopress_titles_option_name' );
	$titles['seopress_titles_noindex'] = '1';
	update_option( 'seopress_titles_option_name', $titles );
}

$socialiser = str_ends_with( $scenario, '-is' );
if ( $socialiser ) {
	define( 'IMAGE_SOCIALISER_VERSION', '0.0-stub' );
	eval( 'namespace happyhappy\ImageSocialiser\Generation; class Post_Types { public static function is_supported( $type ) { return true; } }' );
}

wp_set_current_user( 1 );
$index_id   = (int) wp_insert_post( array( 'post_type' => 'hejmicroblog', 'post_status' => 'publish', 'post_content' => 'Index', 'meta_input' => array( '_hejmicroblog_robots' => 'index' ) ) );
$noindex_id = (int) wp_insert_post( array( 'post_type' => 'hejmicroblog', 'post_status' => 'publish', 'post_content' => 'Noindex', 'meta_input' => array( '_hejmicroblog_robots' => 'noindex' ) ) );

// English texts; the site is German.
switch_to_locale( 'en_US' );

$other = array() !== $names || 'forced' === $scenario;
$mode  = $other ? 'other' : ( $seopress && 'seopress-titles-off' !== $scenario ? 'seopress' : 'core' );
hsp_same( $mode, Integration::mode(), 'Mode' );
hsp_same( $names, Integration::other_plugins(), 'Names of the other SEO plugins' );
hsp_same( $slim, Integration::slim_seo_active(), 'Slim SEO recognised' );

$html    = hsp_tab();
$notices = hsp_notices( $html );
$text    = implode( "\n", $notices );
$intro   = (string) strstr( $html, '</p>', true );
$list    = wp_sprintf( '%l', $names );

hsp_check( str_contains( $intro, 'Default indexing of micro posts per post format.' ), 'Intro: first sentence', $intro );
hsp_check( substr_count( $html, '<select' ) >= 9 && ! str_contains( $html, 'disabled' ), 'Selects stay usable' );

$slim_sitemap = 'slim' === $scenario;
hsp_same( ! $other, str_contains( $intro, $intro_robot ), 'Intro: robots tag only where this plugin decides' );
hsp_same( ! $other && ! $slim_sitemap, str_contains( $intro, $intro_map ), 'Intro: sitemaps only where the selection applies' );

if ( $other ) {
	$start = 'forced' === $scenario ? 'Another SEO plugin sets the robots tag of micro posts. ' : $list . ( count( $names ) > 1 ? ' are active. ' : ' is active. ' );
	hsp_check( str_starts_with( $notices[0] ?? '', $start ), 'Notice names the plugin', $text );
	hsp_check( str_contains( $notices[0] ?? '', 'do not change the robots tag' ), 'Notice: robots tag unchanged', $text );
	hsp_same( 'seopress-yoast' === $scenario, str_contains( $text, 'only apply to the sitemap of SEOPress' ), 'Notice: sitemap of SEOPress' );
	hsp_same( 'seopress-yoast' !== $scenario, str_contains( $text, 'only apply to the WordPress sitemap' ), 'Notice: sitemap of WordPress' );
	hsp_check( ! str_contains( $text, 'Slim SEO' ), 'No notice about Slim SEO', $text );
	hsp_check( ! str_contains( $text, 'still lists only' ), 'Old sentence is gone', $text );
} elseif ( $slim ) {
	hsp_same( 1, count( $notices ), 'Slim SEO: one notice' );
	hsp_check( str_starts_with( $text, 'Slim SEO is active, and the indexing set on this page applies.' ), 'Slim SEO: notice', $text );
	hsp_same( $slim_sitemap, str_contains( $text, 'The sitemap comes from Slim SEO' ), 'Slim SEO: sentence about the sitemap only with its sitemap' );
	hsp_check( str_ends_with( $text, 'it applies even if “Index” is selected here.' ), 'Slim SEO: its own noindex', $text );
} elseif ( 'seopress' === $mode ) {
	hsp_check( str_starts_with( $notices[0] ?? '', 'SEOPress is active: these values are passed' ), 'SEOPress: notice as before', $text );
	hsp_check( str_contains( $text, 'SEOPress sets the whole site to noindex' ), 'SEOPress: conflict notice about robots', $text );
} else {
	hsp_same( array(), $notices, 'No notice' );
}
if ( 'seopress' !== $mode ) {
	hsp_check( ! str_contains( $text, 'SEOPress sets the whole site' ) && ! str_contains( $text, 'replaces' ), 'No robots conflicts of SEOPress without its robots tag', $text );
}

// Editor.
$config = Editor::script_config();
hsp_same( $other ? array( 'count' => count( $names ), 'names' => $list ) : null, $config['otherSeo'], 'Editor: other SEO plugins' );
hsp_same( 'seopress' === $mode, $config['seopress'], 'Editor: SEOPress as before' );
hsp_same( '_hejmicroblog_robots', $config['metaRobots'], 'Editor: select stays' );

// Robots tag of WordPress (SEOPress: see render-test.php).
if ( 'seopress' !== $mode ) {
	hsp_same( ! $other, str_contains( hsp_robots( $noindex_id ), 'noindex' ), 'Robots tag: noindex post' );
	hsp_check( ! str_contains( hsp_robots( $index_id ), 'noindex' ), 'Robots tag: index post' );
	if ( $slim ) {
		$GLOBALS['hsp_slim_noindex'] = true;
		hsp_check( str_contains( hsp_robots( $index_id ), 'noindex' ), 'Robots tag: noindex of Slim SEO stays with "index"' );
	}
}

// Social image: field, and the stored value after saving the tab like wp-admin/options.php.
$social_field = str_contains( $html, '>Social image<' );
hsp_same( $seopress && ! str_starts_with( $scenario, 'seopress-social-off' ), $social_field, 'Social image: field only with "Social Networks" of SEOPress' );
hsp_same( $social_field && $socialiser, str_contains( $html, 'name="' . Options::SOCIAL_IMAGE . '"' ), 'Social image: choice only with Image Socialiser' );
update_option( Options::SOCIAL_IMAGE, 'plugin' );
$allowed = $GLOBALS['new_allowed_options'][ SettingsPage::group( SettingsPage::TAB_SEARCH ) ] ?? array();
$request = array( Options::ROBOTS => array( 'image' => 'index' ), Options::ROBOTS_ARCHIVE => 'noindex' );
if ( $social_field && $socialiser ) {
	$request[ Options::SOCIAL_IMAGE ] = 'first_image';
}
foreach ( $allowed as $option ) {
	update_option( $option, $request[ $option ] ?? null );
}
wp_cache_flush();
hsp_same( $social_field && $socialiser ? 'first_image' : 'plugin', get_option( Options::SOCIAL_IMAGE ), 'Social image: stored value after saving the tab' );
hsp_same( 'index', Options::robots()['image'] ?? null, 'Indexing is saved' );
hsp_same( 'noindex', Options::robots_archive(), 'Indexing of the archives is saved' );

// German texts.
restore_previous_locale();
hsp_same( 'de_DE', $site_locale, 'German site' );
$german = implode( "\n", hsp_notices( hsp_tab() ) );
if ( 'forced' === $scenario ) {
	hsp_check( str_starts_with( $german, 'Ein anderes SEO-Plugin' ), 'German notice without a name', $german );
} elseif ( $other ) {
	hsp_check( str_starts_with( $german, wp_sprintf( '%l', $names ) . ( count( $names ) > 1 ? ' sind aktiv. ' : ' ist aktiv. ' ) . 'Stelle Indexierung, Titel und Sitemap' ), 'German notice', $german );
} elseif ( $slim ) {
	hsp_check( str_starts_with( $german, 'Slim SEO ist aktiv, die Indexierung auf dieser Seite gilt trotzdem.' ), 'German notice about Slim SEO', $german );
}

// The next scenario starts clean.
wp_delete_post( $index_id, true );
wp_delete_post( $noindex_id, true );
foreach ( array( Options::SOCIAL_IMAGE, Options::ROBOTS, Options::ROBOTS_ARCHIVE ) as $option ) {
	delete_option( $option );
}

$failures = (int) $GLOBALS['hsp_failures'];
$passes   = (int) $GLOBALS['hsp_passes'];
if ( $failures > 0 ) {
	WP_CLI::error( sprintf( '%d of %d checks failed (%s).', $failures, $failures + $passes, $scenario ), false );
	exit( 1 );
}
WP_CLI::success( sprintf( 'All %d checks passed (%s).', $passes, $scenario ) );
