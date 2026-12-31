<?php
/**
 * Tab "Fediverse" on Settings → Microblog.
 *
 * Only if the ActivityPub plugin is active on this site; without it the
 * section does not exist. Shows whether ActivityPub federates micro posts
 * (decided by the post types selected in the ActivityPub settings) and the
 * option to hold back the federation while images still contain location
 * data. Hooks into hejmicroblog_settings_sections.
 *
 * @package hej-microblog
 * @since   0.6.0
 * @since   1.0.0-beta.2 Own tab "Fediverse", section without heading; checkbox in a fieldset.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog\Admin;

use HejChris\HejMicroblog\Fediverse\ActivityPub;
use HejChris\HejMicroblog\Options;
use HejChris\HejMicroblog\PostType;

defined( 'ABSPATH' ) || exit;

/**
 * Fediverse settings.
 *
 * @since 0.6.0
 */
final class FediverseSettings {

	/**
	 * ID of the section.
	 *
	 * @since 0.6.0
	 * @var string
	 */
	private const string SECTION = 'hejmicroblog_fediverse';

	/**
	 * ID of the checkbox.
	 *
	 * @since 0.6.0
	 * @var string
	 */
	private const string FIELD_ID = 'hej-microblog-hold-federation';

	/**
	 * Registers the hooks.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'hejmicroblog_settings_sections', array( self::class, 'add_section' ), 10, 3 );
	}

	/**
	 * Registers the setting, the section and its fields (only with ActivityPub).
	 *
	 * @since 0.6.0
	 * @since 1.0.0-beta.2 Only on the tab "Fediverse" (parameter $tab).
	 *
	 * @param string $tab   Tab.
	 * @param string $page  Page slug.
	 * @param string $group Option group.
	 * @return void
	 */
	public static function add_section( $tab, $page, $group ): void {
		// The tab only exists with ActivityPub; the check keeps the setting
		// unregistered if someone fires the action for it anyway.
		if ( SettingsPage::TAB_FEDIVERSE !== $tab || ! ActivityPub::is_active() ) {
			return;
		}

		register_setting(
			(string) $group,
			Options::HOLD_FEDERATION,
			array(
				'type'              => 'boolean',
				'default'           => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => false,
			)
		);

		// No heading: the tab already says it.
		add_settings_section( self::SECTION, '', array( self::class, 'render_intro' ), (string) $page );
		add_settings_field(
			'hejmicroblog_activitypub_status',
			__( 'ActivityPub', 'hej-microblog' ),
			array( self::class, 'render_status' ),
			(string) $page,
			self::SECTION
		);
		add_settings_field(
			Options::HOLD_FEDERATION,
			__( 'Location data', 'hej-microblog' ),
			array( self::class, 'render_hold' ),
			(string) $page,
			self::SECTION
		);
	}

	/**
	 * Renders the introduction of the section.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function render_intro(): void {
		printf(
			'<p>%s</p>',
			esc_html__( 'If the ActivityPub plugin federates micro posts, they are published as notes in the Fediverse (e.g. Mastodon), without title, with their images as attachments. Whether micro posts are federated is decided by the supported post types in the ActivityPub settings of this site.', 'hej-microblog' )
		);
	}

	/**
	 * Renders the status of ActivityPub.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 */
	public static function render_status(): void {
		if ( ! ActivityPub::is_active() ) {
			return;
		}

		if ( ! ActivityPub::supports_micro() ) {
			$type  = get_post_type_object( PostType::NAME );
			$label = null !== $type ? (string) $type->labels->name : PostType::NAME;

			printf(
				'<div class="notice notice-info inline"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
				esc_html(
					sprintf(
						/* translators: %s: name of the post type, e.g. "Micro posts". */
						__( 'Micro posts are not federated. To federate them, select "%s" under "Supported post types" in the ActivityPub settings.', 'hej-microblog' ),
						$label
					)
				),
				esc_url( ActivityPub::settings_url() ),
				esc_html__( 'ActivityPub settings', 'hej-microblog' )
			);
			return;
		}

		$max = ActivityPub::max_attachments( 0 );

		printf(
			'<p>%1$s</p><p class="description">%2$s</p><p><a href="%3$s">%4$s</a></p>',
			esc_html__( 'Micro posts are federated.', 'hej-microblog' ),
			esc_html(
				sprintf(
					/* translators: 1: version of the ActivityPub plugin, 2: maximum number of media attachments. */
					_n(
						'ActivityPub %1$s sends at most %2$d image per post as attachment (Mastodon shows up to 4).',
						'ActivityPub %1$s sends at most %2$d images per post as attachments (Mastodon shows up to 4).',
						$max,
						'hej-microblog'
					),
					ActivityPub::version(),
					$max
				)
			),
			esc_url( ActivityPub::settings_url() ),
			esc_html__( 'ActivityPub settings', 'hej-microblog' )
		);
	}

	/**
	 * Renders the checkbox "Hold back federation".
	 *
	 * @since 0.6.0
	 * @since 1.0.0-beta.2 In a fieldset (SettingsPage::checkbox()).
	 *
	 * @return void
	 */
	public static function render_hold(): void {
		SettingsPage::checkbox(
			array(
				'name'        => Options::HOLD_FEDERATION,
				'id'          => self::FIELD_ID,
				'checked'     => Options::hold_federation(),
				'legend'      => __( 'Location data', 'hej-microblog' ),
				'label'       => __( 'Do not federate micro posts while location data could not be removed from an image or video', 'hej-microblog' ),
				'description' => __( 'Applies to images and videos whose check failed or is not finished. The editor shows a notice. After the location data is removed, the micro post is federated with the next save.', 'hej-microblog' ),
			)
		);
	}
}
