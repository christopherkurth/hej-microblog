<?php
/**
 * Moves the data of HEJ Microblog 1.0.0-beta.2 and older to the names of 1.0.0-rc.1 (development only).
 *
 * 1.0.0-rc.1 uses the prefix hejmicroblog_ everywhere (post type, meta,
 * options, blocks, Bricks tags …) and has no code for the old names. This
 * script renames the stored data of existing sites:
 *
 *   wp eval-file bin/migrate-prefix.php --use-include --skip-plugins=hej-microblog              dry run, this site
 *   wp eval-file bin/migrate-prefix.php network --use-include --skip-plugins=hej-microblog      dry run, all sites
 *   wp eval-file bin/migrate-prefix.php run --use-include --skip-plugins=hej-microblog          writes, this site
 *   wp eval-file bin/migrate-prefix.php run network --use-include --skip-plugins=hej-microblog  writes, all sites
 *
 * It uses nothing of the plugin, so it runs while the plugin is not loaded:
 * right after the files were replaced and before the first normal request.
 * The order is in readme.md, "Update from 1.0.0-beta.2 or older".
 *
 * - Nothing that exists under its new name is overwritten, only reported.
 * - Rows are written directly, one by one, so no save hook runs (federation,
 *   search engines, modified dates).
 * - The first database error stops the script with exit code 1. Every step
 *   looks only at what still has an old name, so running the script again
 *   goes on where it stopped.
 * - Each site gets a comparison of the figures before and after; a difference
 *   or a conflict ends with exit code 1. A second run finds nothing to do.
 * - At the end all tables are searched for old names. The report names the
 *   place, never the content.
 *
 * This file is not part of the release ZIP (.distignore).
 *
 * @package hej-microblog
 * @since   1.0.0-rc.1
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Build;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

// The whole file works on foreign keys of other tables and on single rows by
// design: $wpdb with names built from $wpdb and the constants below.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery

/**
 * Renames the stored data from the old to the new names.
 *
 * @since 1.0.0-rc.1
 */
final class Prefix_Migration {

	/**
	 * Old post type, and old prefix of options and meta keys (with "_").
	 *
	 * @var string
	 */
	private const string OLD = 'hej_micro';

	/**
	 * New post type, and new prefix of options and meta keys (with "_").
	 *
	 * @var string
	 */
	private const string NEW = 'hejmicroblog';

	/**
	 * Option that marks a run as unfinished until the rewrite rules were reset.
	 *
	 * @var string
	 */
	private const string MARKER = 'hejmicroblog_migration';

	/**
	 * Options of the plugin that hold no data, only the state of the rewrite rules.
	 *
	 * @var string
	 */
	private const string STATE = '_rewrite_state';

	/**
	 * Block names after "hej-micro/".
	 *
	 * @var string
	 */
	private const string BLOCKS = 'camera-data|comments-link|format-nav|format|location';

	/**
	 * Bricks tags after "{micro_". Other plugins may have tags that start the same way.
	 *
	 * @var string
	 */
	private const string TAGS = 'format_label|format_icon|format_url|format|title|camera_body|camera_lens|camera_exposure|camera|location|comments_url|comments_label';

	/**
	 * First parts of the CSS classes and custom properties after "hej-micro-".
	 *
	 * @var string
	 */
	private const string CLASSES = 'camera|comments|comment|entry|feed|format|icon|location|meta|slider|visually-hidden';

	/**
	 * Fields of Bricks with code. Bricks signs code, so a changed one would no longer run.
	 *
	 * @var string[]
	 */
	private const array CODE = array( 'code', 'queryEditor', 'javascriptCode', 'customScriptsHeader', 'customScriptsBodyHeader', 'customScriptsBodyFooter' );

	/**
	 * Any old name, for the search at the end.
	 *
	 * @var array<string, string>
	 */
	private const array SEARCH = array(
		'hej_micro…'             => '/hej_micro(?!blog)/',
		'hej_microblog…'         => '/hej_microblog/',
		'HEJ_MICROBLOG_…'        => '/HEJ_MICROBLOG/',
		'hej-micro…'             => '/hej-micro(?!blog)/',
		'hejMicro…'              => '/hejMicro(?!blog)/',
		'HejChris\Microblog'     => '/HejChris\\\\+Microblog/',
		'{micro_…} (Bricks tag)' => '/\{micro_(?:' . self::TAGS . ')[}:]/',
	);

	/**
	 * Whether to write.
	 *
	 * @var bool
	 */
	private bool $run;

	/**
	 * What is being done, for the message of a database error.
	 *
	 * @var string
	 */
	private string $step = '';

	/**
	 * What was or would be changed on the current site: label => count.
	 *
	 * @var array<string, int>
	 */
	private array $changes = array();

	/**
	 * Values a dry run would write, for the search at the end: "table|ID" => columns, null for a deleted row.
	 *
	 * @var array<string, array<string, string>|null>
	 */
	private array $planned = array();

	/**
	 * Whether the marker of the current site is set.
	 *
	 * @var bool
	 */
	private bool $marked = false;

	/**
	 * Conflicts and differences of the whole run.
	 *
	 * @var int
	 */
	private int $problems = 0;

	/**
	 * Creates the migration.
	 *
	 * @param bool $run Whether to write.
	 */
	public function __construct( bool $run ) {
		$this->run = $run;
	}

	/**
	 * Runs the migration.
	 *
	 * @param bool $network All sites of the network.
	 * @return void
	 */
	public function main( bool $network ): void {
		global $wpdb;

		$this->check_version();

		if ( $network && ! is_multisite() ) {
			WP_CLI::error( 'This is not a network. Leave out "network".' );
		}

		// WordPress would print or log the whole query of an error, with its content.
		$wpdb->suppress_errors( true );

		WP_CLI::log( $this->run ? 'Writing.' : 'Dry run: nothing is changed. Add "run" to write.' );

		if ( $network ) {
			$this->step = 'list of sites';
			foreach ( $this->read_column( "SELECT blog_id FROM {$wpdb->blogs} ORDER BY blog_id" ) as $site ) {
				switch_to_blog( (int) $site );
				$this->site();
				restore_current_blog();
			}
		} else {
			$this->site();
		}

		// Users and site options belong to the whole network.
		if ( $network || ! is_multisite() ) {
			$this->network();
		} else {
			WP_CLI::log( '' );
			WP_CLI::log( 'Skipped, because they belong to the whole network: user settings, site options. Use "network".' );
		}

		if ( $this->run ) {
			// Rows were changed behind the back of the APIs.
			wp_cache_flush();
		}

		WP_CLI::log( '' );
		if ( $this->problems > 0 ) {
			WP_CLI::error( sprintf( '%d conflict(s) or difference(s), see above.', $this->problems ) );
		}
		WP_CLI::success( $this->run ? 'Migration finished, all figures match.' : 'Dry run finished without conflicts.' );
	}

	/**
	 * Stops unless the installed files have the new prefix and no old version is loaded.
	 *
	 * The files, not the version number: it was not raised with the prefix.
	 *
	 * @return void
	 */
	private function check_version(): void {
		foreach ( array( 'hej-microblog.php' => 'HEJMICROBLOG_VERSION', 'src/PostType.php' => "'" . self::NEW . "'" ) as $file => $name ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Two short pairs.
			$path = WP_PLUGIN_DIR . '/hej-microblog/' . $file;

			if ( ! is_readable( $path ) || ! str_contains( (string) file_get_contents( $path ), $name ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
				WP_CLI::error( 'The installed files of HEJ Microblog are missing or have the old prefix. Replace them with 1.0.0-rc.1 or later first.' );
			}
		}

		$classes = array_filter( get_declared_classes(), static fn( string $name ): bool => str_starts_with( $name, 'HejChris\Microblog\\' ) );

		if ( defined( 'HEJ_MICROBLOG_VERSION' ) || array() !== $classes ) {
			WP_CLI::error( 'An old version of HEJ Microblog is loaded in this request, maybe by a theme.' );
		}
	}

	/**
	 * Migrates the current site and compares its figures.
	 *
	 * @return void
	 */
	private function site(): void {
		global $wpdb;

		$this->changes = array();
		$this->planned = array();

		WP_CLI::log( '' );
		WP_CLI::log( sprintf( 'Site %d: %s', get_current_blog_id(), home_url( '/' ) ) );

		$this->step   = 'figures before';
		$before       = $this->figures( array( self::OLD, self::NEW ) );
		$this->marked = null !== $this->read_value( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", self::MARKER ) );

		if ( $this->marked ) {
			WP_CLI::log( '  An earlier run did not finish. Going on where it stopped.' );
		}

		$this->posts();
		$this->templates();
		$this->post_meta();
		$this->options();
		$this->menus();
		$this->content();
		$this->other_meta();
		$this->other_options();
		$this->transients();
		$this->finish_site();

		$this->print_changes();
		$this->compare( $before );
		$this->search( $this->site_tables() );
	}

	/**
	 * Parts of the network: users and site options.
	 *
	 * @return void
	 */
	private function network(): void {
		global $wpdb;

		$this->changes = array();
		$this->planned = array();
		$this->marked  = true; // The marker belongs to a site; nothing has to be reset here.

		WP_CLI::log( '' );
		WP_CLI::log( is_multisite() ? 'Network' : 'Users' );

		$this->user_meta();

		if ( is_multisite() ) {
			$this->step = 'site options';
			foreach ( $this->read( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$wpdb->sitemeta} WHERE ( meta_key LIKE %s OR meta_key LIKE %s ) AND meta_value LIKE %s", 'image\_socialiser\_%', 'hejlocation\_%', $this->like( self::OLD ) ) ) as $row ) {
				$value = $this->convert( (string) $row->meta_value, 'site option ' . $row->meta_key, array( $this, 'post_type' ) );
				$this->change( $wpdb->sitemeta, 'meta_id', $row->meta_id, array( 'meta_value' => $value ), 'site options updated' );
			}
		}

		$this->print_changes();

		// The search of a site leaves the tables of the network out, on a single site those of the users.
		$this->search( is_multisite() ? array( $wpdb->usermeta, $wpdb->sitemeta ) : array( $wpdb->usermeta ) );
	}

	/**
	 * Post type of the micro posts. ID, slug, dates and guid stay.
	 *
	 * @return void
	 */
	private function posts(): void {
		global $wpdb;

		$this->step = 'post type';
		$taken      = $this->read_column( $wpdb->prepare( "SELECT DISTINCT o.ID FROM {$wpdb->posts} AS o INNER JOIN {$wpdb->posts} AS n ON n.post_name = o.post_name AND n.post_type = %s WHERE o.post_type = %s AND o.post_name <> ''", self::NEW, self::OLD ) );

		foreach ( $this->read_column( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID", self::OLD ) ) as $id ) {
			if ( in_array( $id, $taken, true ) ) {
				$this->conflict( sprintf( 'micro post %d: its slug is taken by a post with the new post type, it stays', $id ) );
				continue;
			}
			$this->change( $wpdb->posts, 'ID', $id, array( 'post_type' => self::NEW ), 'micro posts moved to the new post type' );
		}
	}

	/**
	 * Slugs of block templates that were changed in the Site Editor.
	 *
	 * @return void
	 */
	private function templates(): void {
		global $wpdb;

		$this->step = 'template slugs';

		foreach ( $this->read( $wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type = 'wp_template' AND post_name LIKE %s", $this->like( '-' . self::OLD ) ) ) as $row ) {
			$slug = (string) preg_replace( '/^(single|archive)-' . self::OLD . '(?=-|$)/', '$1-' . self::NEW, (string) $row->post_name );

			if ( $slug === $row->post_name ) {
				continue;
			}

			// The same slug may exist once per theme (taxonomy wp_theme).
			$theme = "SELECT r.term_taxonomy_id FROM {$wpdb->term_relationships} AS r INNER JOIN {$wpdb->term_taxonomy} AS t ON t.term_taxonomy_id = r.term_taxonomy_id AND t.taxonomy = 'wp_theme' WHERE r.object_id = %d";
			$own   = $this->read_column( $wpdb->prepare( $theme, $row->ID ) );
			$taken = false;
			foreach ( $this->read_column( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'wp_template' AND post_name = %s", $slug ) ) as $id ) {
				$other = $this->read_column( $wpdb->prepare( $theme, $id ) );
				$taken = $taken || $own === $other || array() !== array_intersect( $own, $other );
			}

			if ( $taken ) {
				$this->conflict( sprintf( 'template %d: %s exists already for its theme', $row->ID, $slug ) );
				continue;
			}
			$this->change( $wpdb->posts, 'ID', $row->ID, array( 'post_name' => $slug ), 'template slugs renamed' );
		}
	}

	/**
	 * Own post and attachment meta.
	 *
	 * @return void
	 */
	private function post_meta(): void {
		global $wpdb;

		$this->step = 'post meta';
		$prefix     = '_' . self::OLD . '_';

		foreach ( $this->read( $wpdb->prepare( "SELECT meta_id, post_id, meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s ORDER BY meta_id", $wpdb->esc_like( $prefix ) . '%' ) ) as $row ) {
			$key = '_' . self::NEW . '_' . substr( (string) $row->meta_key, strlen( $prefix ) );

			if ( null !== $this->read_value( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1", $row->post_id, $key ) ) ) {
				$this->conflict( sprintf( 'post %d has %s already', $row->post_id, $key ) );
				continue;
			}
			$this->change( $wpdb->postmeta, 'meta_id', $row->meta_id, array( 'meta_key' => $key ), 'post meta rows renamed' );
		}
	}

	/**
	 * Own options.
	 *
	 * @return void
	 */
	private function options(): void {
		global $wpdb;

		$this->step = 'options';

		foreach ( $this->read( $wpdb->prepare( "SELECT option_id, option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id", $wpdb->esc_like( self::OLD . '_' ) . '%' ) ) as $row ) {
			$suffix = substr( (string) $row->option_name, strlen( self::OLD ) );

			if ( self::STATE === $suffix ) {
				$this->remove( $wpdb->options, 'option_id', $row->option_id, 'state of the rewrite rules deleted' );
				continue;
			}
			if ( null !== $this->read_value( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", self::NEW . $suffix ) ) ) {
				$this->conflict( sprintf( 'option %s exists already', self::NEW . $suffix ) );
				continue;
			}
			$this->change( $wpdb->options, 'option_id', $row->option_id, array( 'option_name' => self::NEW . $suffix ), 'options renamed' );
		}
	}

	/**
	 * Menu items that link to a micro post or to the archive.
	 *
	 * @return void
	 */
	private function menus(): void {
		global $wpdb;

		$this->step = 'menu items';

		foreach ( $this->read_column( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_object' AND meta_value = %s", self::OLD ) ) as $id ) {
			$this->change( $wpdb->postmeta, 'meta_id', $id, array( 'meta_value' => self::NEW ), 'menu items updated' );
		}
	}

	/**
	 * Blocks, classes and shortcodes in the content of all posts.
	 *
	 * Revisions too: one that is restored later must work. The modified date
	 * stays, nothing a reader sees has changed.
	 *
	 * @return void
	 */
	private function content(): void {
		global $wpdb;

		$this->step = 'post content';
		$like       = array( $this->like( self::OLD ), $this->like( 'hej-micro' ) );
		$ids        = $this->read_column( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s OR post_excerpt LIKE %s OR post_content_filtered LIKE %s OR post_content_filtered LIKE %s ORDER BY ID", ...$like, ...$like, ...$like ) );

		foreach ( $ids as $id ) {
			$row = $this->read( $wpdb->prepare( "SELECT p.post_type, o.post_type AS parent_type, p.post_content, p.post_excerpt, p.post_content_filtered FROM {$wpdb->posts} AS p LEFT JOIN {$wpdb->posts} AS o ON o.ID = p.post_parent WHERE p.ID = %d", $id ) )[0] ?? null;
			if ( null === $row ) {
				continue;
			}
			$type    = 'revision' === $row->post_type ? (string) $row->parent_type : (string) $row->post_type;
			$changes = array();

			foreach ( array( 'post_content', 'post_excerpt', 'post_content_filtered' ) as $field ) {
				$text = (string) $row->$field;

				// Serialized data of other plugins (e.g. ACF): never touched, reported by the search.
				$changes[ $field ] = is_serialized( $text ) ? null : match ( $type ) {
					'custom_css'       => $this->class_names( $text ),
					'wp_global_styles' => $this->class_names( $this->block_names( $text ) ),
					default            => $this->markup( $text ),
				};
				if ( $changes[ $field ] === $text ) {
					$changes[ $field ] = null;
				}
			}
			$this->change( $wpdb->posts, 'ID', $id, $changes, 'posts with blocks, classes or shortcodes updated' );
		}
	}

	/**
	 * Meta of other plugins: page data of Bricks, SEOPress, Image Socialiser.
	 *
	 * @return void
	 */
	private function other_meta(): void {
		global $wpdb;

		$this->step = 'meta of Bricks, SEOPress and Image Socialiser';

		$rows = $this->read_column( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE ( meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s ) AND ( meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s ) ORDER BY meta_id", '\_bricks\_%', '\_seopress\_%', '\_image\_socialiser\_%', $this->like( self::OLD ), $this->like( 'hej-micro' ), $this->like( '{micro_' ) ) );

		foreach ( $rows as $id ) {
			$row = $this->read( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id = %d", $id ) )[0] ?? null;
			if ( null === $row ) {
				continue;
			}
			$bricks = str_starts_with( (string) $row->meta_key, '_bricks_' );
			$value  = $this->convert( (string) $row->meta_value, sprintf( 'post %d, %s', $row->post_id, $row->meta_key ), array( $this, $bricks ? 'bricks_text' : 'post_type' ) );
			$this->change( $wpdb->postmeta, 'meta_id', $id, array( 'meta_value' => $value ), $bricks ? 'Bricks page data updated' : 'meta of SEO plugins updated' );
		}
	}

	/**
	 * Options of other plugins that hold post types, blocks, tags or classes.
	 *
	 * @return void
	 */
	private function other_options(): void {
		global $wpdb;

		$this->step = 'options of other plugins';

		$rows = $this->read(
			$wpdb->prepare(
				"SELECT option_id, option_name FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name IN ( 'activitypub_support_post_types', 'hejlocation_settings' ) ) AND ( option_value LIKE %s OR option_value LIKE %s OR option_value LIKE %s ) ORDER BY option_id",
				'bricks\_%',
				'widget\_%',
				'seopress\_%',
				'image\_socialiser\_%',
				$this->like( self::OLD ),
				$this->like( 'hej-micro' ),
				$this->like( '{micro_' )
			)
		);

		foreach ( $rows as $row ) {
			$name    = (string) $row->option_name;
			$value   = (string) $this->read_value( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_id = %d", $row->option_id ) );
			$replace = match ( true ) {
				str_starts_with( $name, 'bricks_' )             => 'bricks_text',
				str_starts_with( $name, 'widget_hejlocation_' ) => 'post_type',
				str_starts_with( $name, 'widget_' )             => 'markup',
				default                                         => 'post_type',
			};
			$label = match ( true ) {
				str_starts_with( $name, 'bricks_' )                                              => 'Bricks options updated',
				str_starts_with( $name, 'widget_' )                                              => 'widget options updated',
				default                                                                          => 'post types in options of other plugins updated',
			};
			$this->change( $wpdb->options, 'option_id', $row->option_id, array( 'option_value' => $this->convert( $value, 'option ' . $name, array( $this, $replace ) ) ), $label );
		}
	}

	/**
	 * Own transients.
	 *
	 * @return void
	 */
	private function transients(): void {
		global $wpdb;

		$this->step = 'transients';

		foreach ( array( '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' ) as $start ) {
			foreach ( $this->read_column( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $start . self::OLD . '_' ) . '%' ) ) as $id ) {
				$this->remove( $wpdb->options, 'option_id', $id, 'transients deleted' );
			}
		}
	}

	/**
	 * Lets WordPress build the rewrite rules again, also after a run that broke off.
	 *
	 * The marker goes last: as long as it exists, the next run comes here again.
	 *
	 * @return void
	 */
	private function finish_site(): void {
		global $wpdb;

		$this->step = 'rewrite rules';

		if ( ! $this->marked && ( $this->run || array() === $this->changes ) ) {
			return;
		}

		foreach ( array( 'rewrite_rules', self::NEW . self::STATE, self::MARKER ) as $name ) {
			foreach ( $this->read_column( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $name ) ) as $id ) {
				$this->remove( $wpdb->options, 'option_id', $id, self::MARKER === $name ? '' : 'rewrite rules reset' );
			}
		}
		$this->marked = false;
	}

	/**
	 * Settings per user: columns, meta boxes and posts per page of the admin list, preferences of the block editor.
	 *
	 * @return void
	 */
	private function user_meta(): void {
		global $wpdb;

		$this->step = 'user settings';

		foreach ( $this->read( $wpdb->prepare( "SELECT umeta_id, user_id, meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s ORDER BY umeta_id", $this->like( self::OLD ) ) ) as $row ) {
			// Some keys start with the prefix of a site.
			$key = (string) preg_replace( '/(?<=closedpostboxes_|metaboxhidden_|meta-box-order_|screen_layout_|manageedit-|edit_)' . self::OLD . '(?=columnshidden$|_per_page$|$)/', self::NEW, (string) $row->meta_key );

			if ( $key === $row->meta_key ) {
				continue;
			}
			if ( null !== $this->read_value( $wpdb->prepare( "SELECT umeta_id FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s LIMIT 1", $row->user_id, $key ) ) ) {
				$this->conflict( sprintf( 'user %d has %s already', $row->user_id, $key ) );
				continue;
			}
			$this->change( $wpdb->usermeta, 'umeta_id', $row->umeta_id, array( 'meta_key' => $key ), 'user settings renamed' );
		}

		$rows = $this->read( $wpdb->prepare( "SELECT umeta_id, user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE ( meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s ) AND ( meta_value LIKE %s OR meta_value LIKE %s ) ORDER BY umeta_id", '%columnshidden', '%closedpostboxes\_%', '%metaboxhidden\_%', '%meta-box-order\_%', '%persisted\_preferences', $this->like( self::OLD ), $this->like( 'hej-micro' ) ) );

		foreach ( $rows as $row ) {
			$value = $this->convert( (string) $row->meta_value, sprintf( 'user %d, %s', $row->user_id, $row->meta_key ), array( $this, 'admin_names' ) );
			$this->change( $wpdb->usermeta, 'umeta_id', $row->umeta_id, array( 'meta_value' => $value ), 'values of user settings updated' );
		}
	}

	/**
	 * Replaces the post type if the text is nothing else.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function post_type( string $text ): string {
		return self::OLD === $text ? self::NEW : $text;
	}

	/**
	 * Replaces names in the settings of users: post type, columns, meta boxes, panels and blocks of the editor.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function admin_names( string $text ): string {
		return $this->replace(
			array(
				'/^' . self::OLD . '(?=$|_format$|_gps$)/' => self::NEW,
				'/(?<=add-post-type-)' . self::OLD . '(?![\w-])/' => self::NEW,
				'/(?<![\w-])hej-micro(?=[-\/][a-z])/'      => 'hej-microblog',
			),
			$text
		);
	}

	/**
	 * Replaces names in a text of Bricks: post type, condition, tags, classes, shortcodes.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function bricks_text( string $text ): string {
		$text = $this->replace(
			array(
				'/^' . self::OLD . '(?=$|_post_format$)/' => self::NEW,
				// With every modifier: {micro_title:20}, {micro_camera @fallback:'…'}.
				'/\{micro_(?=(?:' . self::TAGS . ')(?:[}:]|\s+@))/' => '{' . self::NEW . '_',
			),
			$text
		);

		return str_contains( $text, '<' ) ? $this->markup( $text ) : $this->shortcodes( $this->class_names( $text ) );
	}

	/**
	 * Replaces names in block markup and HTML, but not in the text a reader sees.
	 *
	 * @param string $text Markup.
	 * @return string
	 */
	public function markup( string $text ): string {
		$text = $this->replace_parts( '/<!--\s*\/?wp:.*?-->/s', array( $this, 'block_comment' ), $text );
		$text = $this->replace_parts( '/<style\b[^>]*>.*?<\/style>/is', array( $this, 'class_names' ), $text );
		$text = $this->replace_parts(
			'/<[a-z][a-z0-9-]*\s(?:[^<>"\']|"[^"]*"|\'[^\']*\')*+>/i',
			fn( string $tag ): string => $this->replace_parts(
				'/\s(?:(?:class|id|style|for|aria-[a-z]+)\s*=\s*(?:"[^"]*"|\'[^\']*\')|href\s*=\s*(?:"#[^"]*"|\'#[^\']*\')|data-hej-micro-[a-z-]+)/i',
				array( $this, 'class_names' ),
				$tag
			),
			$text
		);

		return $this->shortcodes( $text );
	}

	/**
	 * Replaces names in the comment of a block: block, post type, classes.
	 *
	 * The text is changed in place, never decoded and encoded again.
	 *
	 * @param string $comment Comment.
	 * @return string
	 */
	public function block_comment( string $comment ): string {
		$comment = $this->block_names( $comment );
		$keys    = 1 === preg_match( '/^<!--\s*wp:navigation-(?:link|submenu)\s/', $comment ) ? 'post_?types?|type' : 'post_?types?';
		$comment = $this->replace_parts(
			'/"(?:' . $keys . ')"\s*:\s*(?:"[^"]*"|\[[^\[\]]*\])/i',
			fn( string $pair ): string => str_replace( '"' . self::OLD . '"', '"' . self::NEW . '"', $pair ),
			$comment
		);

		return $this->class_names( $comment );
	}

	/**
	 * Replaces the names of the blocks, after "wp:" and as a string in JSON.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function block_names( string $text ): string {
		return $this->replace( array( '/(?<=wp:|")hej-micro(?=\\\\?\/(?:' . self::BLOCKS . ')(?![a-z0-9-]))/' => 'hej-microblog' ), $text );
	}

	/**
	 * Replaces the CSS classes, custom properties and data attributes of the plugin.
	 *
	 * Only its own ones: a class such as hej-micro-mine of a theme stays and
	 * is reported by the search. WordPress writes "--" in block comments as
	 * \u002d\u002d.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function class_names( string $text ): string {
		return $this->replace(
			array( '/(?:(?<![A-Za-z0-9_-])|(?<=[^A-Za-z0-9_-]--)|(?<=^--)|(?<=wp-block-)|(?<=data-)|(?<=\\\\u002d))hej-micro(?=-(?:' . self::CLASSES . ')(?![a-z0-9]))/' => 'hej-microblog' ),
			$text
		);
	}

	/**
	 * Replaces the post type in the shortcodes of HEJ Location, also as one entry of a list.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function shortcodes( string $text ): string {
		return $this->replace_parts(
			'/\[hejlocation_[a-z_]+\s[^\[\]]*\]/',
			fn( string $shortcode ): string => $this->replace_parts(
				'/\spost_types?\s*=\s*(?:\\\\?"[^"]*"|\'[^\']*\'|\\\\u0022.*?\\\\u0022|&quot;.*?&quot;|[^\s\]"\']+)/',
				fn( string $attribute ): string => $this->replace( array( '/(?:(?<![\w-])|(?<=\\\\u0022))' . self::OLD . '(?![\w-])/' => self::NEW ), $attribute ),
				$shortcode
			),
			$text
		);
	}

	/**
	 * Applies regular expressions to a text.
	 *
	 * @param array<string, string> $rules Pattern => replacement.
	 * @param string                $text  Text.
	 * @return string
	 */
	private function replace( array $rules, string $text ): string {
		$new = preg_replace( array_keys( $rules ), array_values( $rules ), $text );

		return is_string( $new ) ? $new : $this->pattern_failed();
	}

	/**
	 * Applies a function to every match in a text.
	 *
	 * @param string                   $pattern  Pattern.
	 * @param callable(string): string $callback Gets the match, returns its replacement.
	 * @param string                   $text     Text.
	 * @return string
	 */
	private function replace_parts( string $pattern, callable $callback, string $text ): string {
		$new = preg_replace_callback( $pattern, static fn( array $found ): string => $callback( $found[0] ), $text );

		return is_string( $new ) ? $new : $this->pattern_failed();
	}

	/**
	 * Stops: PHP could not search a text (limit of the regular expressions).
	 *
	 * @return never
	 */
	private function pattern_failed(): never {
		$this->stop( 'a text could not be searched (' . preg_last_error_msg() . ')' );
	}

	/**
	 * Applies a replacement to a stored value, inside serialized data too (keys and values).
	 *
	 * Serialized data is unpacked, walked and packed again, so the lengths of
	 * the strings stay right. Objects are never created; data that holds some
	 * is left alone and reported.
	 *
	 * @param string                   $raw     Stored value.
	 * @param string                   $where   Where it is stored, for messages.
	 * @param callable(string): string $replace Replacement for one string.
	 * @return string|null Null if nothing changes.
	 */
	private function convert( string $raw, string $where, callable $replace ): ?string {
		if ( ! is_serialized( $raw ) ) {
			$new = $replace( $raw );
			return $new === $raw ? null : $new;
		}

		$data   = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Damaged data gives false, which is reported; no objects are created.
		$object = false;
		$taken  = false;

		$walk = function ( mixed $value ) use ( &$walk, &$object, &$taken, $replace, $where ): mixed {
			if ( is_string( $value ) ) {
				return $replace( $value );
			}
			if ( is_object( $value ) ) {
				$object = true;
			}
			if ( ! is_array( $value ) ) {
				return $value;
			}

			$new = array();
			foreach ( $value as $key => $item ) {
				$name = is_string( $key ) ? $replace( $key ) : $key;

				if ( $name !== $key && array_key_exists( $name, $value ) ) {
					$taken = true;
					$name  = $key;
				}
				if ( is_string( $item ) && in_array( $key, self::CODE, true ) ) {
					if ( array() !== $this->old_names( $item ) ) {
						WP_CLI::warning( sprintf( '%s: %s in the field "%s" contains old names and stays. Please change it in Bricks%s.', $where, isset( $value['signature'] ) ? 'signed code' : 'code', $key, isset( $value['signature'] ) ? ' and sign it again' : '' ) );
					}
					$new[ $name ] = $item;
					continue;
				}
				$new[ $name ] = $walk( $item );
			}
			return $new;
		};

		$new = $walk( $data );

		if ( false === $data && 'b:0;' !== $raw ) {
			$this->conflict( $where . ' is damaged and was left alone' );
			return null;
		}
		if ( $object ) {
			// An object next to nothing but new names is no problem.
			if ( $new !== $data || array() !== $this->old_names( $raw ) ) {
				$this->conflict( $where . ' holds an object and was left alone' );
			}
			return null;
		}
		if ( $taken ) {
			$this->conflict( $where . ' has settings under the old and the new name and was left alone' );
			return null;
		}

		return $new === $data ? null : serialize( $new ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The format WordPress stores.
	}

	/**
	 * Kinds of old names in a text.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private function old_names( string $text ): array {
		return array_keys( array_filter( self::SEARCH, static fn( string $pattern ): bool => 1 === preg_match( $pattern, $text ) ) );
	}

	/**
	 * Tables of the current site; on the main site of a network without those of the network and of other sites.
	 *
	 * @return string[]
	 */
	private function site_tables(): array {
		global $wpdb;

		$this->step = 'list of tables';
		$tables     = $this->read_column( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
		$global     = array_values( $wpdb->tables( 'global' ) );

		if ( $wpdb->prefix === $wpdb->base_prefix ) {
			$tables = array_filter( $tables, static fn( string $table ): bool => 1 !== preg_match( '/^' . preg_quote( $wpdb->base_prefix, '/' ) . '\d+_/', $table ) );
		}

		return array_values( array_diff( $tables, $global ) );
	}

	/**
	 * Searches tables for names that are still old and reports where, never what.
	 *
	 * A dry run looks at the values it would have written.
	 *
	 * @param string[] $tables Tables.
	 * @return void
	 */
	private function search( array $tables ): void {
		global $wpdb;

		$this->step = 'search for old names';
		$found      = array();
		$like       = array( $this->like( 'hej_micro' ), $this->like( 'hej-micro' ), $this->like( 'hejMicro' ), $this->like( '{micro_' ), '%HejChris%Microblog%' );

		foreach ( $tables as $table ) {
			$id   = '';
			$text = array();

			foreach ( $this->read( "DESCRIBE `{$table}`" ) as $column ) {
				if ( 'PRI' === $column->Key && '' === $id ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Column of DESCRIBE.
					$id = (string) $column->Field; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- As above.
				}
				if ( 1 === preg_match( '/char|text|json|enum|set\(|blob/i', (string) $column->Type ) && 'guid' !== $column->Field ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- As above.
					$text[] = (string) $column->Field; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- As above.
				}
			}

			// What to call a row: keys are names, not content.
			$label = array_values( array_intersect( array( 'option_name', 'meta_key' ), $text ) )[0] ?? '';

			foreach ( $text as $column ) {
				$select = ( '' === $id ? "''" : "`{$id}`" ) . ' AS row_id, ' . ( '' === $label ? "''" : "`{$label}`" ) . " AS row_name, `{$column}` AS row_value";

				foreach ( $this->read( $wpdb->prepare( "SELECT {$select} FROM `{$table}` WHERE `{$column}` LIKE %s OR `{$column}` LIKE %s OR `{$column}` LIKE %s OR `{$column}` LIKE %s OR `{$column}` LIKE %s", ...$like ) ) as $row ) {
					$key   = $table . '|' . $row->row_id;
					$value = (string) $row->row_value;
					$name  = (string) $row->row_name;

					if ( array_key_exists( $key, $this->planned ) ) {
						if ( null === $this->planned[ $key ] ) {
							continue;
						}
						$value = $this->planned[ $key ][ $column ] ?? $value;
						$name  = $this->planned[ $key ][ $label ] ?? $name;
					}
					foreach ( $this->old_names( $value ) as $kind ) {
						$found[ $table . '.' . $column . ( '' === $name ? '' : ' [' . $name . ']' ) . ': ' . $kind ][] = (string) $row->row_id;
					}
				}
			}
		}

		if ( array() === $found ) {
			WP_CLI::log( '  Search: no old names left.' );
			return;
		}
		WP_CLI::log( sprintf( '  Search: old names %s, please check them yourself (place and row ID):', $this->run ? 'left' : 'that a run would leave' ) );
		foreach ( $found as $place => $ids ) {
			WP_CLI::log( '    ' . $place . ' – ' . implode( ', ', array_slice( $ids, 0, 20 ) ) . ( count( $ids ) > 20 ? sprintf( ' and %d more', count( $ids ) - 20 ) : '' ) );
		}
	}

	/**
	 * Figures of the current site, read from the tables.
	 *
	 * "Before" counts old and new names together, so a second run, a run after
	 * an error and a site with conflicts are compared correctly; "after"
	 * counts new names only.
	 *
	 * @param string[] $prefixes Prefixes to count.
	 * @return array<string, string>
	 */
	private function figures( array $prefixes ): array {
		global $wpdb;

		$types  = implode( ', ', array_map( static fn( string $prefix ): string => "'{$prefix}'", $prefixes ) );
		$status = array();
		$posts  = '';
		foreach ( $this->read( "SELECT ID, post_status, post_name, post_date, post_date_gmt, post_modified, post_modified_gmt, guid, post_parent, post_author FROM {$wpdb->posts} WHERE post_type IN ( {$types} ) ORDER BY ID" ) as $row ) {
			$status[ $row->post_status ] = ( $status[ $row->post_status ] ?? 0 ) + 1;
			$posts                       = md5( $posts . implode( '|', (array) $row ) );
		}
		ksort( $status );

		$public = array();
		foreach ( $this->read( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} AS m INNER JOIN {$wpdb->posts} AS p ON p.ID = m.post_id AND p.post_type IN ( {$types} ) WHERE m.meta_key = 'geo_public'" ) as $row ) {
			$public[ $row->post_id ] = ( $public[ $row->post_id ] ?? true ) && '1' === $row->meta_value;
		}

		$rows   = 0;
		$gps    = array();
		$meta   = '';
		$values = array();
		foreach ( $prefixes as $prefix ) {
			foreach ( $this->read( $wpdb->prepare( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_' . $prefix . '_' ) . '%' ) ) as $row ) {
				$suffix                        = substr( (string) $row->meta_key, strlen( $prefix ) + 1 );
				$values[ (int) $row->meta_id ] = $row->post_id . $suffix . $row->meta_value;
				++$rows;
				if ( '_gps' === $suffix ) {
					$gps[ $row->post_id ] = true;
				}
			}
		}
		ksort( $values );
		$meta = md5( implode( '|', $values ) );

		$options = array();
		foreach ( $prefixes as $prefix ) {
			foreach ( $this->read( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix . '_' ) . '%' ) ) as $row ) {
				if ( self::MARKER !== $row->option_name && $prefix . self::STATE !== $row->option_name ) {
					$options[] = substr( (string) $row->option_name, strlen( $prefix ) ) . '=' . $row->option_value;
				}
			}
		}
		sort( $options );

		$templates = 0;
		foreach ( $this->read_column( $wpdb->prepare( "SELECT post_name FROM {$wpdb->posts} WHERE post_type = 'wp_template' AND post_name LIKE %s", $this->like( 'hej' ) ) ) as $slug ) {
			$templates += (int) preg_match( '/^(?:single|archive)-(?:' . implode( '|', $prefixes ) . ')(?:-|$)/', (string) $slug );
		}

		return array(
			'micro posts'                          => $this->figure( array_sum( $status ), $posts ),
			'by status'                            => array() === $status ? '-' : implode( ', ', array_map( static fn( string $name, int $number ): string => $name . ' ' . $number, array_keys( $status ), $status ) ),
			'with a public location'               => (string) count( array_filter( $public ) ),
			'own meta rows'                        => $this->figure( $rows, $meta ),
			'attachments with GPS data'            => (string) count( $gps ),
			'own options'                          => $this->figure( count( $options ), md5( implode( '|', $options ) ) ),
			'menu items'                           => (string) $this->read_value( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_object' AND meta_value IN ( {$types} )" ),
			'changed templates'                    => (string) $templates,
			'ActivityPub federates micro posts'    => $this->lists_post_type( 'activitypub_support_post_types', '', $prefixes ),
			'HEJ Location enabled for micro posts' => $this->lists_post_type( 'hejlocation_settings', 'post_types', $prefixes ),
		);
	}

	/**
	 * A number with a checksum of the data behind it.
	 *
	 * @param int    $number Number.
	 * @param string $hash   MD5 of the data.
	 * @return string
	 */
	private function figure( int $number, string $hash ): string {
		return 0 === $number ? '0' : $number . ' (' . substr( $hash, 0, 8 ) . ')';
	}

	/**
	 * Whether the post type is in a list stored in an option.
	 *
	 * @param string   $option Option.
	 * @param string   $key    Key of the list in the option, '' for the option itself.
	 * @param string[] $types  Names of the post type.
	 * @return string "yes" or "no".
	 */
	private function lists_post_type( string $option, string $key, array $types ): string {
		global $wpdb;

		$raw  = (string) $this->read_value( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );
		$list = is_serialized( $raw ) ? @unserialize( $raw, array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- As in convert().
		$list = '' === $key || ! is_array( $list ) ? $list : ( $list[ $key ] ?? array() );

		return is_array( $list ) && array() !== array_intersect( $types, array_filter( $list, 'is_string' ) ) ? 'yes' : 'no';
	}

	/**
	 * Prints the figures before and after; differences are errors.
	 *
	 * @param array<string, string> $before Figures before.
	 * @return void
	 */
	private function compare( array $before ): void {
		$this->step = 'figures after';
		$after      = $this->run ? $this->figures( array( self::NEW ) ) : array();
		$items      = array();

		foreach ( $before as $label => $value ) {
			$same = ! $this->run || $value === $after[ $label ];
			if ( ! $same ) {
				++$this->problems;
			}
			$items[] = array(
				'figure' => $label,
				'before' => $value,
				'after'  => $this->run ? $after[ $label ] : '(dry run)',
				'result' => $this->run ? ( $same ? 'ok' : 'DIFFERENT' ) : '-',
			);
		}

		WP_CLI\Utils\format_items( 'table', $items, array( 'figure', 'before', 'after', 'result' ) );
	}

	/**
	 * Changes one row. The only place that updates anything.
	 *
	 * @param string                     $table   Table.
	 * @param string                     $column  Column of the ID.
	 * @param int|string                 $id      ID.
	 * @param array<string, string|null> $changes Column => new value; null: stays.
	 * @param string                     $label   Label of the count.
	 * @return void
	 */
	private function change( string $table, string $column, int|string $id, array $changes, string $label ): void {
		global $wpdb;

		$changes = array_filter( $changes, static fn( ?string $value ): bool => null !== $value );

		if ( array() === $changes ) {
			return;
		}
		if ( ! $this->run ) {
			$key                   = $table . '|' . $id;
			$this->planned[ $key ] = array_merge( $this->planned[ $key ] ?? array(), $changes );
			$this->count( $label );
			return;
		}

		$this->mark();
		$this->check( $wpdb->update( $table, $changes, array( $column => $id ), '%s', '%d' ), $table );
		$this->count( $label );
	}

	/**
	 * Deletes one row. The only place that deletes anything.
	 *
	 * @param string     $table  Table.
	 * @param string     $column Column of the ID.
	 * @param int|string $id     ID.
	 * @param string     $label  Label of the count, '' for none.
	 * @return void
	 */
	private function remove( string $table, string $column, int|string $id, string $label ): void {
		global $wpdb;

		if ( $this->run ) {
			$this->mark();
			$this->check( $wpdb->delete( $table, array( $column => $id ), '%d' ), $table );
		} else {
			$this->planned[ $table . '|' . $id ] = null;
		}
		if ( '' !== $label ) {
			$this->count( $label );
		}
	}

	/**
	 * Marks the site as unfinished before its first change.
	 *
	 * @return void
	 */
	private function mark(): void {
		global $wpdb;

		if ( $this->marked ) {
			return;
		}
		$this->check(
			$wpdb->insert(
				$wpdb->options,
				array(
					'option_name'  => self::MARKER,
					'option_value' => '1',
					'autoload'     => 'off',
				)
			),
			$wpdb->options
		);
		$this->marked = true;
	}

	/**
	 * Reads rows; stops on an error.
	 *
	 * @param string $sql Prepared query.
	 * @return list<\stdClass>
	 */
	private function read( string $sql ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $sql );
		$this->check( is_array( $rows ), $sql );

		return array_values( (array) $rows );
	}

	/**
	 * Reads the first column; stops on an error.
	 *
	 * @param string $sql Prepared query.
	 * @return list<string>
	 */
	private function read_column( string $sql ): array {
		return array_map( static fn( \stdClass $row ): string => (string) current( (array) $row ), $this->read( $sql ) );
	}

	/**
	 * Reads one value; stops on an error.
	 *
	 * @param string $sql Prepared query.
	 * @return string|null Null without a row.
	 */
	private function read_value( string $sql ): ?string {
		return $this->read_column( $sql )[0] ?? null;
	}

	/**
	 * Stops at the first database error.
	 *
	 * @param mixed  $result Result of $wpdb, false on an error.
	 * @param string $where  Table, or the query to take its name from.
	 * @return void
	 */
	private function check( mixed $result, string $where ): void {
		global $wpdb;

		if ( false !== $result && '' === (string) $wpdb->last_error ) {
			return;
		}

		$table = 1 === preg_match( '/(?:FROM|DESCRIBE)\s+`?(\w+)/', $where, $found ) ? $found[1] : ( str_contains( $where, ' ' ) ? '-' : $where );
		// SQLite reports in HTML and shows the whole query first.
		$error = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $wpdb->last_error ) ) );
		$start = strpos( $error, 'SQLSTATE' );
		$error = false === $start ? $error : explode( ' Backtrace', substr( $error, $start ) )[0];
		// The database may quote a part of the query, and with it of the content. Only names may be shown.
		$error = (string) preg_replace( '/([\'"])(?![\w.$-]{1,64}\1)(?:(?!\1).)*(?:\1|$)/s', '$1…$1', $error );
		$error = '' === $error ? 'the database did not accept the value' : mb_substr( $error, 0, 300 );

		$this->stop( sprintf( 'table %s: %s', $table, $error ) );
	}

	/**
	 * Stops the script with exit code 1.
	 *
	 * @param string $message Message.
	 * @return never
	 */
	private function stop( string $message ): never {
		if ( $this->run ) {
			// What was written so far must not hide behind a cache.
			wp_cache_flush();
		}

		WP_CLI::error(
			sprintf( 'Stopped at the step "%s" of site %d, %s', $this->step, get_current_blog_id(), $message ) . "\n"
			. ( $this->run ? 'Nothing after this point was changed. Solve the problem and run the script again, it goes on from here. Stay in maintenance mode until it has finished.' : 'Dry run: nothing was changed.' )
		);
		exit( 1 );
	}

	/**
	 * Pattern for LIKE: anywhere in the value.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function like( string $text ): string {
		global $wpdb;

		return '%' . $wpdb->esc_like( $text ) . '%';
	}

	/**
	 * Counts a change.
	 *
	 * @param string $label Label.
	 * @return void
	 */
	private function count( string $label ): void {
		$this->changes[ $label ] = ( $this->changes[ $label ] ?? 0 ) + 1;
	}

	/**
	 * Reports something the script leaves alone.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private function conflict( string $message ): void {
		++$this->problems;
		WP_CLI::warning( 'Conflict: ' . $message . '.' );
	}

	/**
	 * Prints what was or would be changed.
	 *
	 * @return void
	 */
	private function print_changes(): void {
		if ( array() === $this->changes ) {
			WP_CLI::log( '  nothing to do' );
			return;
		}
		foreach ( $this->changes as $label => $number ) {
			WP_CLI::log( sprintf( '  %6d  %s', $number, $label ) );
		}
	}
}

/**
 * Positional arguments of "wp eval-file".
 *
 * @var string[] $args
 */
$hejmicroblog_args    = isset( $args ) && is_array( $args ) ? $args : array();
$hejmicroblog_unknown = array_diff( $hejmicroblog_args, array( 'run', 'network' ) );

if ( array() !== $hejmicroblog_unknown ) {
	WP_CLI::error( 'Unknown argument: ' . implode( ', ', $hejmicroblog_unknown ) . '. Allowed: run, network.' );
}

( new Prefix_Migration( in_array( 'run', $hejmicroblog_args, true ) ) )->main( in_array( 'network', $hejmicroblog_args, true ) );
