<?php
/**
 * Boots HEJ Microblog.
 *
 * @package hej-microblog
 * @since   0.1.0
 * @since   0.2.0 Boots the editor, the post meta, the display settings and the admin bar.
 * @since   0.3.0 Boots the location data removal of images, its REST API, media library, system status and WP-CLI.
 * @since   0.4.0 Boots the output: frontend assets, content filters, gallery slider, archive titles, blocks, block templates and Bricks.
 * @since   0.5.0 Boots feeds, robots, SEOPress, Image Socialiser and sitemaps.
 * @since   0.6.0 Boots the Geodata fields, "Location from photo", ActivityPub and its settings, the format column of the admin list.
 * @since   1.0.0-beta.1 Boots the Git Updater integration.
 * @since   1.0.0-beta.2 No longer boots the Git Updater integration and the asset path filter.
 */

declare(strict_types=1);

namespace HejChris\HejMicroblog;

defined( 'ABSPATH' ) || exit;

use HejChris\HejMicroblog\Admin\DisplaySettings;
use HejChris\HejMicroblog\Admin\FediverseSettings;
use HejChris\HejMicroblog\Admin\FeedSettings;
use HejChris\HejMicroblog\Admin\MediaLibrary;
use HejChris\HejMicroblog\Admin\PermalinkSettings;
use HejChris\HejMicroblog\Admin\PostList;
use HejChris\HejMicroblog\Admin\SeoSettings;
use HejChris\HejMicroblog\Admin\SettingsPage;
use HejChris\HejMicroblog\Admin\SystemStatus;
use HejChris\HejMicroblog\Blocks\Blocks;
use HejChris\HejMicroblog\Bricks\Integration as BricksIntegration;
use HejChris\HejMicroblog\Cli\GpsCommand;
use HejChris\HejMicroblog\Cli\ImageSocialiserCommand;
use HejChris\HejMicroblog\Editor\BlockTypes;
use HejChris\HejMicroblog\Editor\Editor;
use HejChris\HejMicroblog\Editor\FormatTemplates;
use HejChris\HejMicroblog\Fediverse\ActivityPub;
use HejChris\HejMicroblog\Fediverse\Attachments;
use HejChris\HejMicroblog\Fediverse\FederationGate;
use HejChris\HejMicroblog\Feed\FeedContent;
use HejChris\HejMicroblog\Location\GeoMeta;
use HejChris\HejMicroblog\Location\HejLocation;
use HejChris\HejMicroblog\Feed\MainFeed;
use HejChris\HejMicroblog\Media\AttachmentGps;
use HejChris\HejMicroblog\Media\AttachmentMeta;
use HejChris\HejMicroblog\Output\ArchiveTitle;
use HejChris\HejMicroblog\Output\ContentFilters;
use HejChris\HejMicroblog\Output\FrontendAssets;
use HejChris\HejMicroblog\Output\GallerySlider;
use HejChris\HejMicroblog\Rest\GpsController;
use HejChris\HejMicroblog\Rest\LocationController;
use HejChris\HejMicroblog\Seo\ImageSocialiser;
use HejChris\HejMicroblog\Seo\Robots;
use HejChris\HejMicroblog\Seo\SeoPress;
use HejChris\HejMicroblog\Seo\Sitemaps;
use HejChris\HejMicroblog\Templates\BlockTemplates;

/**
 * Wires up all components. Later stages add their components here.
 *
 * @since 0.1.0
 */
final class Plugin {

	/**
	 * Whether boot() already ran.
	 *
	 * @since 0.1.0
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Registers the hooks of all components (once).
	 *
	 * @since 0.1.0
	 * @since 0.2.0 Added the editor, the post meta, the display settings and the admin bar.
	 * @since 0.3.0 Added the location data removal, its REST API, media library, system status and WP-CLI.
	 * @since 0.4.0 Added the output (assets, content filters, slider, archive titles, blocks, templates, Bricks).
	 * @since 0.5.0 Added feeds, robots, SEOPress, Image Socialiser, sitemaps and their settings.
	 * @since 0.6.0 Added the Geodata fields, the location REST API, ActivityPub, attachments, the federation gate and their settings.
	 * @since 1.0.0-beta.1 Added the Git Updater integration.
	 * @since 1.0.0-beta.2 Removed the Git Updater integration and Assets::register(); added HejLocation.
	 *
	 * @return void
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		I18n::register();
		PostType::register();
		PostSlug::register();
		FallbackTitle::register();
		Rewrite::register();
		PostMeta::register();
		FormatTemplates::register();
		BlockTypes::register();
		Editor::register();
		AdminBar::register();
		AttachmentMeta::register();
		AttachmentGps::register();
		GpsController::register();
		GpsCommand::register();
		FrontendAssets::register();
		ContentFilters::register();
		GallerySlider::register();
		ArchiveTitle::register();
		Blocks::register();
		BlockTemplates::register();
		BricksIntegration::register();
		MainFeed::register();
		FeedContent::register();
		Robots::register();
		SeoPress::register();
		ImageSocialiser::register();
		ImageSocialiserCommand::register();
		Sitemaps::register();
		GeoMeta::register();
		LocationController::register();
		HejLocation::register();
		ActivityPub::register();
		Attachments::register();
		FederationGate::register();

		if ( is_admin() ) {
			PermalinkSettings::register();
			SettingsPage::register();
			DisplaySettings::register();
			FeedSettings::register();
			SeoSettings::register();
			FediverseSettings::register();
			SystemStatus::register();
			MediaLibrary::register();
			PostList::register();
		}
	}
}
