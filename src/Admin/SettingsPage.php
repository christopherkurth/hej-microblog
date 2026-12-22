<?php
/**
 * Settings page Settings → Microblog.
 *
 * Built with the Settings API, all values are stored per site. Later stages
 * add their own sections on the action hej_microblog_settings_sections:
 *
 *     add_action( 'hej_microblog_settings_sections', function ( string $page, string $group ) {
 *         register_setting( $group, 'hej_micro_feed_…', … );
 *         add_settings_section( 'hej_micro_feed', __( 'Feed', … ), '__return_null', $page );
 *         add_settings_field( …, $page, 'hej_micro_feed' );
 *     }, 10, 2 );
 *
 * Sections appear between "General" and "Uninstall" in the order of the
 * callbacks (priority).
 *
 * @package hej-microblog
 * @since   0.1.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Admin;

use HejChris\Microblog\Options;
use HejChris\Microblog\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page of the plugin.
 *
 * @since 0.1.0
 */
final class SettingsPage {

	/**
	 * Menu slug of the page.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string PAGE = 'hej-microblog';

	/**
	 * Option group of the page.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string GROUP = 'hej_micro_settings';

	/**
	 * Capability for the page and every setting on it.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	public const string CAPABILITY = 'manage_options';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
	}

	/**
	 * Adds the page below Settings.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function add_page(): void {
		add_options_page(
			__( 'Microblog Settings', 'hej-microblog' ),
			__( 'Microblog', 'hej-microblog' ),
			self::CAPABILITY,
			self::PAGE,
			array( self::class, 'render' )
		);
	}

	/**
	 * Registers the settings, sections and fields.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register_settings(): void {
		add_settings_section( 'hej_micro_general', __( 'General', 'hej-microblog' ), '__return_null', self::PAGE );
		add_settings_field( 'hej_micro_slug_info', __( 'Microblog base', 'hej-microblog' ), array( self::class, 'render_slug' ), self::PAGE, 'hej_micro_general' );

		/**
		 * Fires after the section "General": add sections and settings of the page here.
		 *
		 * @since 0.1.0
		 * @since 1.0.0-beta.2 Renamed to the prefix hej_microblog_ (old name in CHANGELOG.md).
		 *
		 * @param string $page  Page slug for add_settings_section() and add_settings_field().
		 * @param string $group Option group for register_setting().
		 */
		do_action( 'hej_microblog_settings_sections', self::PAGE, self::GROUP );

		register_setting(
			self::GROUP,
			Options::DELETE_DATA,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => false,
			)
		);
		add_settings_section( 'hej_micro_uninstall', __( 'Uninstall', 'hej-microblog' ), '__return_null', self::PAGE );
		add_settings_field(
			Options::DELETE_DATA,
			__( 'Delete content', 'hej-microblog' ),
			array( self::class, 'render_delete_data' ),
			self::PAGE,
			'hej_micro_uninstall',
			array( 'label_for' => 'hej-micro-delete-data' )
		);
	}

	/**
	 * Renders the page.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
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
	 *
	 * @return void
	 */
	public static function render_delete_data(): void {
		printf(
			'<label><input name="%1$s" id="hej-micro-delete-data" type="checkbox" value="1" aria-describedby="hej-micro-delete-data-description" %2$s /> %3$s</label>',
			esc_attr( Options::DELETE_DATA ),
			checked( Options::delete_data_on_uninstall(), true, false ),
			esc_html__( 'Also remove all content when the plugin is deleted', 'hej-microblog' )
		);
		printf(
			'<p class="description" id="hej-micro-delete-data-description">%s</p>',
			esc_html__( 'Deletes all micro posts and their images that are not used elsewhere. This cannot be undone.', 'hej-microblog' )
		);
	}
}
