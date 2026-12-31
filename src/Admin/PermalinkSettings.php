<?php
/**
 * Field "Microblog base" on Settings → Permalinks.
 *
 * The permalink screen does not save unknown fields itself, so the field is
 * saved here when the screen is submitted: same nonce as the screen
 * (update-permalink), capability manage_options, sanitize_title().
 * Rewrite::maybe_flush() regenerates the rules after the slug changed.
 *
 * @package hej-microblog
 * @since   0.1.0
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Admin;

use HejChris\HejMicroblog\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Permalink setting for the URL base.
 *
 * @since 0.1.0
 */
final class PermalinkSettings {

	/**
	 * ID of the input field.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	private const string FIELD_ID = 'hej-microblog-slug';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'add_field' ) );
		add_action( 'load-options-permalink.php', array( self::class, 'save' ) );
	}

	/**
	 * Adds the field to the section "Optional" of the permalink screen.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function add_field(): void {
		add_settings_field(
			Options::SLUG,
			__( 'Microblog base', 'hej-microblog' ),
			array( self::class, 'render_field' ),
			'permalink',
			'optional',
			array( 'label_for' => self::FIELD_ID )
		);
	}

	/**
	 * Renders the field.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function render_field(): void {
		$slug = Options::get_slug();

		printf(
			'<input name="%1$s" id="%2$s" type="text" value="%3$s" class="regular-text code" placeholder="%4$s" aria-describedby="%2$s-description" />',
			esc_attr( Options::SLUG ),
			esc_attr( self::FIELD_ID ),
			esc_attr( $slug ),
			esc_attr( Options::DEFAULT_SLUG )
		);
		printf(
			'<p class="description" id="%1$s-description">%2$s <code>%3$s</code></p>',
			esc_attr( self::FIELD_ID ),
			esc_html__( 'URL base of the microblog archive and its posts, e.g.', 'hej-microblog' ),
			esc_html( home_url( '/' . $slug . '/' ) )
		);
	}

	/**
	 * Saves the field when the permalink screen is submitted.
	 *
	 * @since 0.1.0
	 *
	 * @return void
	 */
	public static function save(): void {
		// An array would become the default base: leave the stored one alone.
		if ( ! isset( $_POST[ Options::SLUG ] ) || ! is_string( $_POST[ Options::SLUG ] ) ) {
			return;
		}

		check_admin_referer( 'update-permalink' );

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$slug = Options::sanitize_slug( sanitize_text_field( wp_unslash( $_POST[ Options::SLUG ] ) ) );

		update_option( Options::SLUG, $slug, true );
	}
}
