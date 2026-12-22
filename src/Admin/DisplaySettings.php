<?php
/**
 * Section "Display" on Settings → Microblog.
 *
 * Hooks into hej_microblog_settings_sections of the settings page.
 *
 * @package hej-microblog
 * @since   0.2.0
 * @since   0.4.0 Added "Show camera data and location in lists and archives".
 */

declare(strict_types=1);

namespace HejChris\Microblog\Admin;

use HejChris\Microblog\Options;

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
	private const string SECTION = 'hej_micro_display';

	/**
	 * ID of the checkbox.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const string FIELD_ID = 'hej-micro-show-exif';

	/**
	 * ID of the checkbox for lists.
	 *
	 * @since 0.4.0
	 * @var string
	 */
	private const string LISTS_FIELD_ID = 'hej-micro-details-in-lists';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'hej_microblog_settings_sections', array( self::class, 'add_section' ), 10, 2 );
	}

	/**
	 * Registers the setting, the section and its fields.
	 *
	 * @since 0.2.0
	 * @since 0.4.0 Added the option hej_micro_details_in_lists.
	 *
	 * @param string $page  Page slug.
	 * @param string $group Option group.
	 * @return void
	 */
	public static function add_section( $page, $group ): void {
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
			self::SECTION,
			array( 'label_for' => self::FIELD_ID )
		);
		add_settings_field(
			Options::DETAILS_IN_LISTS,
			__( 'Lists and archives', 'hej-microblog' ),
			array( self::class, 'render_details_in_lists' ),
			(string) $page,
			self::SECTION,
			array( 'label_for' => self::LISTS_FIELD_ID )
		);
	}

	/**
	 * Renders the checkbox "Show camera data and location in lists and archives".
	 *
	 * @since 0.4.0
	 *
	 * @return void
	 */
	public static function render_details_in_lists(): void {
		printf(
			'<label><input name="%1$s" id="%2$s" type="checkbox" value="1" aria-describedby="%2$s-description" %3$s /> %4$s</label>',
			esc_attr( Options::DETAILS_IN_LISTS ),
			esc_attr( self::LISTS_FIELD_ID ),
			checked( Options::details_in_lists(), true, false ),
			esc_html__( 'Show camera data and location in lists and archives', 'hej-microblog' )
		);
		printf(
			'<p class="description" id="%1$s-description">%2$s</p>',
			esc_attr( self::LISTS_FIELD_ID ),
			esc_html__( 'Off: they only appear on the page of the micro post. Text, images, galleries and the post format are shown everywhere.', 'hej-microblog' )
		);
	}

	/**
	 * Renders the checkbox "Show camera data by default".
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function render_show_exif(): void {
		printf(
			'<label><input name="%1$s" id="%2$s" type="checkbox" value="1" aria-describedby="%2$s-description" %3$s /> %4$s</label>',
			esc_attr( Options::SHOW_EXIF ),
			esc_attr( self::FIELD_ID ),
			checked( Options::show_exif_default(), true, false ),
			esc_html__( 'Show camera data by default', 'hej-microblog' )
		);
		printf(
			'<p class="description" id="%1$s-description">%2$s</p>',
			esc_attr( self::FIELD_ID ),
			esc_html__( 'Camera, lens and exposure of the images. Each micro post can override this in the editor sidebar “Microblog”.', 'hej-microblog' )
		);
	}
}
