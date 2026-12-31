# Changelog

All notable changes to HEJ Microblog.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Versions 0.x were internal development versions. 1.0.0-beta.1 is the first public release; versions with a suffix (`-beta.N`, `-rc.N`) are pre-releases.

## [Unreleased]

## [1.0.0-rc.1] – 2026-12-31

Tested with: WordPress 7.2 and 6.8 · Bricks 2.5.1 · HEJ Location 1.0.4 · SEOPress 10.5.2 · ActivityPub 9.6.0 · PHP 8.3 and 8.5

Every name of the plugin now has the prefix `hejmicroblog_`, also the stored data: **existing sites need a migration**, see [Update from 1.0.0-beta.2 or older](https://github.com/christopherkurth/hej-microblog/blob/main/readme.md#update-from-100-beta2-or-older); new installations need nothing. This version closes privacy gaps: stored coordinates of photos could be read through XML-RPC, and micro posts with a password revealed parts of their content. Location data is now also removed from videos and motion photos. WordPress 6.8 or later is required.

### Breaking

- **New prefix everywhere, without aliases.** The stored data is moved once with `bin/migrate-prefix.php`; code of your own needs the new names by hand.

  | Up to 1.0.0-beta.2 | Since 1.0.0-rc.1 | What |
  | --- | --- | --- |
  | `hej_microblog_…` | `hejmicroblog_…` | hooks and public functions, e.g. `hejmicroblog_get_location()` |
  | `HEJ_MICROBLOG_…` | `HEJMICROBLOG_…` | constants |
  | `HejChris\Microblog` | `HejChris\HejMicroblog` | PHP namespace |
  | `hej_micro` | `hejmicroblog` | post type, and core hooks derived from it (`save_post_hejmicroblog`) |
  | `_hej_micro_…` | `_hejmicroblog_…` | post and attachment meta |
  | `hej_micro_…` | `hejmicroblog_…` | options, transients, settings groups, list table columns, error codes |
  | `hej-micro/…` | `hej-microblog/…` | blocks |
  | `hej-micro/v1` | `hej-microblog/v1` | REST routes |
  | `wp hej-micro` | `wp hej-microblog` | WP-CLI |
  | `{micro_…}` | `{hejmicroblog_…}` | Bricks dynamic tags |
  | `hej_micro_post_format` | `hejmicroblog_post_format` | Bricks condition |
  | `.hej-micro-…`, `--hej-micro-…` | `.hej-microblog-…`, `--hej-microblog-…` | CSS classes, IDs, custom properties |
  | `hej-micro-…` | `hejmicroblog-…` | script and style handles |
  | `hejMicro…` | `hejmicroblog…` | JavaScript globals |
  | `single-hej_micro.html`, `archive-hej_micro.html` | `single-hejmicroblog.html`, `archive-hejmicroblog.html` | block templates |

  Unchanged: slug and text domain, the URLs (`/micro/…`) and timestamp slugs, `geo_*`, `data-micro-format`.
- **HEJ Location** needs 1.0.4 or later: its filter is now `hejlocation_attachment_gps`.
- **WordPress 6.8 or later is required.** WordPress loads the bundled translations itself (`Domain Path`); `load_plugin_textdomain()` is gone.

### Security

- The stored location of photos and videos (`_hejmicroblog_gps`), its status and its report could be read, changed and deleted through XML-RPC by everyone who may edit the file. So coordinates could be read, and a status set to `removed` opened the federation of a photo that still had its location. Now no user has access to these fields (`auth_callback` is always `false`; only super admins of a multisite network still pass, WordPress makes that exception itself).
- Micro posts with a password no longer reveal anything of their content before the password is entered: no camera data (blocks, Bricks tags, functions, ActivityPub), the display title is always the date, no automatic description (also not from the excerpt), no photo of the post and no generated card as `og:image` or `twitter:image` (also not the featured image that SEOPress sets itself). A card title stored for Image Socialiser is replaced when a password is set later. Micro posts that already have a password: save them once, or run `wp hej-microblog image-socialiser sync-titles`.
- The location of a micro post with a password is no longer shown before the password is entered, and never sent to the Fediverse.
- With HEJ Location 1.0.4, saving a micro post in the editor could make a private location public again and store its coordinates more precisely than chosen in HEJ Location, because both plugins registered `geo_*`. HEJ Location is now the only one that manages the location of micro posts once they are enabled there.
- A post that still has a location of HEJ Location while micro posts are not enabled there no longer takes over the exact coordinates of a photo (REST error `hejmicroblog_location_set_by_hej_location`, 409).
- With several `geo_public` rows, one that is not `1` keeps the location private.
- Media library: column and field "Location data" only for media the user may edit. "Location data removed" told others that a photo contained a location.
- List of micro posts: the first words of the text only for users who may read the post (with a password: edit it), otherwise the date. Before, contributors and authors saw the beginning of drafts and private posts of others.
- The permission check of the other registered fields (`_hejmicroblog_show_exif`, `_hejmicroblog_robots`, `geo_*`) uses the user it is asked about, not the current one.

### Added

- Location data is removed from videos (MP4, MOV, M4V, 3GP/3G2): `©xyz` and `loci` in `udta`, location keys in `meta` (`keys`/`ilst`, ISO and QuickTime layout), XMP in `uuid` and `udta/XMP_`, fragments and the EXIF GPS of an embedded cover image, in place with the same length and without loading the video into memory. Videos get the same status, private storage (source `quicktime`), "Remove location data again", federation hold and "Use location from photo or video" as images; HEJ Location gets their coordinates too. Video blocks, videos in "Media & Text" and "Cover" and classic `<video>`/`[video]` count (`PostImages::media_ids()`)
- Motion photos: the video in a JPEG (also after MPF images and vendor trailers) or in HEIC/HEIF (`mpvd`, appended MP4, image sequences) is cleaned too; the still image stays unchanged
- New reasons for the status "failed": `location_track` (a track records the position while filming: `gpmd`, `camm`, `rtmd` or timed metadata with a location key; reported, not removed), `unknown_track`, `compressed_movie` (`moov/cmov`, not unpacked), `residual_location` (ISO 6709 text left in `udta` or `meta` after cleaning, found by a last search that does not trust the other rules), `unexpected_error` (any error while checking or cleaning: the upload or save goes on, the original stays, the temporary file is deleted), `video_unreadable`, `limit_exceeded`, `xmp_encoding`
- The metadata track of Google motion photos (`mett` with `application/motionphoto-image-meta`, or the older `application/microvideo-image-meta-stream`) is accepted once its sample parses completely as scores, timestamps and flags; other `mett` types stay `unknown_track`
- Files with a well-formed `ftyp` but an unknown brand are checked as videos (by stream) if they have a `moov` box, otherwise `unsupported_format`; files of an unknown format are no longer loaded into memory
- The editor shows a calm note for videos in formats the plugin cannot check (WebM, OGV …); they do not hold back federation

### Changed

- The notice about missing requirements appears only on the settings page and the screens of micro posts, no longer after activation on any page or in the media library. The transient `hejmicroblog_activation_check` is gone.
- Next to Yoast SEO, Rank Math, All in One SEO or The SEO Framework, the settings page and the help text of "Indexing" in the editor name the plugin and say what to set there. The former notice said that the core sitemap still lists only indexable micro posts, but these plugins replace it with their own. What the plugin does is unchanged.
- With Slim SEO, a notice on the settings page says that the indexing applies, that the sitemap comes from Slim SEO, and that a noindex set there always stays.
- The introduction of the tab "Search engines" only says what is true next to the active SEO plugin.
- The notices about contradicting robots settings of SEOPress only appear while SEOPress outputs the robots tag ("Titles & Metas" on).
- The setting "Social image" is hidden while "Social Networks" is off in SEOPress, because it has no effect then. The stored value stays.

### Fixed

- XMP in UTF-16 or UTF-32 was not read, so its location stayed in the file; it is now read and cleaned in its own encoding (or reported as `xmp_encoding`)
- An MP4 appended to a JPEG (motion photo) kept its location
- On a new site without an uploads folder, the system status and the notice on the micro post screens said that location data cannot be removed. WordPress creates the folder with the first upload, so the nearest existing parent folder now decides; the check itself creates nothing. A file in place of the folder, or an error from `wp_upload_dir()`, counts as not writable.
- An array as URL parameter `post_format` or `post_status` caused a PHP warning in the list of micro posts; it now counts as not set. An array as "Microblog base" no longer resets the stored base.

### Development

- `bin/migrate-prefix.php` (not in the release ZIP): moves the data of existing sites to the new names, with a dry run by default, a comparison of the figures and a final search; stops at the first database error and goes on from there when it is run again
- Test suite, taken over from the former theme module and adapted to the plugin: `composer test` (no WordPress: removal of location data from JPEG, PNG, WebP, HEIC and AVIF; indexing rules; also the new `tests` job in `lint.yml`) and `composer test:playground` (render tests with WP-CLI in throwaway WordPress Playground sites, with and without SEOPress and ActivityPub). All test data is invented; the tests are not part of the release
- Tests: `tests/standalone/video-test.php` (every location of video metadata, broken and truncated files, limits, a 400 MB sparse video with `memory_limit=32M`, also with an unknown brand, all ISO 6709 forms, random changes of the metadata from the seed), PHP-built HEIC/AVIF containers, motion photos and UTF-16 XMP in `gps-test.php`, uploads in the Playground (`tests/wordpress/media-test.php`). Random values come from one seed (`HEJ_TESTS_SEED`); skipped checks are listed at the end
- Test passes `hej-location`, `migrate` and `migrate-network` in `composer test:playground`; all passes run at the same time
- Test pass `seo-plugins` in `composer test:playground`: notices, editor, robots tag and social image field next to other SEO plugins, one process per scenario
- `tests/wordpress/access-test.php` in the passes `core` and `integrations`: XML-RPC, roles, micro posts with a password, admin lists, notices, German texts
- `CHANGELOG.md` is no longer in the release ZIP; `readme.txt` links to it. `assets/icons/NOTICE.md` is now `NOTICE.txt`.
- `bin/check-version.sh` also checks that the oldest supported WordPress is the same everywhere.

## [1.0.0-beta.2] – 2026-12-22

Tested with: WordPress 7.2 · Bricks 2.5 · HEJ Location 1.0.1 · PHP 8.4

HEJ Microblog is now a standalone plugin, developed only in its own repository. It is no longer a module of a theme. Its own hooks and public functions now use the prefix `hej_microblog_`. Data, settings, URLs, blocks, REST routes, the WP-CLI command and the Bricks tags are unchanged, so no data changes on update.

### Breaking

- **Hooks and public functions renamed** to the prefix `hej_microblog_`, without aliases for the old names: code that hooks into HEJ Microblog or calls its functions must use the new names. The filter `hej_micro/prerelease_updates` is removed (see "Removed").

  | Old | New | Type |
  | --- | --- | --- |
  | `hej_micro/activitypub_dedupe_images` | `hej_microblog_activitypub_dedupe_images` | filter |
  | `hej_micro/activitypub_location` | `hej_microblog_activitypub_location` | filter |
  | `hej_micro/activitypub_support` | `hej_microblog_activitypub_support` | filter |
  | `hej_micro/admin_bar_after` | `hej_microblog_admin_bar_after` | filter |
  | `hej_micro/allowed_blocks` | `hej_microblog_allowed_blocks` | filter |
  | `hej_micro/alt_filename_patterns` | `hej_microblog_alt_filename_patterns` | filter |
  | `hej_micro/archive_indexable` | `hej_microblog_archive_indexable` | filter |
  | `hej_micro/archive_title` | `hej_microblog_archive_title` | filter |
  | `hej_micro/attachment_gps` | `hej_microblog_attachment_gps` | filter |
  | `hej_micro/auto_camera_data` | `hej_microblog_auto_camera_data` | filter |
  | `hej_micro/bricks_format_attributes` | `hej_microblog_bricks_format_attributes` | filter |
  | `hej_micro/camera_data_parts` | `hej_microblog_camera_data_parts` | filter |
  | `hej_micro/camera_data_separator` | `hej_microblog_camera_data_separator` | filter |
  | `hej_micro/comments_label` | `hej_microblog_comments_label` | filter |
  | `hej_micro/contexts` | `hej_microblog_contexts` | filter |
  | `hej_micro/details_context` | `hej_microblog_details_context` | filter |
  | `hej_micro/editor_unloaded_blocks` | `hej_microblog_editor_unloaded_blocks` | filter |
  | `hej_micro/fallback_title` | `hej_microblog_fallback_title` | filter |
  | `hej_micro/fallback_title_words` | `hej_microblog_fallback_title_words` | filter |
  | `hej_micro/feed_title` | `hej_microblog_feed_title` | filter |
  | `hej_micro/format_icons` | `hej_microblog_format_icons` | filter |
  | `hej_micro/format_labels` | `hej_microblog_format_labels` | filter |
  | `hej_micro/format_templates` | `hej_microblog_format_templates` | filter |
  | `hej_micro/gallery_slider` | `hej_microblog_gallery_slider` | filter |
  | `hej_micro/gallery_slider_aspect_ratio` | `hej_microblog_gallery_slider_aspect_ratio` | filter |
  | `hej_micro/gps_removed` | `hej_microblog_gps_removed` | action |
  | `hej_micro/hold_federation` | `hej_microblog_hold_federation` | filter |
  | `hej_micro/image_socialiser_available` | `hej_microblog_image_socialiser_available` | filter |
  | `hej_micro/image_socialiser_sync_title` | `hej_microblog_image_socialiser_sync_title` | filter |
  | `hej_micro/indexable` | `hej_microblog_indexable` | filter |
  | `hej_micro/location` | `hej_microblog_location` | filter |
  | `hej_micro/location_address` | `hej_microblog_location_address` | filter |
  | `hej_micro/location_from_image` | `hej_microblog_location_from_image` | filter |
  | `hej_micro/location_from_image_saved` | `hej_microblog_location_from_image_saved` | action |
  | `hej_micro/location_public` | `hej_microblog_location_public` | filter |
  | `hej_micro/location_ui` | `hej_microblog_location_ui` | filter |
  | `hej_micro/main_feed_post_types` | `hej_microblog_main_feed_post_types` | filter |
  | `hej_micro/meta_description` | `hej_microblog_meta_description` | filter |
  | `hej_micro/meta_description_length` | `hej_microblog_meta_description_length` | filter |
  | `hej_micro/post_formats` | `hej_microblog_post_formats` | filter |
  | `hej_micro/restrict_post_formats_to_micro` | `hej_microblog_restrict_post_formats_to_micro` | filter |
  | `hej_micro/seo_mode` | `hej_microblog_seo_mode` | filter |
  | `hej_micro/settings/sections` | `hej_microblog_settings_sections` | action |
  | `hej_micro/show_details` | `hej_microblog_show_details` | filter |
  | `hej_micro/show_exif` | `hej_microblog_show_exif` | filter |
  | `hej_micro/sitemap_query_args` | `hej_microblog_sitemap_query_args` | filter |
  | `hej_micro/social_image_source` | `hej_microblog_social_image_source` | filter |
  | `hej_micro/syndication_contexts` | `hej_microblog_syndication_contexts` | filter |
  | `hej_micro/system_status` | `hej_microblog_system_status` | filter |
  | `hej_micro/template_reactions` | `hej_microblog_template_reactions` | filter |

  | Old | New |
  | --- | --- |
  | `hej_micro_get_fallback_title()` | `hej_microblog_get_fallback_title()` |
  | `hej_micro_get_slug()` | `hej_microblog_get_slug()` |
  | `hej_micro_show_exif()` | `hej_microblog_show_exif()` |
  | `hej_micro_get_attachment_gps()` | `hej_microblog_get_attachment_gps()` |
  | `hej_micro_get_gps_status()` | `hej_microblog_get_gps_status()` |
  | `hej_micro_get_format()` | `hej_microblog_get_format()` |
  | `hej_micro_get_format_url()` | `hej_microblog_get_format_url()` |
  | `hej_micro_get_camera_data()` | `hej_microblog_get_camera_data()` |
  | `hej_micro_get_location()` | `hej_microblog_get_location()` |
  | `hej_micro_show_details()` | `hej_microblog_show_details()` |
  | `hej_micro_is_indexable()` | `hej_microblog_is_indexable()` |
  | `hej_micro_get_comments_url()` | `hej_microblog_get_comments_url()` |
  | `hej_micro_get_comments_label()` | `hej_microblog_get_comments_label()` |
  | `hej_micro_is_federation_held()` | `hej_microblog_is_federation_held()` |

  Not renamed, because stored data or interfaces depend on them: the post type `hej_micro` and the core hooks derived from it (e.g. `save_post_hej_micro`), the post and attachment meta `_hej_micro_…`, the options `hej_micro_…` (and the settings sections and transient named like them; the settings groups changed, see below), the blocks and REST namespace `hej-micro/…`, the REST error codes `hej_micro_…`, the WP-CLI command `wp hej-micro`, the Bricks tags `{micro_…}` and the Bricks condition `hej_micro_post_format`, CSS classes, script handles, URLs and template slugs.
- **No more updates through Git Updater** (see "Removed"): a site running 1.0.0-beta.1 does not get this version offered. Install 1.0.0-beta.2 once from the release ZIP (**Plugins → Add New → Upload Plugin**, then "Replace current with uploaded"); settings and content stay.
- **Settings in tabs, one option group per tab:** the action `hej_microblog_settings_sections` now fires once per tab and gets a new first parameter: `( $tab, $page, $group )` instead of `( $page, $group )`. `$page` is the tab's page slug (`hej-microblog-<tab>` instead of `hej-microblog`) and `$group` its option group (`hej_micro_settings_<tab>`); the single group `hej_micro_settings` and the constant `SettingsPage::GROUP` are gone. Callbacks check `$tab` and register their settings on the group of the tab that shows them, with `add_action( …, …, 10, 3 )`. One group for all tabs would not work: options.php stores every option of the submitted group and resets those missing from the request. The groups are not stored, so nothing changes in the database.
- With **HEJ Location** older than 1.0.1, its integration only knows the old hook names and no longer hides the location panel of micro posts. Update HEJ Location to 1.0.1 or later.

### Fixed

- Block theme template of a single micro post: the comments title no longer shows the empty post title ("2 responses to “”"); it reads "One response" / "2 responses" (`showPostTitle` off), and nothing without comments. Sites that customized the template in the Site Editor keep their own copy.

### Added

- "Settings" link to Settings → Microblog in the plugin list
- HEJ Location integration: HEJ Microblog answers HEJ Location's filter `hej_location_attachment_gps` itself (priority 10) with the location it stored before removing it from the image files, in HEJ Location's format (`lat`, `lng` as float, `captured_at` as Unix time from the GPS time stamp or the camera's capture time, otherwise `null`). An earlier answer is kept; without stored data the answer is `null`. Without HEJ Location nothing happens (`Location\HejLocation`)
- `readme.txt` for WordPress.org
- Development tools: Composer with PHPCS (WordPress Coding Standards, PHPCompatibility for PHP 8.3+) and PHPStan (level 6, stubs for WP-CLI, Bricks, ActivityPub and Image Socialiser), ESLint and Stylelint through `@wordpress/scripts` (the scripts keep shipping without a build step)
- `bin/build-release.sh` (release folder and ZIP by `.distignore`, checks that every translation file is present) and `bin/check-version.sh`
- GitHub Actions: `lint.yml` (`php -l` with PHP 8.3, PHPCS, PHPStan, JS and CSS lint, Plugin Check on the release folder) and `release.yml` (GitHub release on a version tag; versions with a suffix such as `1.0.0-beta.2` as pre-release)
- `CLAUDE.md` with architecture, rules and commands
- `bin/check-translations.php`: checks that `.mo` and script JSON hold exactly what WP-CLI builds from the current `.po`
- WordPress.org assets in `.wordpress-org/` (icons, banner, screenshots) with a `README.md`; not part of the release ZIP
- `composer screenshots` (`bin/screenshots/`): the WordPress.org screenshots, taken with Playwright in a throwaway WordPress Playground with invented content; photos get invented camera and GPS data, and the run checks that the plugin removed the location data. Captions in `readme.txt` under "Screenshots"; dev dependencies `@playwright/test` and `@wp-playground/cli`

### Changed

- **Settings → Microblog in tabs**, built and styled like HEJ Location (`nav-tab-wrapper`, parameter `tab`, `aria-current` on the open tab): "General" (Microblog base, Display, Feeds), "Search engines" (indexing, social image and the SEOPress notices), "Fediverse" (only with ActivityPub) and "Advanced" (Uninstall, then the system status outside the form). An unknown or unavailable tab opens "General". Each tab is saved on its own and stays open after saving, with the success notice; the values of the other tabs are kept. Option names, defaults and their effect are unchanged
- Settings page heading and browser title "HEJ Microblog" (not translated); the menu item stays "Microblog"
- Settings page: checkboxes in fieldsets with one label each and their description linked (`aria-describedby`); the "Delete content" description starts with "Warning:"; the system status is a list with the state in words ("Available", "Missing (required)", "Not available") and decorative icons, no longer a table where colour carried the state; layout styles in `assets/css/settings.css`, loaded only on this page, also for narrow windows
- The system status notice ("HEJ Microblog cannot remove location data from images") links to the tab "Advanced"
- "Social image" (tab "Search engines") only appears where it has an effect: without SEOPress not at all; with SEOPress alone as one sentence ("Micro posts use their first image, otherwise the default image of SEOPress.") and a line that links Image Socialiser as optional, without a choice and without a notice; with SEOPress and Image Socialiser active the three options as before, with a short explanation of Image Socialiser, a link to its settings and the existing notices. The disabled options and the notice "Image Socialiser is not active" are gone. While the choice is not shown, its setting is not registered, so saving the tab keeps the stored value of `hej_micro_social_image`. Option, values, default and the decision in `Seo\SocialImage` are unchanged
- Plugin only: the double-load guard, the asset URL lookup for a copy bundled inside a theme and the filter `load_script_textdomain_relative_path` are gone; asset URLs come from `plugins_url()`, and WordPress derives the script translation paths (`assets/js/…`) itself
- Translations are loaded with `load_plugin_textdomain()` (still on `after_setup_theme`); WordPress reloads them after a locale switch, and a language pack in `wp-content/languages/plugins/` takes precedence over the bundled files
- `HEJ_MICROBLOG_VERSION` is a literal instead of being read from the plugin header
- Plugin header: `Plugin URI` is the GitHub repository, `Author URI` has no tracking parameters
- The compiled German translations (`.mo`, JSON for the editor, block and media library scripts) are part of the repository and the release ZIP
- JavaScript and CSS follow the WordPress coding standards (formatting only)
- Menu icon: the plugin's own icon (a circle above two lines, like the plugin icon) instead of `post` from `@wordpress/icons`; one path with one fill, so the admin color scheme paints it in its normal, hover and current states
- While the location panel is hidden with `hej_microblog_location_ui` (e.g. by HEJ Location), the REST route `POST hej-micro/v1/posts/<id>/location-from-image` no longer writes `geo_*` either and answers with the error `hej_micro_location_managed_elsewhere` (status 409) and a message that names the reason; before, it stayed available and could write exact coordinates past the location plugin (`Location\LocationUi`)
- `phpcs.xml.dist`: prefix `hej_microblog`, no exception for slashes in hook names any more
- `bin/build-release.sh` stops if a `.mo` or script JSON does not match the current `.po` (before, it only checked that the files exist); the check also runs in the `lint` workflow

### Removed

- Git Updater integration (`GitUpdater`, filters `gu_override_dot_org` and `gu_dev_release_asset`) and the filter `hej_micro/prerelease_updates`; updates come from release ZIPs and later WordPress.org
- Plugin headers `Update URI`, `GitHub Plugin URI`, `Primary Branch` and `Release Asset`

## [1.0.0-beta.1] – 2026-12-13

Tested with: WordPress 7.2 · MSLS 3.1.1 · Bricks 2.5 · PHP 8.4

First public release. It contains everything built in the development versions 0.1.0–0.6.1 (details in their sections of CHANGELOG.md):

- **Post type and URLs (0.1.0):** micro posts without a title (`hej_micro`), timestamp permalinks (locked after publishing), fallback titles, archives and feeds per post format, URL base in the permalink settings, settings page per site, uninstall routine
- **Editor (0.2.0):** a calm block editor with seven blocks, templates per format, format bar above the canvas, sidebar panel "Microblog", no patterns, block directory or Openverse
- **Photos (0.3.0):** location data (GPS in EXIF/XMP, place names in XMP/IPTC) is removed from every file of the images of micro posts, in place and without re-encoding (JPEG, HEIC/HEIF, AVIF, WebP, PNG), stored privately before; camera data is kept and completed; status in the editor, the media library, the REST API and WP-CLI
- **Output (0.4.0):** camera data line, gallery slider, blocks for format, camera data, location and format navigation, block theme templates, Bricks condition, dynamic tags and format attributes
- **Feeds and search engines (0.5.0):** optional main feed, full content in feeds, indexing per format and post, SEOPress integration, social images with optional Image Socialiser, sitemaps
- **Location, Fediverse, comments (0.6.0, 0.6.1):** location from a photo in the Geodata fields, optional federation with the ActivityPub plugin (Note without title, images as attachments, held back while location data remains), comments with microformats, comments link block and tags, format column and filter in the admin list

### Added

- Plugin headers for updates through Git Updater (`Update URI`, `GitHub Plugin URI`, `Primary Branch: main`, `Release Asset: true`) and the filter `gu_override_dot_org`, so updates keep coming from GitHub even if a plugin with the same slug appears on wordpress.org
- Pre-release updates: while the installed version is a pre-release, the plugin turns on the Git Updater filter `gu_dev_release_asset` for itself, so a beta follows the next beta, release candidate or stable release; filter `hej_micro/prerelease_updates`
- readme: status, stability promise until 1.0.0, requirements, installation, updates (also for betas)

## [0.6.1] – 2026-12-13

Tested with: WordPress 7.2 · MSLS 3.1.1 · Bricks 2.5 · PHP 8.4

### Added

- Block "Micro post comments link" (`hej-micro/comments-link`): link to the comments with the same label and target as the Bricks tags `{micro_comments_label}` and `{micro_comments_url}` ("Write a comment" → `#respond`, "1 comment" / "3 comments" → `#comments`), nothing if comments are closed and there are none. Optional speech bubble icon (`showIcon`, Tabler Icons `message`, MIT), editor preview with `ServerSideRender`
- The block theme archive template shows the comments link below the content of each entry

## [0.6.0] – 2026-12-12

Tested with: WordPress 7.2 · MSLS 3.1.1 · Bricks 2.5 · PHP 8.4

### Added

- Location of a micro post in the editor sidebar "Microblog": current location, "Show location publicly" and "Remove location". The Geodata fields `geo_latitude`, `geo_longitude`, `geo_address` and `geo_public` are registered for micro posts unless another plugin registered them, sanitized, editable with `edit_post` and in the REST API only in the context `edit`. Filter `hej_micro/location_ui` hides the panel
- "Use location from photo": copies the stored location of an image used in the micro post into the Geodata fields, address from the place of the photo (e.g. "Jena, Thüringen, Deutschland"), always private first. With several images a selection with file and place name, no map and no coordinates. REST `POST hej-micro/v1/posts/<id>/location-from-image` (`edit_post` for post and image, the image must be used in the post); filters `hej_micro/location_address`, `hej_micro/location_from_image` (`false` lets a location plugin take over), action `hej_micro/location_from_image_saved`. The image status endpoint returns `has_coordinates` and `place_label` for the selection, never coordinates
- Optional federation with the ActivityPub plugin (tested with 9.5.0): HEJ Microblog works fully without it. Whether micro posts are federated is decided only by the supported post types in the ActivityPub settings (no automatic support; filter `hej_micro/activitypub_support`, default `false`); all ActivityPub filters act only while micro posts are selected there. Federated micro posts are sent as `Note` without `name`, `summary` and title. Render context `federation` (syndication: no slider, no camera data line, no location in the text, no empty paragraphs) wherever ActivityPub transforms a post, also in REST requests of the editor and in the outbox cron
- Images attached by ActivityPub are removed from the federated text, captions stay as paragraphs; images beyond the maximum number of attachments stay in the text (filter `hej_micro/activitypub_dedupe_images`). EXIF data of the attachments only if camera data is shown for the micro post
- Location sent to the Fediverse as `Place` only if `geo_public` is on (ActivityPub alone also sends it without `geo_public`); filter `hej_micro/activitypub_location`
- Option "Do not federate micro posts while location data could not be removed from an image" (`hej_micro_hold_federation_on_gps_failure`, on by default, new section "Fediverse", only while ActivityPub is active, with its status and a notice with a link to the ActivityPub settings while micro posts are not selected there): micro posts with images in status `failed`, `pending` or not checked are not federated (filter `hej_micro/hold_federation`, function `hej_micro_is_federation_held()`); notice in the editor sidebar and before publishing
- Editor notices: "Only the first N images are shown in the Fediverse." when a micro post has more images than ActivityPub sends (only while micro posts are federated; without ActivityPub the editor configuration has no ActivityPub part), and a warning for images whose alternative text is empty or looks like a file name (independent of ActivityPub; filter `hej_micro/alt_filename_patterns`)
- Comments in the block theme single template: `core/comments` with title, list, pagination and form, microformats `h-cite p-comment`, `p-author h-card`, `dt-published`/`u-url` on the comment date, `e-content`; the block "Fediverse reactions" of ActivityPub exactly once while micro posts are federated (filter `hej_micro/template_reactions`; the copy ActivityPub adds through block hooks is removed from this template). No comments in the archive template
- Admin list of micro posts: column "Format" before the title (icon and label from the format labels, "Standard" without format, linked to the list of that format; icon only on small screens) and the filter "All formats" with "Standard" and all available formats instead of the core drop-down (core query var `post_format`, "Standard" = no format term, kept on pagination and search, combinable with the status views; format terms of all rows in one query)
- Icon for "Standard" (Tabler Icons `article`)
- Bricks dynamic tags `{micro_comments_url}` (`#comments`, `#respond` without comments) and `{micro_comments_label}` ("Write a comment", "1 comment", "n comments"; filter `hej_micro/comments_label`), functions `hej_micro_get_comments_url()` and `hej_micro_get_comments_label()`

### Changed

- Editor previews in the REST API stay in the context `single`, but every transformation by ActivityPub uses `federation`, also when the Bricks preview correction is active
- The removed location data of photos (`_hej_micro_gps`) is only used to fill the Geodata fields with "Use location from photo"; it is still never output

### Fixed

- The editor script did not run: `sprintf` was declared twice (SyntaxError), so the format bar, the sidebar panel and the location data status were missing in the editor

## [0.5.0] – 2026-12-12

Tested with: WordPress 7.2 · MSLS 3.1.1 · Bricks 2.5 · PHP 8.4

### Added

- Option "Include micro posts in the main feed" (`hej_micro_in_main_feed`, off by default, section "Feeds"): micro posts appear in `/feed/` and its variants in addition to posts; category, tag, author, date, search and comment feeds stay unchanged (filter `hej_micro/main_feed_post_types`). `/micro/feed/` and `/micro/<format>/feed/` always exist
- Feed output of micro posts: always the full content (also with "For each post in a feed, include: Excerpt"), galleries as a plain sequence of images with their captions, no slider markup or controls, no camera data line, no location, no empty paragraphs; empty item title by default (filter `hej_micro/feed_title`, e.g. for the fallback title)
- Render context "feed" next to "single" and "list"; syndication contexts get plain markup (`Display::is_syndication()`, filters `hej_micro/contexts` and `hej_micro/syndication_contexts` for later contexts such as federation)
- Indexing: defaults per post format including "without format" (`hej_micro_robots`, default noindex everywhere) and for the microblog and format archives (`hej_micro_robots_archive`, default index), section "Search engines"; per micro post "Indexing: Default / Index / Noindex" in the editor sidebar (meta `_hej_micro_robots`). Central resolution `Seo\Robots::is_indexable()` with the filter `hej_micro/indexable` and the function `hej_micro_is_indexable()`, archives with `hej_micro/archive_indexable`. Noindex is always "noindex, follow"
- Robots output via `wp_robots` without an SEO plugin; with SEOPress the result is passed to SEOPress (one robots tag), its checkbox "noindex" of a post also applies; with other SEO plugins nothing is output (filter `hej_micro/seo_mode`)
- SEOPress: fallback title instead of an empty title or only the site name (a title set in the post wins), meta description from the text of the micro post if it has none (filters `hej_micro/meta_description`, `hej_micro/meta_description_length`), first image of the micro post with dimensions and alt text for `og:image` and `twitter:image` (see "Social image")
- Option "Social image" (`hej_micro_social_image`, section "Search engines"): "First image, then Image Socialiser" (default), "First image" or "Image Socialiser". An image set in the post in SEOPress always wins, then an image chosen in the post in Image Socialiser. Central decision `Seo\SocialImage::source()` (filter `hej_micro/social_image_source`)
- Optional integration of Image Socialiser (Simon Kraft): detected by `IMAGE_SOCIALISER_VERSION`, used only if micro posts are enabled there and it outputs through SEOPress (filter `hej_micro/image_socialiser_available`). Its image is dropped through `image_socialiser_resolved_image` for micro posts that use another source; the SEOPress value is captured at the lowest and decided at the highest priority, so the result does not depend on the load order and `og:image`/`twitter:image` appear once. Card text: on save, the fallback title is written to its title field `_image_socialiser_title` (only if empty or still our last value, remembered in `_hej_micro_is_title`; also after the REST API wrote the meta; filter `hej_micro/image_socialiser_sync_title`), so its hash and editor preview follow text changes; `image_socialiser_binding_text` stays as a fallback for an empty field; WP-CLI `wp hej-micro image-socialiser sync-titles [--dry-run]` for existing micro posts; uninstall with "remove all content" deletes `_hej_micro_is_title` and `_image_socialiser_title` where it still holds that value. Without Image Socialiser the options that need it are disabled with a notice; notices also appear if micro posts are not enabled there
- Notices on the settings page and in the editor sidebar that the values are passed to SEOPress, and where SEOPress settings for micro posts contradict them (post type noindex, archive noindex, site-wide noindex, sitemap)
- Sitemaps list only indexable micro posts: core sitemap (`wp_sitemaps_posts_query_args`, the post type is removed if none is indexable) and SEOPress sitemap (same selection, post type removed from the index if none is indexable); selected in the database with `tax_query`/`meta_query` (filter `hej_micro/sitemap_query_args`)

## [0.4.0] – 2026-12-12

Tested with: WordPress 7.2 · MSLS 3.1.1 · Bricks 2.5 · PHP 8.4

### Added

- Camera data line below images and gallery images of micro posts (camera, lens, focal length with 35 mm equivalent for small sensors, aperture, shutter speed, ISO), only if camera data is shown for the post; translatable formatting with the filters `hej_micro/camera_data_parts`, `hej_micro/camera_data_separator` and `hej_micro/auto_camera_data`
- Gallery slider for gallery blocks of micro posts: scroll snap without JavaScript, previous/next buttons, dots, counter, arrow keys and a live region from a small script; carousel semantics, no autoplay, reduced motion; aspect ratio from the first image (`--hej-micro-slider-aspect-ratio`, filter `hej_micro/gallery_slider_aspect_ratio`), filter `hej_micro/gallery_slider`, CSS variables and stable classes
- Blocks `hej-micro/format`, `hej-micro/camera-data`, `hej-micro/location` and `hej-micro/format-nav` (category "Microblog")
- Block theme templates "Single micro post" and "Micro post archive" (also for the format archives) with microformats2 (`h-feed`, `h-entry`, `p-name`, `e-content`, `dt-published`, `u-url`, `u-photo`); the theme can override them
- Archive titles "Micro posts" and "Micro posts: <format>" (filter `hej_micro/archive_title`)
- Bricks: condition "Microblog → Post format" and the dynamic tags `{micro_format}`, `{micro_format_label}`, `{micro_format_icon}`, `{micro_format_url}`, `{micro_title}`, `{micro_camera}`, `{micro_camera_body}`, `{micro_camera_lens}`, `{micro_camera_exposure}`, `{micro_location}`, also inside query loops
- Public location from the WordPress Geodata fields, only if `geo_public` is true (filters `hej_micro/location_public`, `hej_micro/location`)
- Functions `hej_micro_get_format()`, `hej_micro_get_format_url()`, `hej_micro_get_camera_data()`, `hej_micro_get_location()`
- Frontend styles and the slider script load only where they are needed
- Camera data and location (automatic camera line, blocks "Camera data" and "Location", Bricks tags `{micro_camera*}` and `{micro_location}`) only on the page of the micro post; in archives and loops only with the new option "Show camera data and location in lists and archives" (`hej_micro_details_in_lists`, off by default). Function `hej_micro_show_details()`, filters `hej_micro/show_details` and `hej_micro/details_context`; the Bricks builder preview follows the template type
- Empty paragraph blocks of micro posts (only whitespace, `&nbsp;` or `<br>`) are not rendered; the stored content stays unchanged
- `format-<slug>` and `data-micro-format` on the entry of the templates and on the gallery slider; `{micro_format}` returns `standard` without a format
- Bricks: `format-<slug>` and `data-micro-format` added automatically to the root of query loops over micro posts (per loop item) and to "Post Content" rendering a micro post; existing classes and attributes are kept; filter `hej_micro/bricks_format_attributes`

### Fixed

- Format archives (`/micro/<format>/`) listed regular posts with the same format as well and were not treated as the micro post archive

## [0.3.0] – 2026-12-12

Tested with: WordPress 7.2 · MSLS 3.1.1 · Bricks 2.5 · PHP 8.4

### Added

- Location data is removed from the images of micro posts (uploaded to a micro post, or used in one when it is saved): GPS in EXIF and XMP and place names in XMP and IPTC-IIM, from the uploaded file, "-scaled", every size, the kept original (also HEIC) and embedded images. The image is never re-encoded: the metadata blocks are changed in place with the same length, camera and exposure data, orientation and color profile stay
- Formats: JPEG, HEIC/HEIF, AVIF, WebP and PNG; built-in cleaner without external libraries (`src/Gps/`)
- Safe replacement: a cleaned file is checked (structure, no location data, camera data unchanged), written to a temporary file, read back and decoded before it replaces the original; afterwards every file is read again. Uploads are never blocked; problems give the status "failed"
- Location data is read before removal and stored privately in the attachment meta `_hej_micro_gps` (decimal coordinates, altitude, direction, GPS time, place), not in the REST API; status in `_hej_micro_gps_status` (`none`, `pending`, `removed`, `failed`) and `_hej_micro_gps_report`
- Camera data in `image_meta`: make, lens make and model, exposure compensation, 35 mm focal length; all camera fields for HEIC
- Editor: list of the images with their status in the sidebar panel "Microblog", warning and "Remove location data again" for failed images, check before publishing with a hint that federation can start right away
- Media library: column and attachment details field "Location data" with "Remove location data again"
- REST endpoints `hej-micro/v1/images` (status, strip; `edit_post` per image, no coordinates in responses)
- WP-CLI: `wp hej-micro gps status|strip|inspect`
- Section "System status" on Settings → Microblog with notices on micro post screens, the media library and the settings page if a requirement is missing; check on activation
- Function `hej_micro_get_attachment_gps()` with filter `hej_micro/attachment_gps`, function `hej_micro_get_gps_status()`, action `hej_micro/gps_removed`, filter `hej_micro/system_status`

### Changed

- Uninstall with "Also remove all content" also deletes the stored location data of all images

## [0.2.0] – 2026-12-12

Tested with: WordPress 7.2 · MSLS 3.1.1 · Bricks 2.5 · PHP 8.4

### Added

- Calm block editor for micro posts: only paragraph, image, gallery, embed, quote, audio and video (filter `hej_micro/allowed_blocks`), no block patterns, no block directory, no Openverse, no panels for excerpt, page attributes, template, featured image and permalink
- Templates per post format with a locked main block (filter `hej_micro/format_templates`); new micros start with the format "status" and the placeholder "What’s happening?"
- Format switch: empty or untouched content gets the new template; real content is kept, the main blocks of the previous template are unlocked and a notice offers "Insert template"
- Format bar above the editor canvas, over its full width: one chip per format (icon and label, active format highlighted, `aria-pressed`), swipeable on phones; it sets the same format as the sidebar selection, so templates, notice and unlocking apply the same way
- Labels and icons of the post formats in one place (class `Formats`, filters `hej_micro/format_labels` and `hej_micro/format_icons`); icons from Tabler Icons (MIT), see `assets/icons/NOTICE.md`
- Sidebar panel "Microblog" with "Show camera data" (Default / Show / Hide, meta `_hej_micro_show_exif`) and the extension slot `window.hejMicro.editor.SidebarFill`
- Section "Display" on Settings → Microblog with "Show camera data by default" (option `hej_micro_show_exif`, off by default)
- Function `hej_micro_show_exif( $post )` and filter `hej_micro/show_exif`
- Asset URLs derived from the plugin folder (works as a plugin and bundled inside a theme); translations of the editor script as JSON files
- "Micro post" right after "Post" in the "+ New" menu of the admin bar, other items keep their order (filter `hej_micro/admin_bar_after`)
- The "Patterns" toolbar button of Ollie Pro is not loaded for micro posts (filter `hej_micro/editor_unloaded_blocks`)

### Changed

- Labels: "Micro post" / "Micro posts" instead of "Micro" / "Micros" (e.g. "Add new micro post", "All micro posts"); the menu stays "Microblog". Fallback title "Micro post from {date}, {time}"
- Menu icon: `post` from `@wordpress/icons` (GPL-2.0-or-later) instead of the dashicon, painted in the admin color scheme
- Format bar spans the full width of the editor; chips are centered and scroll from the left only if they do not fit, without a visible scrollbar

## [0.1.0] – 2026-12-12

Tested with: WordPress 7.2 · MSLS 3.1.1 · Bricks 2.5 · PHP 8.4

### Added

- Post type `hej_micro` without title: public, REST API, archive with feed, author, excerpt, comments, revisions, custom fields and post formats
- All core post formats for micro posts; if the theme declares no post format support, the plugin adds it and removes the format selection from regular posts (filters `hej_micro/post_formats`, `hej_micro/restrict_post_formats_to_micro`)
- Permalinks with the UNIX timestamp of the post date: scheduled posts follow the scheduled time, published posts keep their slug for good (meta `_hej_micro_slug_locked`), drafts are left alone
- Display title from the first words of the content, otherwise "Micro from {date}, {time}", for the admin list and the document title; nothing is stored (filters `hej_micro/fallback_title`, `hej_micro/fallback_title_words`, function `hej_micro_get_fallback_title()`)
- Field "Microblog base" on Settings → Permalinks (option `hej_micro_slug`, default `micro`)
- Post format archives `/<base>/<format>/` with feeds and pagination
- Settings page Settings → Microblog with the current URL base and the option to delete all content on uninstall; later sections hook into `hej_micro/settings/sections`
- Rewrite rules are regenerated on activation, deactivation and once after a version or URL base change
- Uninstall routine per site: removes all `hej_micro_*` options, and if enabled all micro posts with their meta and their images that are not used elsewhere
