<?php
/**
 * Section "Feeds" on Settings → Microblog, tab "General".
 *
 * Hooks into hejmicroblog_settings_sections of the settings page.
 *
 * @package hej-microblog
 * @since   0.5.0
 * @since   1.0.0-beta.2 Tab "General"; checkbox in a fieldset.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Admin;

use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\Output\PostData;

defined( 'ABSPATH' ) || exit;

/**
 * Feed settings.
 *
 * @since 0.5.0
 */
final class FeedSettings {

	/**
	 * ID of the section.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string SECTION = 'hejmicroblog_feeds';

	/**
	 * ID of the checkbox.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string FIELD_ID = 'hej-microblog-in-main-feed';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'hejmicroblog_settings_sections', array( self::class, 'add_section' ), 20, 3 );
	}

	/**
	 * Registers the setting, the section and its field.
	 *
	 * @since 0.5.0
	 * @since 1.0.0-beta.2 Only on the tab "General" (parameter $tab).
	 *
	 * @param string $tab   Tab.
	 * @param string $page  Page slug.
	 * @param string $group Option group.
	 * @return void
	 */
	public static function add_section( $tab, $page, $group ): void {
		if ( SettingsPage::TAB_GENERAL !== $tab ) {
			return;
		}

		register_setting(
			(string) $group,
			Options::IN_MAIN_FEED,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => false,
			)
		);

		add_settings_section( self::SECTION, __( 'Feeds', 'hej-microblog' ), '__return_null', (string) $page );
		add_settings_field(
			Options::IN_MAIN_FEED,
			__( 'Main feed', 'hej-microblog' ),
			array( self::class, 'render_in_main_feed' ),
			(string) $page,
			self::SECTION
		);
	}

	/**
	 * Renders the checkbox "Include micro posts in the main feed".
	 *
	 * @since 0.5.0
	 * @since 1.0.0-beta.2 In a fieldset (SettingsPage::checkbox()).
	 *
	 * @return void
	 */
	public static function render_in_main_feed(): void {
		$archive = PostData::archive_url();
		$feed    = '' !== $archive ? trailingslashit( $archive ) . 'feed/' : home_url( '/' . Options::get_slug() . '/feed/' );

		SettingsPage::checkbox(
			array(
				'name'        => Options::IN_MAIN_FEED,
				'id'          => self::FIELD_ID,
				'checked'     => Options::in_main_feed(),
				'legend'      => __( 'Main feed', 'hej-microblog' ),
				'label'       => __( 'Include micro posts in the main feed', 'hej-microblog' ),
				'description' => __( 'Category, tag and author feeds stay unchanged. The microblog always has its own feeds, also per format:', 'hej-microblog' ),
				'code'        => $feed,
			)
		);
	}
}
