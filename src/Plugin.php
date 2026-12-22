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

namespace HejChris\Microblog;

defined( 'ABSPATH' ) || exit;

use HejChris\Microblog\Admin\DisplaySettings;
use HejChris\Microblog\Admin\FediverseSettings;
use HejChris\Microblog\Admin\FeedSettings;
use HejChris\Microblog\Admin\MediaLibrary;
use HejChris\Microblog\Admin\PermalinkSettings;
use HejChris\Microblog\Admin\PostList;
use HejChris\Microblog\Admin\SeoSettings;
use HejChris\Microblog\Admin\SettingsPage;
use HejChris\Microblog\Admin\SystemStatus;
use HejChris\Microblog\Blocks\Blocks;
use HejChris\Microblog\Bricks\Integration as BricksIntegration;
use HejChris\Microblog\Cli\GpsCommand;
use HejChris\Microblog\Cli\ImageSocialiserCommand;
use HejChris\Microblog\Editor\BlockTypes;
use HejChris\Microblog\Editor\Editor;
use HejChris\Microblog\Editor\FormatTemplates;
use HejChris\Microblog\Fediverse\ActivityPub;
use HejChris\Microblog\Fediverse\Attachments;
use HejChris\Microblog\Fediverse\FederationGate;
use HejChris\Microblog\Feed\FeedContent;
use HejChris\Microblog\Location\GeoMeta;
use HejChris\Microblog\Location\HejLocation;
use HejChris\Microblog\Feed\MainFeed;
use HejChris\Microblog\Media\AttachmentGps;
use HejChris\Microblog\Media\AttachmentMeta;
use HejChris\Microblog\Output\ArchiveTitle;
use HejChris\Microblog\Output\ContentFilters;
use HejChris\Microblog\Output\FrontendAssets;
use HejChris\Microblog\Output\GallerySlider;
use HejChris\Microblog\Rest\GpsController;
use HejChris\Microblog\Rest\LocationController;
use HejChris\Microblog\Seo\ImageSocialiser;
use HejChris\Microblog\Seo\Robots;
use HejChris\Microblog\Seo\SeoPress;
use HejChris\Microblog\Seo\Sitemaps;
use HejChris\Microblog\Templates\BlockTemplates;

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
