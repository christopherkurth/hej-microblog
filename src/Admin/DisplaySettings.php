<?php
/**
 * Section "Display" on Settings → Microblog, tab "General".
 *
 * Hooks into hejmicroblog_settings_sections of the settings page.
 *
 * @package hej-microblog
 * @since   0.2.0
 * @since   0.4.0 Added "Show camera data and location in lists and archives".
 * @since   1.0.0-beta.2 Tab "General"; checkboxes in fieldsets.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Admin;

use HejChris\HejMicroblog\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Display settings.
 *
 * @since 0.2.0
 */
final class DisplaySettings {

	/**
	 * ID of the section.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const string SECTION = 'hejmicroblog_display';

	/**
	 * ID of the checkbox.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const string FIELD_ID = 'hej-microblog-show-exif';

	/**
	 * ID of the checkbox for lists.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string LISTS_FIELD_ID = 'hej-microblog-details-in-lists';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'hejmicroblog_settings_sections', array( self::class, 'add_section' ), 10, 3 );
	}

	/**
	 * Registers the setting, the section and its fields.
	 *
	 * @since 0.2.0
	 * @since 0.4.0 Added the option hejmicroblog_details_in_lists.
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
			Options::SHOW_EXIF,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => false,
			)
		);

		register_setting(
			(string) $group,
			Options::DETAILS_IN_LISTS,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => false,
			)
		);

		add_settings_section( self::SECTION, __( 'Display', 'hej-microblog' ), '__return_null', (string) $page );
		add_settings_field(
			Options::SHOW_EXIF,
			__( 'Camera data', 'hej-microblog' ),
			array( self::class, 'render_show_exif' ),
			(string) $page,
			self::SECTION
		);
		add_settings_field(
			Options::DETAILS_IN_LISTS,
			__( 'Lists and archives', 'hej-microblog' ),
			array( self::class, 'render_details_in_lists' ),
			(string) $page,
			self::SECTION
		);
	}

	/**
	 * Renders the checkbox "Show camera data and location in lists and archives".
	 *
	 * @since 0.4.0
	 * @since 1.0.0-beta.2 In a fieldset (SettingsPage::checkbox()).
	 *
	 * @return void
	 */
	public static function render_details_in_lists(): void {
		SettingsPage::checkbox(
			array(
				'name'        => Options::DETAILS_IN_LISTS,
				'id'          => self::LISTS_FIELD_ID,
				'checked'     => Options::details_in_lists(),
				'legend'      => __( 'Lists and archives', 'hej-microblog' ),
				'label'       => __( 'Show camera data and location in lists and archives', 'hej-microblog' ),
				'description' => __( 'Off: they only appear on the page of the micro post. Text, images, galleries and the post format are shown everywhere.', 'hej-microblog' ),
			)
		);
	}

	/**
	 * Renders the checkbox "Show camera data by default".
	 *
	 * @since 0.2.0
	 * @since 1.0.0-beta.2 In a fieldset (SettingsPage::checkbox()).
	 *
	 * @return void
	 */
	public static function render_show_exif(): void {
		SettingsPage::checkbox(
			array(
				'name'        => Options::SHOW_EXIF,
				'id'          => self::FIELD_ID,
				'checked'     => Options::show_exif_default(),
				'legend'      => __( 'Camera data', 'hej-microblog' ),
				'label'       => __( 'Show camera data by default', 'hej-microblog' ),
				'description' => __( 'Camera, lens and exposure of the images. Each micro post can override this in the editor sidebar “Microblog”.', 'hej-microblog' ),
			)
		);
	}
}
