<?php
/**
 * Tests of bin/migrate-prefix.php with invented data in the form of 1.0.0-beta.2.
 *
 * Runs only in the throwaway WordPress Playground of tests/wordpress/run.sh
 * (pass "migrate"), with HEJ Microblog installed but not loaded, as the
 * script is meant to run. The constant HEJMICROBLOG_TEST_NETWORK tells that
 * the site is a network.
 *
 * Expected: a dry run changes nothing; the run renames everything it should
 * and nothing else; a second run finds nothing; conflicts are reported and
 * nothing is overwritten; after a database error at any write the script
 * stops at once, and the next run ends in the same state as a run without
 * an error.
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

// No strict_types: wp eval-file runs this file through eval().

// phpcs:disable -- Test script, never shipped (.distignore).

if ( ! defined( 'HEJMICROBLOG_TESTS_PLAYGROUND' ) || ! ( defined( 'SQLITE_DB_DROPIN_VERSION' ) || ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) ) ) {
	fwrite( STDERR, "The migration tests run only in the WordPress Playground of tests/wordpress/run.sh (composer test:playground).\n" );
	exit( 1 );
}
if ( defined( 'HEJMICROBLOG_VERSION' ) ) {
	WP_CLI::error( 'Run with --skip-plugins=hej-microblog.' );
}

global $wpdb;

$passes   = 0;
$failures = 0;
$check    = static function ( bool $ok, string $message, string $detail = '' ) use ( &$passes, &$failures ): void {
	if ( $ok ) {
		++$passes;
		return;
	}
	++$failures;
	WP_CLI::warning( 'FAIL: ' . $message . ( '' === $detail ? '' : "\n  " . substr( $detail, 0, 3000 ) ) );
};
$same     = static fn( $expected, $actual, string $message ) => $check( $expected === $actual, $message, 'expected ' . var_export( $expected, true ) . "\n  got " . var_export( $actual, true ) );

$network = defined( 'HEJMICROBLOG_TEST_NETWORK' );
WP_CLI::log( 'Migration tests' . ( $network ? ' – network' : '' ) );

/*
 * Runs the script in this process. Its class can be declared only once, so every run gets a copy with another name.
 */
$fail_at  = 0;      // Number of the write that fails, 0 for none.
$fail_sql = '';     // Or: the first query that contains this text fails.
$writes   = 0;
$failed   = false;
$late     = 0;      // Writes after the failure.
$active   = false;
add_filter(
	'query',
	static function ( $sql ) use ( &$fail_at, &$fail_sql, &$writes, &$failed, &$late, &$active ) {
		if ( ! $active ) {
			return $sql;
		}
		$write = 1 === preg_match( '/^\s*(UPDATE|INSERT|DELETE|REPLACE|DROP|ALTER|CREATE|TRUNCATE)\b/i', $sql );
		if ( $write && $failed ) {
			++$late;
		}
		$writes += $write ? 1 : 0;
		if ( ! $failed && ( ( $write && $writes === $fail_at ) || ( '' !== $fail_sql && str_contains( $sql, $fail_sql ) ) ) ) {
			$failed = true;
			return "UPDATE table_that_is_missing SET a = 'x' WHERE b = 1";
		}
		return $sql;
	}
);
$source  = (string) file_get_contents( '/bin-src/migrate-prefix.php' );
$migrate = static function ( string $arguments, int $at = 0, string $sql = '' ) use ( &$source, $network, &$fail_at, &$fail_sql, &$writes, &$failed, &$late, &$active ): array {
	static $number = 0;
	++$number;
	$file = sys_get_temp_dir() . "/migrate-$number.php";
	file_put_contents( $file, str_replace( 'Prefix_Migration', 'Prefix_Migration_' . $number, $source ) );

	list( $fail_at, $fail_sql, $writes, $failed, $late, $active ) = array( $at, $sql, 0, false, 0, true );
	$result = WP_CLI::runcommand(
		'eval-file ' . $file . ' ' . trim( $arguments . ( $network && ! str_contains( $arguments, 'alone' ) ? ' network' : '' ) ) . ' --use-include',
		array( 'launch' => false, 'return' => 'all', 'exit_error' => false )
	);
	$active = false;
	unlink( $file );
	wp_cache_flush();

	return array( (int) $result->return_code, $result->stdout . "\n" . $result->stderr );
};

/*
 * Tables as they are, to compare and to put back.
 */
$tables   = array( $wpdb->posts, $wpdb->postmeta, $wpdb->options, $wpdb->term_relationships, $wpdb->usermeta );
if ( $network ) {
	$tables[] = $wpdb->sitemeta;
	switch_to_blog( 2 );
	array_push( $tables, $wpdb->posts, $wpdb->postmeta, $wpdb->options );
	restore_current_blog();
}
$snapshot = static function () use ( $tables ): array {
	global $wpdb;
	$rows = array();
	foreach ( $tables as $table ) {
		$rows[ $table ] = $wpdb->get_results( "SELECT * FROM `$table`", ARRAY_A );
	}
	return $rows;
};
$state    = static function () use ( $snapshot ): array {
	$rows = $snapshot();
	foreach ( $rows as $table => $list ) {
		$rows[ $table ] = array_map( 'serialize', $list );
		sort( $rows[ $table ] );
	}
	return $rows;
};
$restore  = static function ( array $rows ) use ( $snapshot ): void {
	global $wpdb;
	$now = $snapshot();
	foreach ( $rows as $table => $list ) {
		$key = array_key_first( $list[0] );
		if ( 'object_id' === $key ) {
			continue; // The script never touches term relationships.
		}
		$old    = array_column( $now[ $table ], null, $key );
		$wanted = array_column( $list, null, $key );
		foreach ( array_keys( array_diff_key( $old, $wanted ) ) as $row_id ) {
			$wpdb->delete( $table, array( $key => $row_id ) );
		}
		foreach ( $wanted as $row_id => $row ) {
			if ( ! isset( $old[ $row_id ] ) ) {
				$wpdb->insert( $table, $row );
			} elseif ( $old[ $row_id ] !== $row ) {
				$wpdb->update( $table, $row, array( $key => $row_id ) );
			}
		}
	}
	wp_cache_flush();
};

/*
 * Old data. Written directly: the old post type is not registered.
 */
$post   = static function ( array $fields ) use ( $wpdb ): int {
	$wpdb->insert(
		$wpdb->posts,
		$fields + array(
			'post_author' => 1, 'post_date' => '2026-03-04 05:06:07', 'post_date_gmt' => '2026-03-04 04:06:07', 'post_modified' => '2026-04-05 06:07:08', 'post_modified_gmt' => '2026-04-05 04:07:08',
			'post_content' => '', 'post_title' => '', 'post_excerpt' => '', 'post_status' => 'publish', 'post_name' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '', 'post_type' => 'post', 'guid' => '',
		)
	);
	return (int) $wpdb->insert_id;
};
$meta   = static function ( int $id, string $key, $value ) use ( $wpdb ): int {
	$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => $key, 'meta_value' => maybe_serialize( $value ) ) );
	return (int) $wpdb->insert_id;
};
$option = static function ( string $name, $value ) use ( $wpdb ): void {
	$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) );
	$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => maybe_serialize( $value ), 'autoload' => 'on' ) );
};
$user   = static function ( string $key, $value ) use ( $wpdb ): void {
	$wpdb->delete( $wpdb->usermeta, array( 'user_id' => 1, 'meta_key' => $key ) );
	$wpdb->insert( $wpdb->usermeta, array( 'user_id' => 1, 'meta_key' => $key, 'meta_value' => maybe_serialize( $value ) ) );
};
$content = static fn( int $id ): string => (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $id ) );
$value   = static fn( int $id ) => maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_id = %d", $id ) ) );
$stored  = static fn( string $name ) => maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ) );
$options = static fn( string $prefix ): array => $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", $wpdb->esc_like( $prefix ) . '%' ) );

const PRIVATE_TEXT  = 'Geheimer-Beitragstext';
const PRIVATE_PLACE = 'Verborgener-Ort';
const PRIVATE_LAT   = '47.123987';

$seed_site = static function () use ( $post, $meta, $option ): array {
	$id = array();
	$id['micro']   = $post( array( 'post_type' => 'hej_micro', 'post_name' => '1772600767', 'guid' => 'https://example.org/?post_type=hej_micro&p=1', 'post_content' => PRIVATE_TEXT ) );
	$id['draft']   = $post( array( 'post_type' => 'hej_micro', 'post_status' => 'draft' ) );
	$id['trash']   = $post( array( 'post_type' => 'hej_micro', 'post_status' => 'trash', 'post_name' => '1772600768__trashed' ) );
	$id['image']   = $post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => $id['micro'] ) );
	$meta( $id['micro'], '_hej_micro_show_exif', 'show' );
	$meta( $id['micro'], '_hej_micro_slug_locked', '1' );
	$meta( $id['micro'], 'geo_public', '1' );
	$meta( $id['micro'], 'geo_address', PRIVATE_PLACE );
	$meta( $id['draft'], 'geo_public', '1' );
	$meta( $id['draft'], 'geo_public', '0' );
	$id['gps'] = $meta( $id['image'], '_hej_micro_gps', array( 'latitude' => (float) PRIVATE_LAT, 'longitude' => 8.5, 'place' => array( 'city' => PRIVATE_PLACE ) ) );
	$meta( $id['image'], '_hej_micro_gps_status', 'removed' );
	$option( 'hej_micro_slug', 'notes' );
	$option( 'hej_micro_robots', array( 'image' => 'index' ) );
	$option( 'hej_micro_show_exif', '1' );
	$option( 'hej_micro_rewrite_state', '1.0.0-beta.2|notes' );
	$option( 'rewrite_rules', array( 'notes/?$' => 'index.php?post_type=hej_micro' ) );
	$option( '_transient_hej_micro_activation_check', '1' );
	$option( '_transient_timeout_hej_micro_activation_check', '1' );
	return $id;
};

$id = $seed_site();

// Content: a page with every kind of name, and a revision of it.
$page_old = '<!-- wp:query {"query":{"postType":"hej_micro","perPage":3},"className":"hej-micro-feed"} --><div class="wp-block-query hej-micro-feed"><!-- wp:hej-micro/format-nav {"className":"mine hej-micro-format-nav\u002d\u002dwide","style":{"css":"\u002d\u002dhej-micro-icon-size:2em"}} /--><!-- wp:hej-micro/comments-link /--></div><!-- /wp:query -->'
	. '<!-- wp:navigation-link {"label":"hej_micro","type":"hej_micro","kind":"post-type"} /--><!-- wp:hej-location/map {"postTypes":["post","hej_micro"]} /-->'
	. '<p id="hej-micro-entry" style="--hej-micro-slider-gap: 1px" class="hej-micro-slider__track hej-micro-mine my-hej-micro-slider">The class hej-micro-slider and hej_micro {micro_title} stay &lt;here&gt;.</p><div data-hej-micro-slider data-micro-format="image"></div><a href="/hej-micro-camera/">a</a>'
	. '[hejlocation_map post_types="post,hej_micro" density="fine"] [hejlocation_map post_types=\'hej_micro , page\'] [hejlocation_map post_types=hej_micro] [hejlocation_map post_types="hej_micro_x,my-hej_micro" label="hej_micro"] [other post_types="hej_micro"]'
	. '<!-- wp:shortcode {"text":"[hejlocation_map post_types=\u0022post,hej_micro\u0022]","more":"[hejlocation_map post_types=\"hej_micro,post\"]"} /-->'
	. '<style>.hej-micro-camera > b, .hej-micro-mine { color: red }</style>';
$page_new = '<!-- wp:query {"query":{"postType":"hejmicroblog","perPage":3},"className":"hej-microblog-feed"} --><div class="wp-block-query hej-microblog-feed"><!-- wp:hej-microblog/format-nav {"className":"mine hej-microblog-format-nav\u002d\u002dwide","style":{"css":"\u002d\u002dhej-microblog-icon-size:2em"}} /--><!-- wp:hej-microblog/comments-link /--></div><!-- /wp:query -->'
	. '<!-- wp:navigation-link {"label":"hej_micro","type":"hejmicroblog","kind":"post-type"} /--><!-- wp:hej-location/map {"postTypes":["post","hejmicroblog"]} /-->'
	. '<p id="hej-microblog-entry" style="--hej-microblog-slider-gap: 1px" class="hej-microblog-slider__track hej-micro-mine my-hej-micro-slider">The class hej-micro-slider and hej_micro {micro_title} stay &lt;here&gt;.</p><div data-hej-microblog-slider data-micro-format="image"></div><a href="/hej-micro-camera/">a</a>'
	. '[hejlocation_map post_types="post,hejmicroblog" density="fine"] [hejlocation_map post_types=\'hejmicroblog , page\'] [hejlocation_map post_types=hejmicroblog] [hejlocation_map post_types="hej_micro_x,my-hej_micro" label="hej_micro"] [other post_types="hej_micro"]'
	. '<!-- wp:shortcode {"text":"[hejlocation_map post_types=\u0022post,hejmicroblog\u0022]","more":"[hejlocation_map post_types=\"hejmicroblog,post\"]"} /-->'
	. '<style>.hej-microblog-camera > b, .hej-micro-mine { color: red }</style>';
$id['page']     = $post( array( 'post_type' => 'page', 'post_name' => 'migrate-page', 'post_content' => $page_old ) );
$id['revision'] = $post( array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => $id['page'], 'post_content' => $page_old ) );
$id['block']    = $post( array( 'post_type' => 'wp_block', 'post_name' => 'migrate-block', 'post_content' => '<!-- wp:hej-micro/location {"display":"address"} /-->' ) );
$id['part']     = $post( array( 'post_type' => 'wp_template_part', 'post_name' => 'migrate-part', 'post_content' => '<!-- wp:hej-micro/camera-data /-->' ) );
$id['single']   = $post( array( 'post_type' => 'wp_template', 'post_name' => 'single-hej_micro', 'post_content' => '<!-- wp:hej-micro/format /-->' ) );
$id['archive']  = $post( array( 'post_type' => 'wp_template', 'post_name' => 'archive-hej_micro' ) );
$id['one']      = $post( array( 'post_type' => 'wp_template', 'post_name' => 'single-hej_micro-1772600767' ) );
$id['foreign']  = $post( array( 'post_type' => 'wp_template', 'post_name' => 'single-hej_micro_x' ) );
$id['css']      = $post( array( 'post_type' => 'custom_css', 'post_name' => 'migrate', 'post_content' => ".hej-micro-slider > img { gap: var(--hej-micro-slider-gap) }\n.wp-block-hej-micro-format {}" ) );
$id['styles']   = $post( array( 'post_type' => 'wp_global_styles', 'post_name' => 'migrate-styles', 'post_content' => '{"styles":{"blocks":{"hej-micro\/format":{"css":"color:red"},"hej-micro/format-nav":{}},"css":".hej-micro-entry{}"}}' ) );
$acf            = serialize( array( 'location' => array( array( 'param' => 'post_type', 'value' => 'hej_micro' ) ) ) );
$id['acf']      = $post( array( 'post_type' => 'acf-field-group', 'post_name' => 'migrate-acf', 'post_content' => $acf ) );
wp_set_object_terms( $id['single'], 'twentytwentyfive', 'wp_theme' );

// Menus.
$id['item']   = $meta( $post( array( 'post_type' => 'nav_menu_item' ) ), '_menu_item_object', 'hej_micro' );
$id['item2']  = $meta( $post( array( 'post_type' => 'nav_menu_item' ) ), '_menu_item_object', 'page' );

// Bricks: signed code with the hash of its text, conditions, loops, tags, classes.
$signed = "<?php echo hej_microblog_get_location( get_the_ID() )['text']; // {micro_title} hej-micro-camera";
$bricks = static fn( bool $new ): array => array(
	array( 'id' => 'aaaaaa', 'name' => 'container', 'settings' => array( 'hasLoop' => true, 'query' => array( 'objectType' => 'post', 'post_type' => array( 'post', $new ? 'hejmicroblog' : 'hej_micro' ) ), '_cssClasses' => $new ? 'hej-microblog-entry h-entry' : 'hej-micro-entry h-entry', '_cssCustom' => $new ? '%root% .hej-microblog-slider { --hej-microblog-slider-gap: 1px }' : '%root% .hej-micro-slider { --hej-micro-slider-gap: 1px }' ) ),
	array( 'id' => 'bbbbbb', 'name' => 'text', 'settings' => array( 'text' => $new ? '<p class="hej-microblog-camera">{hejmicroblog_camera} – {hejmicroblog_title:20} {hejmicroblog_format_label:strtoupper:3} {micro_unknown} {micro_titles} {micro_camera_bodyx} ü</p>' : '<p class="hej-micro-camera">{micro_camera} – {micro_title:20} {micro_format_label:strtoupper:3} {micro_unknown} {micro_titles} {micro_camera_bodyx} ü</p>' ) ),
	array( 'id' => 'cccccc', 'name' => 'code', 'settings' => array( 'executeCode' => true, 'code' => $GLOBALS['signed'], 'signature' => wp_hash( $GLOBALS['signed'] ), '_cssClasses' => $new ? 'hej-microblog-camera' : 'hej-micro-camera', '_conditions' => array( array( array( 'key' => $new ? 'hejmicroblog_post_format' : 'hej_micro_post_format', 'value' => 'image' ) ) ) ) ),
	array( 'id' => 'dddddd', 'name' => 'div', 'settings' => array( 'query' => array( 'useQueryEditor' => true, 'queryEditor' => "return array( 'post_type' => 'hej_micro' );", 'signature' => wp_hash( "return array( 'post_type' => 'hej_micro' );" ) ) ) ),
	array( 'id' => 'eeeeee', 'name' => 'hejlocation-map', 'settings' => array( 'postTypes' => array( $new ? 'hejmicroblog' : 'hej_micro' ) ) ),
	array( 'id' => 'ffffff', 'name' => 'shortcode', 'settings' => array( 'shortcode' => $new ? '[hejlocation_map post_types="page, hejmicroblog"]' : '[hejlocation_map post_types="page, hej_micro"]' ) ),
);
$GLOBALS['signed'] = $signed;
$id['bricks_post'] = $post( array( 'post_type' => 'bricks_template', 'post_name' => 'migrate-bricks' ) );
$id['bricks']      = $meta( $id['bricks_post'], '_bricks_page_content_2', $bricks( false ) );
$id['conditions']  = $meta( $id['bricks_post'], '_bricks_template_settings', array( 'templateConditions' => array( array( 'main' => 'postType', 'postType' => array( 'hej_micro' ) ) ), 'templatePreviewPostType' => 'hej_micro' ) );
$option( 'bricks_global_settings', array( 'postTypes' => array( 'page', 'hej_micro' ), 'customCss' => '.hej-micro-camera{}', 'customScriptsHeader' => '<script>document.querySelector(".hej-micro-slider")</script>' ) );
$option( 'bricks_global_classes', array( array( 'id' => 'x', 'name' => 'hej-micro-slider__track', 'settings' => array( '_cssCustom' => '.hej-micro-slider__track{}' ) ) ) );

// Other plugins.
$option( 'seopress_titles_option_name', array( 'seopress_titles_single_titles' => array( 'post' => array( 'title' => 'x' ), 'hej_micro' => array( 'title' => '%%post_title%%', 'noindex' => '1' ) ) ) );
$option( 'seopress_xml_sitemap_option_name', array( 'seopress_xml_sitemap_post_types_list' => array( 'hej_micro' => array( 'include' => '1' ) ) ) );
$option( 'activitypub_support_post_types', array( 'post', 'hej_micro' ) );
$option( 'image_socialiser_post_types', array( 'hej_micro' ) );
$option( 'image_socialiser_cpt_templates', array( 'hej_micro' => 'photo' ) );
$option( 'hejlocation_settings', array( 'post_types' => array( 'post', 'hej_micro' ), 'glance' => true ) );
$option( 'widget_hejlocation_map', array( 2 => array( 'title' => 'hej_micro posts', 'post_types' => array( 'hej_micro' ) ), '_multiwidget' => 1 ) );
$option( 'widget_block', array( 7 => array( 'content' => '<!-- wp:hej-micro/format-nav /-->[hejlocation_map post_types="post,hej_micro"]' ), '_multiwidget' => 1 ) );
$option( 'unrelated_option', array( 'type' => 'hej_micro' ) );

// Users.
$user( 'closedpostboxes_hej_micro', array( 'x' ) );
$user( 'manageedit-hej_microcolumnshidden', array( 'hej_micro_format', 'date' ) );
$user( 'manageuploadcolumnshidden', array( 'hej_micro_gps' ) );
$user( 'edit_hej_micro_per_page', '50' );
$user( 'metaboxhidden_nav-menus', array( 'add-post-type-hej_micro', 'add-post_tag' ) );
$user( $wpdb->prefix . 'persisted_preferences', array( 'core' => array( 'openPanels' => array( 'hej-micro-gps-prepublish/x', 'post-status' ), 'pinnedItems' => array( 'hej-micro-sidebar/hej-micro-sidebar' => true ) ) ) );

if ( $network ) {
	switch_to_blog( 2 );
	$second = $seed_site();
	restore_current_blog();
	$wpdb->insert( $wpdb->sitemeta, array( 'site_id' => 1, 'meta_key' => 'image_socialiser_network_post_types', 'meta_value' => serialize( array( 'hej_micro' ) ) ) );
}
wp_cache_flush();

$old_rows  = $snapshot();
$old_state = $state();
$no_leak   = static function ( string $output, string $message ) use ( $check ): void {
	$check( ! str_contains( $output, PRIVATE_TEXT ) && ! str_contains( $output, PRIVATE_PLACE ) && ! str_contains( $output, substr( PRIVATE_LAT, 0, 5 ) ), $message . ': no content, places or coordinates in the output', $output );
};

WP_CLI::log( '— Arguments' );
list( $code, $output ) = $migrate( 'rnu alone' );
$same( 1, $code, 'Unknown argument: exit code 1' );
if ( ! $network ) {
	$same( 1, $migrate( 'network' )[0], 'network on a single site: exit code 1' );
}
$same( $old_state, $state(), 'Wrong arguments change nothing' );

WP_CLI::log( '— Dry run' );
list( $code, $dry ) = $migrate( '' );
$same( 0, $code, 'Dry run: exit code 0' );
$same( 0, $writes, 'Dry run: no write query' );
$check( $old_state === $state(), 'Dry run changes nothing' );
$no_leak( $dry, 'Dry run' );
$same( 2, substr_count( $dry, 'signed code' ), 'Dry run reports both signed fields' );
$left = static fn( string $output ): array => array_values( array_filter( array_map( 'trim', explode( "\n", $output ) ), static fn( string $line ): bool => str_contains( $line, ' – ' ) && str_contains( $line, ': ' ) ) );

WP_CLI::log( '— Run' );
list( $code, $output ) = $migrate( 'run' );
$total = $writes;
$same( 0, $code, 'Run: exit code 0' );
$check( ! str_contains( $output, 'DIFFERENT' ) && str_contains( $output, 'all figures match' ), 'Run: figures match', $output );
$no_leak( $output, 'Run' );
$same( $left( $dry ), $left( $output ), 'The dry run predicts what the run leaves' );
$new_state = $state();

$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id['micro'] ), ARRAY_A );
$old = array_column( $old_rows[ $wpdb->posts ], null, 'ID' )[ $id['micro'] ];
$same( 'hejmicroblog', $row['post_type'], 'Post type' );
$same( array( 'post_type' => 'hejmicroblog' ), array_diff_assoc( $row, $old ), 'Post: ID, slug, dates, guid and content unchanged' );
$same( '0', (string) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'hej_micro'" ), 'No post with the old type, any status' );
$same( array(), $wpdb->get_col( "SELECT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_hej\_micro\_%'" ), 'No old meta key' );
$same( array( 'latitude' => (float) PRIVATE_LAT, 'longitude' => 8.5, 'place' => array( 'city' => PRIVATE_PLACE ) ), get_post_meta( $id['image'], '_hejmicroblog_gps', true ), 'GPS data of the attachment' );
$same( array( 'hejmicroblog_robots', 'hejmicroblog_show_exif', 'hejmicroblog_slug' ), $options( 'hejmicroblog_' ), 'Own options, no state and no marker' );
$same( array(), array_merge( $options( 'hej_micro_' ), $options( 'rewrite_rules' ), $options( '_transient_hej_micro_' ), $options( '_transient_timeout_hej_micro_' ) ), 'Old options, transients and rewrite rules gone' );
$same( 'notes', $stored( 'hejmicroblog_slug' ), 'Value of an option' );

$same( $page_new, $content( $id['page'] ), 'Content of a page' );
$same( $page_new, $content( $id['revision'] ), 'Content of a revision' );
$same( '<!-- wp:hej-microblog/location {"display":"address"} /-->', $content( $id['block'] ), 'Synced pattern' );
$same( '<!-- wp:hej-microblog/camera-data /-->', $content( $id['part'] ), 'Template part' );
$same( '<!-- wp:hej-microblog/format /-->', $content( $id['single'] ), 'Template' );
$same( ".hej-microblog-slider > img { gap: var(--hej-microblog-slider-gap) }\n.wp-block-hej-microblog-format {}", $content( $id['css'] ), 'Additional CSS' );
$same( '{"styles":{"blocks":{"hej-microblog\/format":{"css":"color:red"},"hej-microblog/format-nav":{}},"css":".hej-microblog-entry{}"}}', $content( $id['styles'] ), 'Global styles' );
$same( $acf, $content( $id['acf'] ), 'Serialized content of another plugin unchanged' );
$check( str_contains( $output, '.post_content: hej_micro… – ' ) && 1 === preg_match( '/post_content: hej_micro….*\b' . $id['acf'] . '\b/u', $output ), 'Serialized content of another plugin reported', $output );
$slugs = array();
foreach ( array( 'single', 'archive', 'one', 'foreign' ) as $name ) {
	$slugs[] = $wpdb->get_var( $wpdb->prepare( "SELECT post_name FROM {$wpdb->posts} WHERE ID = %d", $id[ $name ] ) );
}
$same( array( 'single-hejmicroblog', 'archive-hejmicroblog', 'single-hejmicroblog-1772600767', 'single-hej_micro_x' ), $slugs, 'Template slugs' );
$same( array( 'hejmicroblog', 'page' ), array( $value( $id['item'] ), $value( $id['item2'] ) ), 'Menu items' );

$same( $bricks( true ), $value( $id['bricks'] ), 'Bricks page data: loops, tags with modifiers, classes, CSS, conditions; code unchanged' );
$elements = $value( $id['bricks'] );
$same( wp_hash( $elements[2]['settings']['code'] ), $elements[2]['settings']['signature'], 'Signature of the code still valid' );
$same( wp_hash( $elements[3]['settings']['query']['queryEditor'] ), $elements[3]['settings']['query']['signature'], 'Signature of the query still valid' );
$same( array( 'templateConditions' => array( array( 'main' => 'postType', 'postType' => array( 'hejmicroblog' ) ) ), 'templatePreviewPostType' => 'hejmicroblog' ), $value( $id['conditions'] ), 'Bricks template conditions' );
$same( array( 'postTypes' => array( 'page', 'hejmicroblog' ), 'customCss' => '.hej-microblog-camera{}', 'customScriptsHeader' => '<script>document.querySelector(".hej-micro-slider")</script>' ), $stored( 'bricks_global_settings' ), 'Bricks settings, script unchanged' );
$same( 'hej-microblog-slider__track', $stored( 'bricks_global_classes' )[0]['name'], 'Bricks global class' );

$same( array( 'post', 'hejmicroblog' ), array_keys( $stored( 'seopress_titles_option_name' )['seopress_titles_single_titles'] ), 'SEOPress titles: array key, same order' );
$same( array( 'hejmicroblog' => array( 'include' => '1' ) ), $stored( 'seopress_xml_sitemap_option_name' )['seopress_xml_sitemap_post_types_list'], 'SEOPress sitemap' );
$same( array( 'post', 'hejmicroblog' ), $stored( 'activitypub_support_post_types' ), 'ActivityPub' );
$same( array( array( 'hejmicroblog' ), array( 'hejmicroblog' => 'photo' ) ), array( $stored( 'image_socialiser_post_types' ), $stored( 'image_socialiser_cpt_templates' ) ), 'Image Socialiser' );
$same( array( 'post_types' => array( 'post', 'hejmicroblog' ), 'glance' => true ), $stored( 'hejlocation_settings' ), 'HEJ Location settings' );
$same( array( 'title' => 'hej_micro posts', 'post_types' => array( 'hejmicroblog' ) ), $stored( 'widget_hejlocation_map' )[2], 'HEJ Location widget, title unchanged' );
$same( '<!-- wp:hej-microblog/format-nav /-->[hejlocation_map post_types="post,hejmicroblog"]', $stored( 'widget_block' )[7]['content'], 'Block widget with a list in a shortcode' );
$same( array( 'type' => 'hej_micro' ), $stored( 'unrelated_option' ), 'Option of an unknown plugin unchanged' );
$check( str_contains( $output, '[unrelated_option]' ), 'Option of an unknown plugin reported', $output );
$check( ! str_contains( $output, '.guid' ), 'guid not reported' );

$same( array( 'x' ), get_user_meta( 1, 'closedpostboxes_hejmicroblog', true ), 'User: meta boxes' );
$same( array( 'hejmicroblog_format', 'date' ), get_user_meta( 1, 'manageedit-hejmicroblogcolumnshidden', true ), 'User: columns' );
$same( array( 'hejmicroblog_gps' ), get_user_meta( 1, 'manageuploadcolumnshidden', true ), 'User: columns of the media library' );
$same( '50', get_user_meta( 1, 'edit_hejmicroblog_per_page', true ), 'User: posts per page' );
$same( array( 'add-post-type-hejmicroblog', 'add-post_tag' ), get_user_meta( 1, 'metaboxhidden_nav-menus', true ), 'User: menu boxes' );
$same( array( 'core' => array( 'openPanels' => array( 'hej-microblog-gps-prepublish/x', 'post-status' ), 'pinnedItems' => array( 'hej-microblog-sidebar/hej-microblog-sidebar' => true ) ) ), get_user_meta( 1, $wpdb->prefix . 'persisted_preferences', true ), 'User: editor preferences' );
if ( $network ) {
	switch_to_blog( 2 );
	$same( array( '3', array( 'hejmicroblog_robots', 'hejmicroblog_show_exif', 'hejmicroblog_slug' ) ), array( (string) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'hejmicroblog'" ), $options( 'hejmicroblog_' ) ), 'Second site' );
	restore_current_blog();
	$same( serialize( array( 'hejmicroblog' ) ), $wpdb->get_var( "SELECT meta_value FROM {$wpdb->sitemeta} WHERE meta_key = 'image_socialiser_network_post_types'" ), 'Site option of Image Socialiser' );
}

WP_CLI::log( '— Second run' );
list( $code, $output ) = $migrate( 'run' );
$same( 0, $code, 'Second run: exit code 0' );
$same( 0, $writes, 'Second run: no write query' );
$check( str_contains( $output, 'nothing to do' ) && 0 === preg_match( '/^\s+\d+  \w/m', $output ), 'Second run: nothing to do', $output );
$check( $new_state === $state(), 'Second run changes nothing' );

WP_CLI::log( '— Conflicts' );
$restore( $old_rows );
$check( $old_state === $state(), 'Old data restored' );
$post( array( 'post_type' => 'hejmicroblog', 'post_name' => '1772600767', 'post_content' => 'new' ) );
$option( 'hejmicroblog_slug', 'taken' );
$option( 'activitypub_support_post_types', array( 'post' ) );
$option( 'seopress_titles_option_name', array( 'seopress_titles_single_titles' => array( 'hej_micro' => array( 'title' => 'old' ), 'hejmicroblog' => array( 'title' => 'new' ) ) ) );
$meta( $id['micro'], '_hejmicroblog_show_exif', 'hide' );
$taken_template = $post( array( 'post_type' => 'wp_template', 'post_name' => 'single-hejmicroblog', 'post_content' => 'new' ) );
wp_set_object_terms( $taken_template, 'twentytwentyfive', 'wp_theme' );
wp_cache_flush();
$same( 1, $migrate( '' )[0], 'Dry run with conflicts: exit code 1' );
list( $code, $output ) = $migrate( 'run' );
$same( 1, $code, 'Run with conflicts: exit code 1' );
$same( 5, substr_count( $output, 'Conflict: ' ), 'Five conflicts reported' );
$no_leak( $output, 'Conflicts' );
$same( array( 'taken', 'notes' ), array( $stored( 'hejmicroblog_slug' ), $stored( 'hej_micro_slug' ) ), 'Conflict: existing option kept, old one still there' );
$same( array( 'hide', 'show' ), array( get_post_meta( $id['micro'], '_hejmicroblog_show_exif', true ), get_post_meta( $id['micro'], '_hej_micro_show_exif', true ) ), 'Conflict: existing meta kept' );
$same( 'hej_micro', $wpdb->get_var( $wpdb->prepare( "SELECT post_type FROM {$wpdb->posts} WHERE ID = %d", $id['micro'] ) ), 'Conflict: post with a taken slug stays' );
$same( array( 'old', 'new' ), array_column( $stored( 'seopress_titles_option_name' )['seopress_titles_single_titles'], 'title' ), 'Conflict: both entries of an option kept' );
$same( 'hejmicroblog', $wpdb->get_var( $wpdb->prepare( "SELECT post_type FROM {$wpdb->posts} WHERE ID = %d", $id['draft'] ) ), 'Conflict: the rest is migrated' );

WP_CLI::log( sprintf( '— Runs that break off (%d writes)', $total ) );
wp_delete_object_term_relationships( $taken_template, 'wp_theme' );
// Every position of the first writes, of the last ones and a sample between them.
$positions = array_values( array_unique( array_merge( range( 1, 4 ), range( 5, $total - 5, $network ? 12 : 5 ), range( $total - 4, $total ) ) ) );
foreach ( $positions as $position ) {
	$restore( $old_rows );
	list( $code, $output ) = $migrate( 'run', $position );
	$message = sprintf( 'Error at write %d of %d', $position, $total );
	$check( 1 === $code && $failed && 0 === $late, $message . ': exit code 1, nothing written afterwards', "code $code, late $late\n" . $output );
	$check( 1 === preg_match( '/Stopped at the step "[^"]+" of site \d+, table \w+: .*missing/', $output ) && ! str_contains( $output, 'Success' ), $message . ': clear message', $output );
	$no_leak( $output, $message );
	list( $code, $output ) = $migrate( 'run' );
	$check( 0 === $code && ! str_contains( $output, 'Conflict' ) && ! str_contains( $output, 'DIFFERENT' ), $message . ': the next run finishes without conflict', $output );
	$now = $state();
	$check( $new_state === $now, $message . ': same state as a run without an error', (string) wp_json_encode( array_map( static fn( $a, $b ) => array_slice( array_merge( array_diff( $a, $b ), array_diff( $b, $a ) ), 0, 4 ), $new_state, $now ) ) );
	$migrate( 'run' );
	$same( 0, $writes, $message . ': the run after that finds nothing' );
}

// Two errors in a row, and errors while reading.
$restore( $old_rows );
$migrate( 'run', 6 );
$same( 1, $migrate( 'run', 9 )[0], 'Second error in a row: exit code 1' );
$same( 0, $migrate( 'run' )[0], 'Third run finishes' );
$check( $new_state === $state(), 'Third run: same state as a run without an error' );
foreach ( array( 'post_status, post_name', '_bricks', 'DESCRIBE' ) as $sql ) {
	$restore( $old_rows );
	list( $code, $output ) = $migrate( 'run', 0, $sql );
	$check( 1 === $code && $failed && 0 === $late && str_contains( $output, 'Stopped at the step' ), 'Error while reading (' . $sql . '): stops', $output );
	$same( 0, $migrate( 'run' )[0], 'Error while reading: the next run finishes' );
	$check( $new_state === $state(), 'Error while reading: same state as a run without an error' );
}
$restore( $old_rows );
list( $code, $output ) = $migrate( '', 0, 'post_status, post_name' );
$check( 1 === $code && $old_state === $state(), 'Error in a dry run: exit code 1, nothing changed', $output );

WP_CLI::log( '— Old version' );
$current = $source;
$folder  = sys_get_temp_dir() . '/old-files';
mkdir( $folder . '/src', 0777, true );
file_put_contents( $folder . '/hej-microblog.php', "<?php const HEJ_MICROBLOG_VERSION = '1.0.0-beta.2';" );
file_put_contents( $folder . '/src/PostType.php', "<?php const NAME = 'hej_micro';" );
$source = str_replace( "WP_PLUGIN_DIR . '/hej-microblog/'", "'$folder/'", $source, $replaced );
$same( 1, $replaced, 'Path of the plugin files replaced for the test' );
list( $code, $output ) = $migrate( 'run' );
$check( 1 === $code && 0 === $writes && str_contains( $output, 'have the old prefix' ), 'Old plugin files: stops', $output );
$source = $current;
eval( 'namespace HejChris\\Microblog; class Plugin {}' );
list( $code, $output ) = $migrate( 'run' );
$check( 1 === $code && 0 === $writes && str_contains( $output, 'old version' ), 'Classes of an old version are loaded, e.g. by a theme: stops', $output );
define( 'HEJ_MICROBLOG_VERSION', '1.0.0-beta.2' );
list( $code, $output ) = $migrate( 'run' );
$check( 1 === $code && 0 === $writes && str_contains( $output, 'old version' ), 'An old version is loaded: stops', $output );

if ( $failures > 0 ) {
	WP_CLI::error( sprintf( '%d of %d checks failed.', $failures, $failures + $passes ) );
}
WP_CLI::success( sprintf( 'All %d checks passed (migration%s).', $passes, $network ? ', network' : '' ) );
