<?php
/**
 * Settings page Settings → Microblog (heading HEJ Microblog), in tabs.
 *
 * Built with the Settings API, all values are stored per site. Every tab has
 * its own settings page slug and its own option group: options.php saves
 * every option of the submitted group and resets the ones missing from the
 * request, so one group for all tabs would reset the values of the tabs not
 * shown. Sections, the page's own included, are added on the action
 * hejmicroblog_settings_sections, which fires once per available tab:
 *
 *     add_action( 'hejmicroblog_settings_sections', function ( $tab, $page, $group ) {
 *         if ( 'general' !== $tab ) {
 *             return;
 *         }
 *         register_setting( $group, 'my_option', … );
 *         add_settings_section( 'my_section', __( 'My section', … ), '__return_null', $page );
 *         add_settings_field( 'my_option', …, $page, 'my_section' );
 *     }, 30, 3 );
 *
 * Sections appear in the order of the callbacks (priority). The plugin's own:
 * general 5 (Microblog base), 10 (Display), 20 (Feeds); search 10; fediverse
 * 10; advanced 10 (Uninstall). The system status of the tab "Advanced" is
 * output after the form.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   1.0.0-beta.2 In tabs, one option group per tab.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Admin;

use HejChris\HejMicroblog\Assets;
use HejChris\HejMicroblog\Fediverse\ActivityPub;
use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page of the plugin.
 *
 * @since 0.1.0
 */
final class SettingsPage {

	/**
	 * Menu slug of the page (options-general.php?page=hej-microblog).
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string PAGE = 'hej-microblog';

	/**
	 * Capability for the page and every setting on it.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string CAPABILITY = 'manage_options';

	/**
	 * Tab "General".
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	public const string TAB_GENERAL = 'general';

	/**
	 * Tab "Search engines".
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	public const string TAB_SEARCH = 'search';

	/**
	 * Tab "Fediverse" (only with ActivityPub).
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	public const string TAB_FEDIVERSE = 'fediverse';

	/**
	 * Tab "Advanced".
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	public const string TAB_ADVANCED = 'advanced';

	/**
	 * Tabs of the page in display order, the first is the default.
	 *
	 * @since 1.0.0-beta.2
	 * @var string[]
	 */
	public const array TABS = array( self::TAB_GENERAL, self::TAB_SEARCH, self::TAB_FEDIVERSE, self::TAB_ADVANCED );

	/**
	 * Prefix of the option groups, one per tab (hejmicroblog_settings_general, …).
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	private const string GROUP_PREFIX = 'hejmicroblog_settings_';

	/**
	 * Handle of the page's stylesheet.
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	private const string STYLE = 'hejmicroblog-settings';

	/**
	 * Stylesheet, relative to the plugin folder.
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	private const string STYLE_FILE = 'assets/css/settings.css';

	/**
	 * ID of the section "Microblog base".
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	private const string SECTION_BASE = 'hejmicroblog_general';

	/**
	 * ID of the section "Uninstall".
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	private const string SECTION_UNINSTALL = 'hejmicroblog_uninstall';

	/**
	 * ID of the checkbox "Delete content".
	 *
	 * @since 1.0.0-beta.2
	 * @var string
	 */
	private const string DELETE_DATA_ID = 'hej-microblog-delete-data';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.1.0
	 * @since 1.0.0-beta.2 Adds the stylesheet, the Settings link and its own sections through the action.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'hejmicroblog_settings_sections', array( self::class, 'add_base_section' ), 5, 3 );
		add_action( 'hejmicroblog_settings_sections', array( self::class, 'add_uninstall_section' ), 10, 3 );
		add_filter( 'plugin_action_links_' . plugin_basename( HEJMICROBLOG_FILE ), array( self::class, 'action_links' ) );
	}

	/**
	 * Tabs available on this site: "Fediverse" only with ActivityPub.
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @return string[] Tab slugs in display order.
	 */
	public static function tabs(): array {
		$tabs = self::TABS;

		if ( ! ActivityPub::is_active() ) {
			$tabs = array_diff( $tabs, array( self::TAB_FEDIVERSE ) );
		}

		return array_values( $tabs );
	}

	/**
	 * The tab shown: an unknown or unavailable tab shows "General".
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @return string One of tabs().
	 */
	public static function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses the tab to show; nothing is changed.
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		return in_array( $tab, self::tabs(), true ) ? $tab : self::TAB_GENERAL;
	}

	/**
	 * Address of a tab.
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param string $tab Optional. One of TABS. Default "general", which has no parameter.
	 * @return string
	 */
	public static function url( string $tab = self::TAB_GENERAL ): string {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );

		return self::TAB_GENERAL === $tab ? $url : add_query_arg( 'tab', $tab, $url );
	}

	/**
	 * Settings page slug of a tab, for add_settings_section() and add_settings_field().
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	public static function page( string $tab ): string {
		return self::PAGE . '-' . $tab;
	}

	/**
	 * Option group of a tab, for register_setting().
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	public static function group( string $tab ): string {
		return self::GROUP_PREFIX . $tab;
	}

	/**
	 * Adds the page below Settings.
	 *
	 * @since 0.1.0
	 * @since 1.0.0-beta.2 Heading and browser title "HEJ Microblog".
	 *
	 * @return void
	 */
	public static function add_page(): void {
		// The menu says what the page is about; the heading and the browser
		// title keep the product name, untranslated.
		add_options_page(
			'HEJ Microblog',
			__( 'Microblog', 'hej-microblog' ),
			self::CAPABILITY,
			self::PAGE,
			array( self::class, 'render' )
		);
	}

	/**
	 * Enqueues the stylesheet, only on this page.
	 *
	 * Not typed: other code may call the hook with anything.
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param mixed $hook_suffix Hook suffix of the current admin page.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( 'settings_page_' . self::PAGE !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( self::STYLE, Assets::url( self::STYLE_FILE ), array(), Assets::version( self::STYLE_FILE ) );
	}

	/**
	 * Adds the Settings link in the plugin list.
	 *
	 * Not typed: other plugins may pass anything through this filter.
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param mixed $links Action links.
	 * @return mixed
	 */
	public static function action_links( $links ) {
		if ( ! is_array( $links ) || ! current_user_can( self::CAPABILITY ) ) {
			return $links;
		}

		array_unshift(
			$links,
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'hej-microblog' ) )
		);

		return $links;
	}

	/**
	 * Registers the settings, sections and fields of every available tab.
	 *
	 * All tabs, not only the one shown: options.php needs the settings of the
	 * submitted group, and it is called without the tab.
	 *
	 * @since 0.1.0
	 * @since 1.0.0-beta.2 Fires the action once per tab.
	 *
	 * @return void
	 */
	public static function register_settings(): void {
		foreach ( self::tabs() as $tab ) {
			/**
			 * Fires once per tab of the settings page: add sections and settings of the tab here.
			 *
			 * Check $tab and return for the other tabs. The tab "fediverse" only
			 * exists with the ActivityPub plugin. Settings registered on one tab's
			 * group are saved by that tab's form only.
			 *
			 * @since 0.1.0
			 * @since 1.0.0-rc.1 Renamed to the prefix hejmicroblog_ (old name in CHANGELOG.md).
			 *                     Fires once per tab; new first parameter $tab, $page and $group are per tab.
			 *
			 * @param string $tab   Tab: general, search, fediverse or advanced.
			 * @param string $page  Page slug of the tab for add_settings_section() and add_settings_field().
			 * @param string $group Option group of the tab for register_setting().
			 */
			do_action( 'hejmicroblog_settings_sections', $tab, self::page( $tab ), self::group( $tab ) );
		}
	}

	/**
	 * Adds the field "Microblog base" at the top of the tab "General".
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param string $tab   Tab.
	 * @param string $page  Page slug.
	 * @param string $group Option group. Unused: the field only shows the URL base.
	 * @return void
	 */
	public static function add_base_section( $tab, $page, $group ): void {
		unset( $group );

		if ( self::TAB_GENERAL !== $tab ) {
			return;
		}

		// No heading: the tab already says it.
		add_settings_section( self::SECTION_BASE, '', '__return_null', (string) $page );
		add_settings_field( 'hejmicroblog_slug_info', __( 'Microblog base', 'hej-microblog' ), array( self::class, 'render_slug' ), (string) $page, self::SECTION_BASE );
	}

	/**
	 * Adds the section "Uninstall" to the tab "Advanced".
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param string $tab   Tab.
	 * @param string $page  Page slug.
	 * @param string $group Option group.
	 * @return void
	 */
	public static function add_uninstall_section( $tab, $page, $group ): void {
		if ( self::TAB_ADVANCED !== $tab ) {
			return;
		}

		register_setting(
			(string) $group,
			Options::DELETE_DATA,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => false,
			)
		);
		add_settings_section( self::SECTION_UNINSTALL, __( 'Uninstall', 'hej-microblog' ), '__return_null', (string) $page );
		add_settings_field( Options::DELETE_DATA, __( 'Delete content', 'hej-microblog' ), array( self::class, 'render_delete_data' ), (string) $page, self::SECTION_UNINSTALL );
	}

	/**
	 * Renders the page.
	 *
	 * @since 0.1.0
	 * @since 1.0.0-beta.2 In tabs.
	 *
	 * @return void
	 */
	public static function render(): void {
		// The menu already requires the capability; checking again keeps the
		// callback safe if someone hooks it elsewhere.
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$active = self::current_tab();
		$labels = array(
			self::TAB_GENERAL   => __( 'General', 'hej-microblog' ),
			self::TAB_SEARCH    => __( 'Search engines', 'hej-microblog' ),
			self::TAB_FEDIVERSE => __( 'Fediverse', 'hej-microblog' ),
			self::TAB_ADVANCED  => __( 'Advanced', 'hej-microblog' ),
		);
		?>
		<div class="wrap hej-microblog-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Settings sections', 'hej-microblog' ); ?>">
				<?php foreach ( self::tabs() as $tab ) : ?>
					<a href="<?php echo esc_url( self::url( $tab ) ); ?>" class="nav-tab<?php echo $active === $tab ? ' nav-tab-active' : ''; ?>"<?php echo $active === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $labels[ $tab ] ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			self::render_form( $active );

			if ( self::TAB_ADVANCED === $active ) {
				// Display only, so outside the form.
				echo '<h2>' . esc_html__( 'System status', 'hej-microblog' ) . '</h2>';
				SystemStatus::render_section();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Renders the form of one tab.
	 *
	 * The Settings API sends the user back to the referer (settings_fields()
	 * adds it), which carries the tab, so the same tab stays open after saving.
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param string $tab Tab.
	 * @return void
	 */
	private static function render_form( string $tab ): void {
		?>
		<form action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" method="post">
			<?php
			settings_fields( self::group( $tab ) );
			do_settings_sections( self::page( $tab ) );
			submit_button();
			?>
		</form>
		<?php
	}

	/**
	 * Renders the current URL base with a link to the permalink screen.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function render_slug(): void {
		$archive = get_post_type_archive_link( PostType::NAME );
		$archive = is_string( $archive ) ? $archive : home_url( '/' . Options::get_slug() . '/' );

		printf(
			'<p><code>%1$s</code> – <a href="%2$s">%3$s</a></p>',
			esc_html( Options::get_slug() ),
			esc_url( $archive ),
			esc_html( $archive )
		);
		printf(
			'<p class="description">%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'Change the URL base on the permalink screen:', 'hej-microblog' ),
			esc_url( admin_url( 'options-permalink.php' ) ),
			esc_html__( 'Settings → Permalinks', 'hej-microblog' )
		);
	}

	/**
	 * Renders the checkbox "Delete content on uninstall".
	 *
	 * @since 0.1.0
	 * @since 1.0.0-beta.2 In a fieldset, with a warning.
	 *
	 * @return void
	 */
	public static function render_delete_data(): void {
		self::checkbox(
			array(
				'name'        => Options::DELETE_DATA,
				'id'          => self::DELETE_DATA_ID,
				'checked'     => Options::delete_data_on_uninstall(),
				'legend'      => __( 'Delete content', 'hej-microblog' ),
				'label'       => __( 'Also remove all content when the plugin is deleted', 'hej-microblog' ),
				'warning'     => __( 'Warning:', 'hej-microblog' ),
				'description' => __( 'Deletes all micro posts and their images that are not used elsewhere. This cannot be undone.', 'hej-microblog' ),
			)
		);
	}

	/**
	 * Renders a checkbox of the page: a fieldset whose legend repeats the
	 * field title for screen readers, the labelled checkbox and its
	 * description, linked with aria-describedby.
	 *
	 * The field title is plain text (no label_for), so the checkbox has
	 * exactly one label.
	 *
	 * @since 1.0.0-beta.2
	 *
	 * @param array{name: string, id: string, checked: bool, legend: string, label: string, description: string, code?: string, warning?: string} $args Field name and ID, state, legend, label, description; optional code after the description and a warning before it.
	 * @return void
	 */
	public static function checkbox( array $args ): void {
		$warning = $args['warning'] ?? '';
		$code    = $args['code'] ?? '';

		printf(
			'<fieldset><legend class="screen-reader-text">%1$s</legend><label for="%2$s"><input name="%3$s" id="%2$s" type="checkbox" value="1" aria-describedby="%2$s-description"%4$s> %5$s</label>',
			esc_html( $args['legend'] ),
			esc_attr( $args['id'] ),
			esc_attr( $args['name'] ),
			checked( $args['checked'], true, false ),
			esc_html( $args['label'] )
		);
		printf(
			'<p class="description" id="%1$s-description">%2$s%3$s%4$s</p></fieldset>',
			esc_attr( $args['id'] ),
			'' !== $warning ? '<strong>' . esc_html( $warning ) . '</strong> ' : '',
			esc_html( $args['description'] ),
			'' !== $code ? ' <code>' . esc_html( $code ) . '</code>' : ''
		);
	}
}
