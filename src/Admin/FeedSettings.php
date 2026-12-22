<?php
/**
 * Section "Feeds" on Settings → Microblog.
 *
 * Hooks into hej_microblog_settings_sections of the settings page.
 *
 * @package hej-microblog
 * @since   0.5.0
 */

declare(strict_types=1);

namespace HejChris\Microblog\Admin;

use HejChris\Microblog\Options;
use HejChris\Microblog\Output\PostData;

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
	private const string SECTION = 'hej_micro_feeds';

	/**
	 * ID of the checkbox.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private const string FIELD_ID = 'hej-micro-in-main-feed';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'hej_microblog_settings_sections', array( self::class, 'add_section' ), 20, 2 );
	}

	/**
	 * Registers the setting, the section and its field.
	 *
	 * @since 0.5.0
	 *
	 * @param string $page  Page slug.
	 * @param string $group Option group.
	 * @return void
	 */
	public static function add_section( $page, $group ): void {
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
			self::SECTION,
			array( 'label_for' => self::FIELD_ID )
		);
	}

	/**
	 * Renders the checkbox "Include micro posts in the main feed".
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	public static function render_in_main_feed(): void {
		$archive = PostData::archive_url();
		$feed    = '' !== $archive ? trailingslashit( $archive ) . 'feed/' : home_url( '/' . Options::get_slug() . '/feed/' );

		printf(
			'<label><input name="%1$s" id="%2$s" type="checkbox" value="1" aria-describedby="%2$s-description" %3$s /> %4$s</label>',
			esc_attr( Options::IN_MAIN_FEED ),
			esc_attr( self::FIELD_ID ),
			checked( Options::in_main_feed(), true, false ),
			esc_html__( 'Include micro posts in the main feed', 'hej-microblog' )
		);
		printf(
			'<p class="description" id="%1$s-description">%2$s <code>%3$s</code></p>',
			esc_attr( self::FIELD_ID ),
			esc_html__( 'Category, tag and author feeds stay unchanged. The microblog always has its own feeds, also per format:', 'hej-microblog' ),
			esc_html( $feed )
		);
	}
}
