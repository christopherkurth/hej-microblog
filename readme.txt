=== HEJ Microblog ===
Contributors: christopherkx
Tags: microblog, post formats, fediverse, privacy, photos
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.0.0-beta.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Short posts without a title on your own site: timestamp permalinks, post format archives and feeds, and photos without their GPS location.

== Description ==

HEJ Microblog adds micro posts to WordPress: short posts without a title, built on the core post formats (status, image, gallery, link, quote …). They live next to your regular posts, with their own archive, feeds and settings.

Phone photos contain the place where they were taken. Micro posts are often published right away, and maybe federated to the Fediverse, so the plugin removes the location data from their images before anyone can see them.

= Micro posts =

* Post type "Micro post" without a title field: the text is the post.
* Permalinks from the publication time, e.g. `/micro/1765536000/`, locked once published.
* All core post formats, with archives and feeds per format, e.g. `/micro/image/` and `/micro/image/feed/`. The URL base is a setting.
* A display title from the first words where one is needed (admin list, document title).
* Format column and filter in the admin list.

= A calm editor =

* Made for the phone browser: paragraph, image, gallery, embed, quote, audio and video blocks; no patterns, no block directory, no Openverse.
* A template per format; switching the format never replaces real content.
* A format bar above the canvas and a sidebar panel "Microblog" for camera data, indexing and the location.

= Photos and videos without their location =

* GPS data and place names are removed from every file of an image (all sizes, the original, embedded images) before it is published.
* Videos (MP4, MOV, M4V, 3GP) and motion photos too: the location in their metadata is removed in place, without re-encoding and without loading the video into memory.
* In place and without re-encoding: camera and exposure data, colour profile and copyright stay. JPEG, HEIC/HEIF, AVIF, WebP and PNG.
* The status of every image and video in the editor, the media library, the REST API and WP-CLI, with "Remove location data again".

= Output =

* Block themes: templates for the archive and single micro posts, and the blocks "Micro post format", "Micro post camera data", "Micro post location", "Micro post formats navigation" and "Micro post comments link".
* Bricks: condition, dynamic tags and format attributes.
* Every theme: a camera data line below images, an accessible gallery slider, archive titles, microformats on images.

= Feeds, search engines, Fediverse =

* Full content in feeds; optionally micro posts in the main feed.
* Indexing per post format (default noindex) and per micro post, core sitemaps.
* Optional integrations, each detected at runtime: see "Optional plugins" below.

= Optional plugins =

HEJ Microblog works on its own. If one of these is active, it adds the matching part:

* **SEOPress:** robots tag, titles, meta description, social images and sitemaps of micro posts.
* **ActivityPub:** federation of micro posts as notes without a title, images as attachments, the location only if it is public, held back while an image still has location data. Whether micro posts are federated is chosen in the ActivityPub settings.
* **Image Socialiser:** generated social images for micro posts without a photo (with SEOPress).
* **Bricks** (theme): condition, dynamic tags and format attributes for templates built in Bricks.

== Installation ==

Requirements:

* WordPress 6.7 or later, single site or multisite (every setting is per site).
* PHP 8.3 or later. Optional: the exif extension, Imagick with HEIC support, GD.
* A writable uploads folder: location data is removed in place.

1. Upload the plugin folder to `/wp-content/plugins/` or install it through the Plugins screen.
2. Activate it (on multisite on the sites that use it, or network-wide).
3. Check the tabs of Settings → Microblog, and the field "Microblog base" under Settings → Permalinks.
4. Write your first micro post under Microblog → Add new micro post.

== Frequently Asked Questions ==

= Where do I find the micro posts? =

In the admin menu under "Microblog", and on your site under `/micro/` (the base can be changed under Settings → Permalinks).

= Which location data is removed from photos, and when? =

GPS coordinates (EXIF and XMP) and place names (XMP and IPTC) of images uploaded to or used in a micro post, from every file of the image. It happens on upload and again when the micro post is saved, so it is done before the post is published or federated. Other uploads are not touched.

= And videos? =

MP4, MOV, M4V and 3GP videos and the videos inside motion photos (JPEG and HEIC) are cleaned the same way: the location in their QuickTime metadata and XMP is overwritten in place. Videos that record the position while filming (a GPS track, e.g. of action cameras) are only reported with the status "failed", because the track cannot be removed without rewriting the file. Subtitle tracks (often used by drones for the position), audio files and other video formats such as WebM are not checked; the editor shows a note for such videos.

= Is the location of a photo lost? =

No. Before removal the values are stored privately with the image. They are never output. Only if you click "Use location from photo" in the editor, the coordinates and the place name are copied into the location of the micro post, which stays private until you make it public.

= What if the location data cannot be removed from an image? =

The image is never broken: the original stays and the image gets the status "failed". The editor and the media library show a warning. With ActivityPub, federation of that micro post is held back until the data is removed (a setting, on by default).

= Do I need ActivityPub, SEOPress or Bricks? =

No. Each of them is optional and detected at runtime; without it, that part is simply not active.

= Does it work with my theme? =

Block themes get templates and blocks. Bricks gets its own integration. Classic themes show micro posts with their own templates; the camera data line, the gallery slider, microformats on images and the archive titles work in every theme.

= What happens when I delete the plugin? =

All settings are removed. The micro posts, their images and the stored location data are only removed if you turn on "Also remove all content when the plugin is deleted" under Settings → Microblog → Advanced.

== Screenshots ==

1. A new status post in the block editor: the format bar above the canvas and the panel "Microblog" in the sidebar.
2. An image post: the panel "Microblog" shows that the location data was removed from the photo, and can still use its location for the post.
3. The micro post archive with its format navigation and posts in different formats.
4. A gallery post with the accessible slider and the camera data of the current image.
5. A single image post with its camera data below the photo.
6. The list of micro posts with the format column and filter, and the menu icon.
7. Settings → Microblog, tab General: URL base, display and feeds. Further tabs for search engines, the Fediverse (with ActivityPub) and advanced settings with the system status.

== Privacy ==

* GPS coordinates and place names are removed from the image and video files of micro posts before they are published. They are stored only in private post meta of the image (not in the REST API, never output).
* The location of a micro post (WordPress Geodata fields) is private by default. It is shown on the site or sent to the Fediverse only if you make it public.
* The plugin makes no external requests and sets no cookies. Federation is done by the ActivityPub plugin, if you use it.

== Changelog ==

= 1.0.0-rc.1 =
* Breaking: every name has the prefix `hejmicroblog_`, also stored data (post type, meta, options, blocks, Bricks tags), without aliases. Sites with an older version run a migration script once, see "Update from 1.0.0-beta.2 or older" in the readme on GitHub.
* Privacy: once HEJ Location (1.0.4 or later) manages micro posts, only it writes their location. A location behind a post password is no longer shown before the password is entered.

= 1.0.0-beta.2 =
* Breaking: hooks and public functions use the prefix `hej_microblog_` (e.g. `hej_microblog_location_ui`, `hej_microblog_get_attachment_gps()`), without aliases; the table of old and new names is in CHANGELOG.md. Data, settings, URLs, blocks and REST routes are unchanged.
* Breaking: no more updates through Git Updater. Sites on 1.0.0-beta.1 install this version once from the release ZIP.
* Breaking for extensions: Settings → Microblog has tabs with one option group each; `hej_microblog_settings_sections` fires once per tab with `( $tab, $page, $group )`.
* Settings → Microblog in tabs (General, Search engines, Fediverse, Advanced), each saved on its own; "Settings" link in the plugin list.
* Social image setting only where it has an effect: with SEOPress alone a short explanation, the choice only with Image Socialiser, nothing without SEOPress. The stored value stays.
* Standalone plugin instead of a theme module; compiled German translations included.
* HEJ Location: the plugin supplies the stored location of photos to HEJ Location (`hej_location_attachment_gps`); while the location panel is hidden, "Location from photo" does not write the Geodata fields.
* Fix: the comments title of the block theme template no longer shows an empty post title.

= 1.0.0-beta.1 =
* First public release: micro posts without a title, timestamp permalinks, post format archives and feeds, a calm block editor, removal of location data from photos, output for block themes and Bricks, feeds and search engines (SEOPress, Image Socialiser, sitemaps), location from a photo, optional federation with ActivityPub, comments.

== Upgrade Notice ==

= 1.0.0-rc.1 =
All names, also of stored data, have a new prefix. Existing sites must run the migration script from GitHub right after the update, otherwise micro posts disappear from the site.

= 1.0.0-beta.2 =
Hooks and functions renamed to hej_microblog_ (no aliases). Install from the ZIP if you used Git Updater. With HEJ Location, update it to 1.0.1.

= 1.0.0-beta.1 =
First public release (beta).
