<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/banner-dark.png">
  <img src=".github/banner-light.png" alt="HEJ Microblog – Microblogging on your own WordPress site, built on core post formats." width="100%">
</picture>

# HEJ Microblog

Microblogging for WordPress: short posts without a title, with timestamp permalinks, post format archives and feeds.

> **Release candidate (1.0.0-rc.1).** Every part is in place: post type, timestamp permalinks, archives and settings, a calm block editor for micro posts, the removal of location data from their photos and videos, the output on the website (block themes and Bricks, camera data, gallery slider), feeds and search engines (indexing per format, SEOPress, social images with optional Image Socialiser, sitemaps), the location from a photo, optional federation with the ActivityPub plugin and comments. Until 1.0.0 details can still change, see "Stability".

## Stability

**Stable from the first beta** (only changed with an upgrade path, noted in the CHANGELOG):

- the data model: post type `hejmicroblog`, its timestamp slugs and post formats, the post meta (`_hejmicroblog_*`, Geodata `geo_*`), the attachment meta (`_hejmicroblog_gps*`), the options (`hejmicroblog_*`),
- the public functions `hejmicroblog_*()` and the hooks `hejmicroblog_*` listed under "For developers",
- URLs: `/micro/`, `/micro/<timestamp>/`, `/micro/<format>/` and their feeds (the base is a setting).

There were two exceptions before 1.0.0. 1.0.0-beta.2 renamed the public functions and hooks. 1.0.0-rc.1 gives every name the prefix `hejmicroblog_`, also the stored data (post type, meta, options, blocks, Bricks tags), so sites with an older version need a migration, see "Update from 1.0.0-beta.2 or older". Neither version has aliases for the old names; the tables of old and new names are in the CHANGELOG. URLs, the timestamp slugs and `geo_*` never changed.

**Can still change until 1.0.0:**

- markup and CSS classes of the output (camera data line, gallery slider, blocks, templates) and the CSS custom properties,
- the editor (format bar, sidebar panel, notices) and the layout of Settings → Microblog,
- default values of settings,
- the REST routes `hej-microblog/v1` (made for the editor of this plugin, not a public API) and the WP-CLI output.

Feedback on pre-releases is welcome as GitHub issues.

## Requirements

- WordPress 6.8 or later (also on multisite: every setting is stored per site)
- PHP 8.3 or later
- Writable uploads folder (location data is removed in place)

Optional, each detected at runtime (without it the part is simply not active):

- [Bricks](https://bricksbuilder.io/) as theme: condition, dynamic tags and format attributes for templates built in Bricks (tested with 2.5.1). With a block theme the plugin brings its own templates.
- [SEOPress](https://www.seopress.org/): indexing, titles, meta description, social images and sitemaps of micro posts (tested with 10.5). Without SEOPress the plugin uses the core robots tag and sitemaps.
- [ActivityPub](https://wordpress.org/plugins/activitypub/): federation of micro posts (tested with 9.6), see "Fediverse".
- [HEJ Location](https://github.com/christopherkurth/hej-location) (1.0.4 or later): manages the location of micro posts, see "Location".
- [Image Socialiser](https://github.com/krafit/image-socialiser): generated social images (tested with 1.0.0-beta.3, with SEOPress as its SEO adapter).

## Installation

- **GitHub:** download `hej-microblog-<version>.zip` from the [releases](https://github.com/christopherkurth/hej-microblog/releases) (betas and release candidates are marked as pre-release) and upload it under **Plugins → Add New → Upload Plugin**. The ZIP contains the compiled translations.
- **WordPress.org:** coming soon.

Then:

1. Activate the plugin (on multisite on the sites that use it, or for the network).
2. Check **Settings → Microblog** and **Settings → Permalinks** (field "Microblog base").

## Updates

Install a newer release ZIP the same way (WordPress offers to replace the installed version). Once the plugin is on WordPress.org, updates come from there like for any other plugin.

1.0.0-beta.1 could be updated through Git Updater; later versions no longer support it and are installed once from the ZIP. HEJ Location needs 1.0.4 or later.

### Update from 1.0.0-beta.2 or older

1.0.0-rc.1 uses the prefix `hejmicroblog_` everywhere: post type, meta, options, blocks, REST routes, Bricks tags, hooks, functions, CSS classes. The plugin has no code for the old names, so an existing site needs `bin/migrate-prefix.php` once. The script is not in the release ZIP; take it from this repository. New installations need nothing.

**Update and migrate in one go, in maintenance mode and with WP-Cron paused. In between, do not publish or edit posts.** Until the data is migrated, 1.0.0-rc.1 sees a site without micro posts and with default settings: micro posts are not shown and their URLs do not work (nothing is deleted; they are back after the migration), their blocks and Bricks tags stay empty, and HEJ Location, SEOPress and ActivityPub do not have the new post type in their settings.

The order below has no such gap, because no normal request runs between the new files and the migrated data. The script uses nothing of the plugin, so it runs with the plugin skipped. Without `run` it only reports. Leave out `network` on a single site; on multisite, without `network`, it handles only the site given with `--url` and leaves out the user settings.

```sh
# 1. Back up the database and the plugin folder, outside of the web root and of any repository:
#    the dump holds everything the site stores, also coordinates that were removed from photos.
wp db export <backup folder>/before-hejmicroblog.sql

# 2. Maintenance mode. It also answers wp-cron.php. Stop a system cron that calls WP-CLI by hand.
wp maintenance-mode activate

# 3. Replace the files of the plugin with 1.0.0-rc.1 (unzip, rsync …), not through the admin.

# 4. Dry run: read the report.
wp eval-file <repository>/bin/migrate-prefix.php network --use-include --skip-plugins=hej-microblog

# 5. Run.
wp eval-file <repository>/bin/migrate-prefix.php run network --use-include --skip-plugins=hej-microblog

# 6. Check: run step 4 again, it must find nothing to do.

# 7. End maintenance mode, start the system cron again.
wp maintenance-mode deactivate
```

WordPress ends maintenance mode by itself after 10 minutes. If reading the report takes longer, repeat `wp maintenance-mode activate --force`. If a theme still contains the former theme module, add `--skip-themes`; the script stops when an old version is loaded.

**If the script stops** with "Stopped at the step …", the database reported an error. Nothing after that point was changed. Solve the problem and run step 5 again before you end maintenance mode: it goes on where it stopped.

Afterwards:

- Look at a micro post, the archive, the settings and a page built in Bricks, and empty page caches.
- With Bricks: regenerate the CSS files (**Bricks → Settings → Performance**) if CSS loading uses external files, and the filter index if Query Filters are used.
- Go through the list "old names left" of the report. Signed Bricks code is never changed: change it in the builder and sign it again.

What the script does:

- Moves micro posts to the new post type; ID, slug, dates and `guid` stay. Renames post and attachment meta, options and user settings (columns, panels, meta boxes), and deletes what the plugin builds again (transients, rewrite rules).
- Updates blocks, CSS classes and the post type in content, revisions, templates, synced patterns, menus, widgets, global styles and additional CSS; in Bricks data also template conditions, query loops, the element condition, dynamic tags with their modifiers and custom CSS.
- Updates the post type in the settings of SEOPress, ActivityPub, Image Socialiser and HEJ Location, and in HEJ Location's shortcodes, blocks and widgets, also inside lists such as `post_types="post,…"`.
- Never overwrites what already exists under its new name; it reports it as a conflict.
- Writes row by row without the save hooks, so nothing is federated or sent to search engines again.
- Prints a comparison per site at the end. Different figures or conflicts end with exit code 1. The final search names tables, columns and row IDs, never content.

Your own code (theme, snippets, other plugins) needs the new names by hand. The table is in the [CHANGELOG](CHANGELOG.md).

Versions with a suffix (`1.0.0-beta.2`, `1.0.0-rc.1`) are pre-releases and only published on GitHub; versions without a suffix are normal releases.

## Translations

English is the source language. A German translation (informal) is included. WordPress loads the translations from the `languages/` folder of the plugin (header `Domain Path`, since WordPress 6.8; no `load_plugin_textdomain()`), those of the scripts through `wp_set_script_translations()`; a language pack in `wp-content/languages/plugins/` takes precedence.

## Development

Issues and pull requests are welcome on [GitHub](https://github.com/christopherkurth/hej-microblog).

```sh
composer install    # dev tools only, the plugin has no runtime dependencies
composer lint       # PHPCS: WordPress Coding Standards + PHPCompatibility (PHP 8.3+)
composer lint:fix   # fix what PHPCS can fix
composer analyse    # PHPStan, level 6 (stubs for WP-CLI, Bricks, ActivityPub, Image Socialiser in tests/phpstan/)

npm ci              # Node version in .nvmrc; dev tools only
npm run lint:js     # ESLint (WordPress rules) for assets/js/
npm run lint:css    # Stylelint for assets/css/
```

The scripts in `assets/js/` are plain JavaScript with the WordPress globals and ship as they are: there is no build step.

Translations (WP-CLI):

```sh
wp i18n make-pot . languages/hej-microblog.pot --exclude=vendor,node_modules,dist,tests,bin
wp i18n update-po languages/hej-microblog.pot languages/
# translate languages/hej-microblog-de_DE.po
wp i18n make-mo languages
wp i18n make-json languages   # one JSON per script: assets/js/editor.js, blocks.js, media.js
```

The `.mo` and JSON files are committed and go into the release ZIP. WordPress finds a script's JSON by the MD5 of its path relative to the plugin folder (`assets/js/editor.js`), the same path the `.pot` references.

`php bin/check-translations.php` checks that the compiled files match the current `.po`: the `.mo` must hold exactly its translated entries that PHP uses (WP-CLI leaves out strings used only by scripts), each script's JSON exactly the translated entries that reference the script, with the same translations; a missing file, a JSON that no script needs and a script that no longer exists fail as well. Fuzzy entries count as translated, because WP-CLI compiles them. It is plain PHP without gettext tools. `bin/build-release.sh` runs it first and stops on any difference, so a release (locally, in the `plugin-check` job and in `release.yml`) cannot ship stale translations; the `lint` job runs it as well.

Release build (the same script as in CI):

```sh
composer release                       # bin/build-release.sh → dist/hej-microblog/ and dist/hej-microblog-<version>.zip
bin/build-release.sh --dir-only        # only dist/hej-microblog/ (for Plugin Check)
bin/check-version.sh 1.0.0-rc.1        # header, constant, readme.txt, package.json and lock agree; also the oldest supported WordPress
wp plugin check "$PWD/dist/hej-microblog" --slug=hej-microblog   # Plugin Check on the release files
```

`.distignore` is the one rule for what ships (also what goes to SVN `trunk/`). `CHANGELOG.md` does not ship; `readme.txt` has the short version and links to it.

### Tests

```sh
composer test              # without WordPress: location data removal (tests/standalone/gps-test.php, video-test.php), indexing rules (seo-test.php)
composer test:playground   # with WordPress, in a throwaway WordPress Playground (tests/wordpress/run.sh)
```

The tests are plain PHP scripts that count their checks and exit with 1 on a failure; there is no test framework. `composer test` needs PHP with GD (exif and ImageMagick add checks if available) and runs in the `tests` job of `lint.yml`. The test images and videos (`tests/fixtures/`) are generated at runtime with invented camera data. Random values come from one seed, printed at the start and at the end; `HEJ_TESTS_SEED=<n>` repeats a run. Skipped checks are listed at the end. `video-test.php` also cleans a sparse 400 MB video in a child process with `memory_limit=32M` (also with an unknown brand, and two files that must fail without being loaded), and changes the metadata of test videos at random (400 rounds from the seed): no exception, the same file length, and no readable coordinates left in `udta` or `meta` without the status "failed".

`composer test:playground` runs `tests/wordpress/render-test.php`, `media-test.php` (real uploads of videos and motion photos to micro posts) and `access-test.php` (administrator, authors and contributor with posts of others: private meta and XML-RPC, micro posts with a password, admin lists, notices, German texts) with WP-CLI in throwaway Playground sites (SQLite, plugin from the release folder): `core` (the plugin alone, English, Twenty Twenty-Five) and `integrations` (with SEOPress and ActivityPub from WordPress.org, German). Four more passes run at the same time: `seo-plugins` (`seo-plugins-test.php`, one process per scenario: notices, editor, robots tag and social image field next to Yoast SEO, Rank Math, All in One SEO, The SEO Framework and Slim SEO, which are simulated, and next to SEOPress), `hej-location` (`location-test.php`: HEJ Location 1.0.4 with micro posts enabled and not enabled; its release ZIP is downloaded once to `.cache/` and checked against a fixed SHA-256), `migrate` and `migrate-network` (`migrate-test.php`: `bin/migrate-prefix.php` with invented old data on a single site and on a network; dry run, run, second run, conflicts, and runs that a database error breaks off at many different writes). `HEJ_TESTS_ONLY=core` runs one pass, a list with commas several; logs go to `tests/output/wordpress/`. The render test refuses to run outside that Playground, so it never touches a site with real data. The checks for Bricks (commercial theme) and the real Image Socialiser (not on WordPress.org) are manual: a blueprint cannot install them, so the passes skip them.

### Screenshots

`composer screenshots` (`bin/screenshots/run.sh`) makes `.wordpress-org/screenshot-1.png` … `-7.png` (1280 × 960, taken at 2× with Playwright/Chromium, shrunk with ImageMagick, optimised with pngquant to under 300 KB); the captions are under "Screenshots" in `readme.txt`, in the same order. Needs `npm ci`, ImageMagick, pngquant and exiftool (`brew install imagemagick pngquant exiftool`); the first run downloads WordPress and Twenty Twenty-Five for the Playground.

HEJ Microblog has no database table of its own, so the screenshots are taken in a throwaway [WordPress Playground](https://wordpress.github.io/wordpress-playground/) (`@wp-playground/cli`, SQLite, `bin/screenshots/blueprint.json`): WordPress latest in English, Twenty Twenty-Five, the plugin from the release folder (`bin/build-release.sh --dir-only`) and no other plugin. No local WordPress install, site or database is touched. `bin/screenshots/guard.php` (must-use plugin inside the Playground) blocks mail, outgoing HTTP and update checks. `bin/screenshots/seed.php` (runs only in that Playground: it needs a constant of the blueprint and SQLite) adds invented micro posts in several formats by an invented author.

Photos: JPEG files in `.cache/screenshots/photos/` (gitignored) are used if there are any, as copies with every metadata field removed. Otherwise `bin/screenshots/photos.mjs` draws plain landscape illustrations. Either way the copies get invented camera and GPS data (exiftool) and are uploaded to their micro post, so the removal of location data really runs; the script then downloads every uploaded file and stops if one still has location data. At the end it stops the Playground and proves that its process, its port and its temporary site folder are gone. `HEJ_SHOTS_ONLY=1,4 composer screenshots` retakes only some screenshots; `HEJ_SHOTS_PORT` changes the port (default 9417).

### Repository format

This repository uses the SHA-256 object format. `actions/checkout` cannot fetch from it, so the workflows check out with plain git (`git init --object-format=sha256`, `git fetch --depth=1`, `git checkout --detach FETCH_HEAD`).

### Releases

Workflows: `.github/workflows/lint.yml` (`php -l` with PHP 8.3, PHPCS, PHPStan, JS and CSS lint; job `plugin-check` runs `WordPress/plugin-check-action` on the release folder) and `.github/workflows/release.yml`.

1. Set the version everywhere: plugin header, `HEJMICROBLOG_VERSION`, `readme.txt` (`Stable tag`, changelog, upgrade notice), `package.json` and `package-lock.json`; turn `[Unreleased]` in `CHANGELOG.md` into the version section. `bin/check-version.sh <version>` checks the numbers.
2. Merge into `main`, then push an annotated tag without `v`:

   ```sh
   git tag -a 1.0.0-rc.1 -m "HEJ Microblog 1.0.0-rc.1"
   git push origin 1.0.0-rc.1
   ```

3. `release.yml` runs on tags `major.minor.patch[-suffix]`: SHA-256 checkout, version check (stops on any difference), `bin/build-release.sh` (files by `.distignore`, translations checked, folder `hej-microblog/` in the ZIP, stops at 10 MB) and a GitHub release with the ZIP and the `CHANGELOG.md` section as text. A version with a suffix becomes a pre-release, one without a normal release.
4. WordPress.org: by hand through SVN (`dist/hej-microblog/` → `trunk/`, `.wordpress-org/` without its `README.md` → `assets/`, `svn cp trunk tags/<version>`). No workflow deploys to WordPress.org.

## Features

### Post type "Micro post"

- Post type `hejmicroblog` ("Micro post"), found in the admin menu under **Microblog**. In the "+ New" menu of the admin bar it comes right after "Post".
- No title field: the text is the post. Supports the block editor, author, excerpt, comments, revisions, custom fields and post formats.
- All core post formats (aside, gallery, link, image, quote, status, video, audio, chat). If the active theme does not declare post format support, the plugin adds it for micro posts only and removes the format selection from regular posts. A theme with its own post format support keeps its list and its posts.
- **Admin list** (Microblog → All micro posts): column **Format** right before the title with the icon and the label of the format ("Standard" for micro posts without format), linked to the list of that format; on small screens only the icon is visible, the label stays its accessible name. The filter **All formats** above the list offers "Standard" and every available format instead of the core drop-down. It uses the core query var `post_format` (`standard` = no format term), so it stays on pagination and search and combines with the status views. The format terms of all rows are loaded in one query.

### Timestamp permalinks

- Published micro posts get the UNIX timestamp of their publication date as slug, e.g. `/micro/1765536000/`.
- Scheduled micro posts follow the scheduled time: changing the schedule changes the slug.
- Once published, the slug is locked (meta `_hejmicroblog_slug_locked`) and never changed automatically again, even if the date is edited later.
- Drafts keep their slug; collisions are resolved by WordPress (`-2` suffix).

### Editor

A calm block editor for micro posts, made for the phone browser. Other post types are not touched.

- **Blocks:** paragraph, image, gallery, embed, quote, audio and video.
- **No distractions:** no block patterns (also no "Patterns" toolbar button of Ollie Pro), no block directory, no Openverse media. The panels excerpt, page attributes, template, featured image and permalink are hidden. Status and visibility, publish date, format and discussion stay.
- **Templates per format:** new micro posts start with the format "status" and an empty paragraph ("What’s happening?").

  | Format | Template |
  | --- | --- |
  | status | Paragraph |
  | image | Image + paragraph |
  | gallery | Gallery + paragraph |
  | audio | Embed + paragraph |
  | video | Video + paragraph |
  | quote | Quote |
  | link | Paragraph (with a hint for the link) |
  | others | Paragraph |

  The main block of a template (image, gallery, embed, video, quote) cannot be moved or removed. The rest of the editor stays free.
- **Switching the format:** if the content is empty or still the untouched template, the new template replaces it. Real content is never replaced. Instead the locks of the previous template are removed (e.g. the gallery can be deleted after switching to "status"), and a notice offers **Insert template**, which adds the missing main block at the top. The same button is also in the sidebar panel "Microblog".
- **Format bar:** above the content, where the title would start, a row of chips selects the format (status, image, gallery, link, quote, video, audio, aside, chat). It spans the whole width of the editor, the chips are centered (if they do not fit, the row starts on the left and scrolls without a visible scrollbar). It is in sync with the format selection of the sidebar and has the same effect. On phones it scrolls sideways; only the active chip shows its label, the others show their icon (with an accessible name). If the editor layout changes and the bar finds no place, it is not shown; the sidebar selection always works.
- **Sidebar panel "Microblog":** **Show camera data**: *Default* (setting of the site), *Show* or *Hide* (meta `_hejmicroblog_show_exif`). **Indexing**: *Default (format: index/noindex)*, *Index* or *Noindex* (meta `_hejmicroblog_robots`, see "Search engines"); with SEOPress, a note says that the value is passed to SEOPress.

### Photos: location data is removed

Photos from phones contain the place where they were taken (GPS coordinates, often also city and country). Micro posts can be federated right after publishing (e.g. by the ActivityPub plugin), so the plugin removes this data from every file of an image **before** it can be published. Camera and exposure data stay in the files. Privacy comes first, but an upload is never blocked.

- **Which images:** images uploaded to a micro post (attached to it) and, when a micro post is saved, every image it uses (image and gallery blocks, featured image), including images uploaded to the media library before. Other uploads are not touched. Videos follow the same rules, see "Videos and motion photos".
- **What is removed:** GPS data in EXIF and XMP (latitude, longitude, altitude, direction, GPS time …) and place names in XMP (`photoshop:City/State/Country`, `Iptc4xmpCore:Location/CountryCode`, `Iptc4xmpExt:LocationCreated/LocationShown` with City, ProvinceState, CountryName, CountryCode, Sublocation, WorldRegion) and in IPTC-IIM (2:90 city, 2:92 sublocation, 2:95 province/state, 2:100 country code, 2:101 country).
- **What stays:** everything else, e.g. camera, lens, exposure, orientation, color profile, copyright, title.
- **Which files:** the uploaded file, the "-scaled" version, every size, the kept original (`original_image`, also HEIC) and images embedded in a JPEG (e.g. the HDR gain map of phone photos). WordPress' Imagick editor keeps EXIF and XMP in resized images, so every file is checked and cleaned where needed.

**How:** the image is never re-encoded. Only the metadata blocks change, in place and with the same length:

- EXIF: the GPS pointer is removed from its directory, the GPS directory and its values are overwritten with zeros. No other offset changes, so maker notes and embedded images stay valid.
- XMP and IPTC: location properties are replaced by spaces of the same length; the XML stays well-formed, the IPTC digest is updated.
- Formats: JPEG, HEIC/HEIF and AVIF (items "Exif" and XMP), WebP (chunks EXIF and XMP), PNG (eXIf, XMP, ImageMagick raw profiles; PNG chunks get a new length and CRC). GIF cannot contain location data.

Before a cleaned file replaces the original, it is checked in memory (structure, no location data left, camera data unchanged), written to a temporary file, read back and decoded (Imagick or GD; HEIF/AVIF structurally). If anything fails, the original stays and the image gets the status "failed". Afterwards every file is read again; only then the status becomes "removed".

**When:**

1. Upload (`add_attachment`): the location data is read and stored, then removed from the uploaded file, before WordPress creates the sizes.
2. All files exist (`wp_generate_attachment_metadata`, also after a resumed upload and after client-side media processing): every file is checked again and cleaned where needed.
3. Saving a micro post (`save_post_hejmicroblog`, priority 5, before `wp_after_insert_post` where the ActivityPub plugin schedules federation): images that are not clean yet are processed.

**Stored privately:** before removal the values are stored in the attachment meta `_hejmicroblog_gps` (not in the REST API, never shown on the site; only **Use location from photo or video** copies them into the post, see "Location"): `latitude`, `longitude` (decimal degrees), `altitude` (meters), `direction` (degrees), `direction_ref` (`T` true north, `M` magnetic north), `timestamp` (GPS time, ISO 8601 UTC), `place` (`city`, `region`, `country`, `country_code`, `sublocation`), `sources` (`exif`, `xmp`, `iptc`), `read_at`.

**Camera data:** `image_meta` of the attachment gets the fields WordPress cannot read (all of them for HEIC) plus `make`, `lens_make`, `lens_model`, `exposure_bias` and `focal_length_35mm`. `image_meta` is public in the REST API, so it never contains location data.

**Status** (meta `_hejmicroblog_gps_status`): `none` (no location data), `pending` (upload in progress), `removed`, `failed`. Meta `_hejmicroblog_gps_report` keeps the reason, the time and the files with problems.

No user may read or change the three fields through custom field APIs such as XML-RPC (`auth_callback` is always `false`): the first one holds the coordinates, and a forged status `removed` would open the federation gate. WordPress makes one exception that a plugin cannot switch off there: super admins of a multisite network pass every capability check. The plugin itself writes with `update_post_meta()`.

**Where you see it:**

- Editor, sidebar panel "Microblog": the images of the post with their status; for "failed" a warning with the file names and **Remove location data again**.
- Editor, check before publishing: a warning if an image failed (federation can start right after publishing), a note if images are still unchecked (they are cleaned when publishing).
- Media library: column "Location data" in the list view and field "Location data" in the attachment details, both with **Remove location data again** and only for media the user may edit (otherwise a dash or no field): "removed" tells that a photo contained a location.

**Not supported (status "failed"):** location data in extended XMP (spread over several APP1 segments) and compressed XMP; such files would have to be rewritten. XMP in UTF-16 or UTF-32 is read and cleaned like UTF-8 (spaces in the same encoding); if it cannot be decoded, the status is "failed" (`xmp_encoding`).

### Videos and motion photos

Phone videos carry the place in their QuickTime metadata. HEJ Microblog cleans MP4, MOV, M4V and 3GP/3G2 videos (`video/mp4`, `video/quicktime`, `video/x-m4v`, `video/3gpp`, `video/3gpp2`) with the same hooks, the same status and the same private storage as images (source `quicktime` in `_hejmicroblog_gps`). Which videos: video blocks, videos in "Media & Text" and "Cover" blocks and `<video>` or `[video]` in classic content (`PostImages::media_ids()`; the image list `PostImages::ids()` for search engines, social images and camera data stays images only).

- **Detection** by content, not by file name: `ftyp` with a video brand (`isom`, `iso2`, `mp41`, `mp42`, `avc1`, `M4V `, `qt  `, `3gp*` …) or an old MOV without `ftyp`. Image brands (HEIC, AVIF) win. A well-formed `ftyp` with an unknown brand (e.g. `pana` of some cameras) is checked as a video if the file has a `moov` box, otherwise it is `unsupported_format`; files of an unknown format are never loaded into memory.
- **Cleaned in place:** `©xyz` and `loci` in `udta` (movie and track level), `meta` (ISO and QuickTime layout) with `keys`/`ilst` (`com.apple.quicktime.location.*` and other clear location keys) or `ilst ©xyz`, XMP in `uuid` and `udta/XMP_` (also UTF-16), fragments (`moof`/`traf`), and EXIF GPS of an embedded cover image (`covr`). Text values become spaces, binary values zeros with a neutral data type, `loci` becomes a `free` box of the same size. No box moves, no offset changes, the video is never re-encoded.
- **Streaming:** the file is never loaded into memory and `mdat` is skipped (64-bit sizes, size 0, `moov` before or after `mdat`). A 400 MB test video is cleaned with about 6 MB of memory. Limits for depth, number of boxes and metadata size stop unusual files with "failed".
- **Writing:** only if something was found, a temporary copy in the same folder gets the changed bytes; it must have the same length, a valid box structure, identical bytes outside the changed ranges and no location left, then it replaces the original. Otherwise the original stays.
- **Reported, not cleaned (status "failed"):** tracks that record the position while filming (`gpmd`, `camm`, `rtmd`, timed metadata `mebx` with a location key: `location_track`) and unknown timed metadata tracks (`unknown_track`). `mebx` tracks without a location key (e.g. camera settings of phones) are fine, and so is the metadata track of Google motion photos (`mett` with `application/motionphoto-image-meta` or the older `application/microvideo-image-meta-stream`) once its sample has been read and parses completely as scores, timestamps and flags; any other `mett` type stays `unknown_track`. A compressed movie header (`moov/cmov`) is not unpacked: `compressed_movie`.
- **Last check before "clean":** after reading and after cleaning, every `udta` and `meta` box (all levels, without image data, in chunks and within its own limit) is searched for text in ISO 6709 form (`+12.3456-045.6789`, also UTF-16). Text that is left, e.g. in an `ilst` item without its key or in a comment, gives `residual_location`, and the original stays.
- **Unexpected errors** while checking or cleaning never stop an upload or a save: the status is "failed" (`unexpected_error`), the original stays and the temporary file is deleted.
- **Attachment metadata:** WordPress reads only technical fields of videos and never their location; location-like keys are removed from the video metadata anyway, and the embedded cover image is cleaned before WordPress can turn it into its own attachment.
- **Motion photos:** the video in a JPEG (after the main image, after MPF images and vendor trailers) and in HEIC/HEIF (`mpvd`, an appended MP4, `moov` of an image sequence) is cleaned like a video; the still image stays as it is. A motion photo whose video is announced but cannot be read gets "failed" (`video_unreadable`). Random `ftyp` bytes inside image data are ruled out by a plausibility check.
- **Other video formats** (WebM, OGV, AVI, WMV …) are not checked; the editor shows a calm note and federation is not held back for them.

**Limits:** position tracks are only reported, never cleaned; subtitle tracks (e.g. of drones, which often write the position as text) and audio files are not checked; other video formats are not checked.

### Location

The location of a micro post uses the WordPress Geodata convention: post meta `geo_latitude`, `geo_longitude`, `geo_address` and `geo_public` (`1` public, `0` private). The plugin registers these fields for micro posts, unless another plugin already registered them. They are in the REST API only for users who can edit the post (context `edit`); public responses never contain them.

**Editor, sidebar panel "Microblog" → Location:**

- The current location: the address, otherwise "Coordinates set", otherwise "No location".
- **Show location publicly** (`geo_public`). A location is private until you switch this on.
- **Use location from photo or video:** shown if an image or video of the micro post has stored location data (see "Photos"). With several of them a selection lists the file name and the place name (no map, no coordinates). The button writes the coordinates of the photo and the address from its place (city, region, country, e.g. "Jena, Thüringen, Deutschland") and sets the location to private. Images and videos must be saved in the micro post first.
- **Remove location:** clears all four fields when the post is saved.

The panel can be turned off with the filter `hejmicroblog_location_ui` (`$show`, `$post`), e.g. if a location plugin brings its own UI; it is also hidden if the fields are not available in the REST API. A location plugin can take over the write with `hejmicroblog_location_from_image` (return `false`). While the panel is hidden, "Use location from photo or video" writes nothing through the REST route either (error `hejmicroblog_location_managed_elsewhere`, status 409), so a location plugin that hides the panel keeps sole control over `geo_*`.

**HEJ Location** (1.0.4 or later): once micro posts are enabled in its settings, HEJ Location alone manages their location. HEJ Microblog then hides its own location section, before the filter `hejmicroblog_location_ui` is asked, and "Use location from photo or video" writes nothing (error `hejmicroblog_location_managed_elsewhere`). If micro posts are not enabled there but a post still has a location of HEJ Location, that post does not offer the photo button and shows a note instead (error `hejmicroblog_location_set_by_hej_location`, status 409): the coordinates of the photo could be more precise than the ones chosen there. **Show location publicly** and **Remove location** still work.

HEJ Microblog answers the filter `hejlocation_attachment_gps` (priority 10) with the stored location of a photo: `lat` and `lng` (float) and `captured_at` (Unix time of the GPS time stamp or the camera's capture time, otherwise `null`). An answer of an earlier callback is kept, an image without stored data gives `null`. So "Location from photo" in HEJ Location finds the place of photos whose files no longer contain it; HEJ Location then applies its own precision. Without HEJ Location the filter is never called.

The location is shown (block "Location", `{hejmicroblog_location}`, ActivityPub) only if `geo_public` is `1`. If a post has several `geo_public` rows, every one must be `1`. A micro post with a password never shows or federates its location, also not after a filter; on the site the location appears once the visitor has entered the password. Coordinates and place names of photos stay in `_hejmicroblog_gps` and are never output.

### Fediverse (ActivityPub)

ActivityPub is **optional**. HEJ Microblog works fully without it: formats, editor, output, feeds, search engines and "Location from photo" do not need it, and without the plugin nothing of this section appears (no settings, no editor notices, no filters at work).

Whether micro posts are federated is decided **only in the ActivityPub settings**: with the [ActivityPub](https://wordpress.org/plugins/activitypub/) plugin (tested with 9.6) active on the site, select "Micro posts" under **Settings → ActivityPub → Supported post types**. HEJ Microblog does not add the support itself (filter `hejmicroblog_activitypub_support`, default `false`, to add it in code). Everything below applies only while micro posts are selected there; otherwise micro posts stay out of the Fediverse and all filters return their values unchanged.

- **Note without title:** micro posts are always sent as `Note`, without `name` and `summary`, and without the title in the content template.
- **Content:** rendered in the render context `federation`, a syndication context like feeds: no slider, no camera data line, no location in the text, no empty paragraphs. Wherever ActivityPub transforms a post (publishing in the editor via REST, the outbox cron, the JSON view), the context is `federation`, independent of the request.
- **Images as attachments:** the images ActivityPub attaches (at most its maximum, default 4, Settings → ActivityPub; Mastodon shows up to 4) are removed from the text, their captions stay as paragraphs, so images do not appear twice. Images beyond the maximum stay in the text. The alternative text of the image block becomes the image description (`name`). Filter `hejmicroblog_activitypub_dedupe_images` (`$dedupe`, `$post`).
- **Camera data:** sent as EXIF data of the attachments only if camera data is shown for the micro post, never for a post with a password.
- **Location:** sent as `Place` (latitude, longitude, name) only if the location is public; otherwise never, even though ActivityPub sends a location without `geo_public` by default. Filter `hejmicroblog_activitypub_location` (`$place`, `$post`).
- **Held back while location data remains:** with **Settings → Microblog → Fediverse → Do not federate micro posts while location data could not be removed from an image or video** (option `hejmicroblog_hold_federation_on_gps_failure`, on by default) a micro post is not federated while an image or video has the status `failed`, `pending` or was not checked yet (filter `hejmicroblog_hold_federation`, function `hejmicroblog_is_federation_held()`). The editor sidebar and the check before publishing show a notice. Once the data is removed, the next save federates the micro post (as `Create`, if it is younger than a month).
- **Editor notices** (sidebar and check before publishing): "Only the first N images are shown in the Fediverse." if a micro post has more images than ActivityPub sends, and the notice about held back federation. The warning for images whose alternative text is empty or looks like a file name (`IMG_3067`, `DSCF1234`, the file name or title of the image; filter `hejmicroblog_alt_filename_patterns`) appears always, also without ActivityPub (accessibility).

The settings section "Fediverse" exists only while ActivityPub is active. If micro posts are not selected there, it shows a notice with a link to the ActivityPub settings; if they are, "Micro posts are federated.", the maximum number of attachments and the link. Sending itself is left to ActivityPub.

### Comments

Micro posts support comments; replies from the Fediverse arrive as comments through ActivityPub.

- **Block theme:** the single template has a comments area (`core/comments`) below the post: title, list, pagination and form. Each comment is an `h-cite p-comment` with `p-author h-card`, `dt-published` and `u-url` on the date and `e-content`. If ActivityPub federates micro posts, the block **Fediverse reactions** (`activitypub/reactions`) appears once above the comments (filter `hejmicroblog_template_reactions`); the copy ActivityPub inserts after the content through block hooks is removed from this template. Without ActivityPub the template has no reactions. The archive template has no comments, but each entry has the block **Micro post comments link** (`hej-microblog/comments-link`) below the content.
- **Blocks:** `hej-microblog/comments-link`, see "Blocks".
- **Bricks:** `{hejmicroblog_comments_url}` and `{hejmicroblog_comments_label}`, see "Bricks".

### Output

The plugin works with block themes (templates and blocks) and with Bricks (condition and dynamic tags). Other classic themes get the camera data, the gallery slider, microformats on images and the archive titles.

#### Details: only on the page of the micro post

Camera data (the automatic line at images and slides, the block "Camera data", the Bricks tags `{hejmicroblog_camera*}`) and the location (block "Location", `{hejmicroblog_location}`) are details. They are shown on the page of the micro post itself (`is_singular( 'hejmicroblog' )` and the rendered post is the queried object). Everywhere else (archives, query loops, a micro post in a loop on another page) is a list, where details only appear with the option **Show camera data and location in lists and archives**. Text, images, the gallery slider and the post format are shown everywhere. Editor previews (REST) count as the single page, everything ActivityPub transforms counts as `federation` (see "Fediverse"); in the Bricks builder a single template counts as single for its preview post, an archive template as list. Filters: `hejmicroblog_show_details`, `hejmicroblog_details_context`.

#### Empty paragraphs

Empty paragraph blocks of micro posts (nothing but whitespace, `&nbsp;` or `<br>`, e.g. the empty paragraph of the image template) are not rendered. The stored content is not changed.

#### Post format as selector

- `post_class()` adds `format-<slug>` (`format-standard` without a format), e.g. on the items of a Query Loop; the body of a single page has `single-format-<slug>`.
- The entry of the plugin's templates (`.hej-microblog-entry`) and the gallery slider get `format-<slug>` and `data-micro-format="<slug>"` (`standard` without a format).
- Bricks: the same class and attribute are added automatically, without a builder setting, to the root of an element that repeats a Query Loop over micro posts (every loop item gets the format of its post) and to the root of the element **Post Content** when it renders a micro post (single templates and loops). Existing classes and attributes are only added to, never replaced. Filter `hejmicroblog_bricks_format_attributes` (`$enabled`, `$post`, `$element`) turns it off.
- An attribute `data-micro-format` = `{hejmicroblog_format}` set by hand (Style → Attributes) is no longer needed for these elements; it still works for other elements, e.g. a container around the Post Content, and is never overwritten.

```css
[data-micro-format="image"] .wp-block-post-content { font-size: 0.9em; }
[data-micro-format="image"] .brxe-post-content { font-size: 0.9em; }
.single-format-image .brxe-post-content figure { margin-inline: 0; }
.hej-microblog-slider[data-micro-format="gallery"] { --hej-microblog-slider-aspect-ratio: 4 / 5; }
```

#### Camera data

If camera data is shown for a micro post (setting **Display → Camera data**, per post in the editor), every image block and every image of a gallery gets a line below the image and its caption:

```html
<p class="hej-microblog-camera">Fujifilm X100VI · 23 mm · f/2,8 · 1/250 s · ISO 400</p>
```

Parts: camera (make and model, company suffixes removed, the make not repeated), lens (left out if it names the camera, e.g. phones and fixed lenses), focal length (with the 35 mm equivalent in brackets for small sensors, e.g. "6,8 mm (24 mm equiv.)"), aperture, shutter speed, ISO. Missing parts are left out; numbers follow the site language. The line is plain text, so it is styled like a caption (variables `--hej-microblog-meta-font-size`, `--hej-microblog-meta-color`, `--hej-microblog-meta-margin`).

While a micro post asks for its password, there is no camera data: not in the blocks, the Bricks tags or the public functions. `hejmicroblog_get_camera_data()` without a post is also empty for an image uploaded to such a post.

#### Gallery slider

Gallery blocks of micro posts become an accessible slider; swiping and scroll snap work without JavaScript, a small script (`assets/js/slider.js`, no dependencies) adds previous/next buttons, dots (up to 10 images), a counter, arrow keys, Home/End and an announcement "Image 2 of 5" for screen readers. No autoplay; with reduced motion the slider jumps instead of scrolling. The first image loads eagerly, the others lazily. Captions, camera data and the lightbox of Bricks stay. Script and styles load only on pages that need them.

```html
<figure class="hej-microblog-slider wp-block-gallery-1 …" role="region" aria-roledescription="carousel" aria-label="Gallery, 3 images" style="--hej-microblog-slider-aspect-ratio: 3 / 2" data-hej-microblog-slider>
  <div class="hej-microblog-slider__track" tabindex="0">
    <figure class="wp-block-image hej-microblog-slider__slide" role="group" aria-roledescription="slide" aria-label="1 of 3">…</figure>
    …
  </div>
  <figcaption class="blocks-gallery-caption">…</figcaption>
  <div class="hej-microblog-slider__controls" hidden>
    <button class="hej-microblog-slider__button hej-microblog-slider__button--prev">…</button>
    <div class="hej-microblog-slider__dots"><button class="hej-microblog-slider__dot">…</button>…</div>
    <span class="hej-microblog-slider__counter" aria-hidden="true">1 / 3</span>
    <button class="hej-microblog-slider__button hej-microblog-slider__button--next">…</button>
  </div>
  <span class="hej-microblog-slider__status hej-microblog-visually-hidden" aria-live="polite"></span>
</figure>
```

The grid classes of the core gallery (`wp-block-gallery`, `has-nested-images`, `columns-*`, `is-cropped`, layout classes) are removed so its grid styles do not apply; the unique class `wp-block-gallery-<n>` and classes from block supports stay. Once the script runs, the slider gets `is-ready`.

**Aspect ratio:** taken from the first image (attachment metadata, otherwise its `width`/`height` attributes), reduced (e.g. `3 / 2`, `3 / 4`), and set inline as `--hej-microblog-slider-aspect-ratio` on the slider element; without dimensions `4 / 3`. Images are shown with `object-fit: contain`, so other formats are never cropped. The variable is read on the images inside the slides, so a value set on `.hej-microblog-slider__track` or `.hej-microblog-slider__slide` (theme CSS, Bricks) wins without `!important`; on `.hej-microblog-slider` itself it needs `!important` to beat the inline value. Or use the filter `hejmicroblog_gallery_slider_aspect_ratio`.

**CSS variables** (set on `.hej-microblog-slider` or a parent): `--hej-microblog-slider-gap`, `-radius`, `-aspect-ratio`, `-object-fit` (`contain`), `-bg`, `-control-size` (44px), `-control-color` (`currentColor`), `-control-bg`, `-control-border`, `-control-radius`, `-dot-size`, `-dot-target`, `-dot-color`, `-dot-active-color`, `-caption-margin`, `-caption-font-size`, `-caption-align`, `-controls-justify`, `-controls-gap`, `-controls-margin`, `-counter-font-size` (all prefixed `--hej-microblog-slider`).

#### Blocks

Category "Microblog", dynamic (rendered in PHP), with color, typography and spacing supports. In a Query Loop they use the post of the loop.

| Block | Output | Settings |
| --- | --- | --- |
| `hej-microblog/format` | Icon and label of the post format, linked to its archive; nothing for the standard format | `display` (`icon-label`, `icon`, `label`), `isLink` |
| `hej-microblog/camera-data` | Camera data of the first image of the post that has some (class `hej-microblog-camera`) | – |
| `hej-microblog/location` | Public location (`p-location h-geo` with `p-name`, `p-latitude`, `p-longitude`) | `display` (`auto`, `address`, `coordinates`) |
| `hej-microblog/format-nav` | Navigation of the format archives (`nav` > `ul`, current item with `is-active` and `aria-current="page"`) | `showAll`, `onlyWithPosts`, `showIcons` |
| `hej-microblog/comments-link` | Link to the comments, same data as `{hejmicroblog_comments_label}`/`{hejmicroblog_comments_url}`: "Write a comment" → `#respond`, "1 comment"/"3 comments" → `#comments`; nothing if comments are closed and there are none (classes `hej-microblog-comments-link--no-comments`/`--has-comments`) | `showIcon` (speech bubble, default off) |

Location: comes exclusively from the WordPress Geodata convention (`geo_latitude`, `geo_longitude`, `geo_address`, `geo_public`), set in the editor (see "Location") or by a location plugin. A location is only shown if `geo_public` is set to a true value; without `geo_public` the location is private. The location data removed from photos (`_hejmicroblog_gps`) is only copied into these fields with **Use location from photo or video**, never output directly.

#### Block theme templates

With a block theme the plugin registers two templates, which the theme (`templates/single-hejmicroblog.html`, `templates/archive-hejmicroblog.html`) or the Site Editor can override:

- **Single micro post** (`hej-microblog//single-hejmicroblog`): `article.h-entry` with format and date (`dt-published`, `u-url`), the content (`e-content`), the location, optionally the Fediverse reactions, the comments (see "Comments") and links to the previous and next micro post. Camera data comes with the images, so the template has no camera data block.
- **Micro post archive** (`hej-microblog//archive-hejmicroblog`, also for the format archives): a group `h-feed` with the archive title (`p-name`), the format navigation, a Query Loop of `article.h-entry` items (format and date, content, location, comments link with icon), pagination and a "No micro posts found." message.

Images get `u-photo`. The archive title is "Micro posts" or "Micro posts: Image" (also in classic themes and in Bricks' `{archive_title}`). Format archives only list micro posts, never regular posts with the same format.

#### Bricks

The plugin adds no elements; templates are built with the elements of Bricks.

- **Condition** "Microblog → Post format" (`==`/`!=`, values: Standard and the post formats). It checks the post of the current loop, in the builder the preview post, otherwise the current post.
- **Dynamic tags** (group "Microblog"), empty without a micro post or data; the camera and location tags are details (see "Details"):

| Tag | Value |
| --- | --- |
| `{hejmicroblog_format}` | Post format slug (`standard` without format) |
| `{hejmicroblog_format_label}` | Label of the post format |
| `{hejmicroblog_format_icon}` | Icon as inline SVG (not escaped; in the builder it may appear empty for users without `unfiltered_html`) |
| `{hejmicroblog_format_url}` | URL of the format archive (for links) |
| `{hejmicroblog_title}` | Display title |
| `{hejmicroblog_camera}` | Camera data of the post (first image with data) |
| `{hejmicroblog_camera_body}`, `{hejmicroblog_camera_lens}` | Camera, lens |
| `{hejmicroblog_camera_exposure}` | Focal length · aperture · shutter speed · ISO |
| `{hejmicroblog_location}` | Public location (address or coordinates) |
| `{hejmicroblog_comments_url}` | Permalink with `#comments`, without comments `#respond`; empty if comments are closed and there are none |
| `{hejmicroblog_comments_label}` | "Write a comment", "1 comment", "3 comments"; empty if comments are closed and there are none |

Camera tags follow the display setting of the post, like the camera line.

**Recipe**

1. *Single:* Bricks → Templates → new template "Single", condition post type "Micro post". Add a container with the class (or attribute) `h-entry`; for format styles on it add the attribute `data-micro-format` = `{hejmicroblog_format}` (Style → Attributes), or use `.single-format-<slug>` on the body. Meta row: a Text Basic with `{hejmicroblog_format_icon} {hejmicroblog_format_label}`, link `{hejmicroblog_format_url}`, and the condition "Microblog: Post format" `!=` Standard; a Post Meta / Text with the date. Then the element **Post Content** with the class `e-content` (images get their camera line and galleries become the slider automatically). Below: a Text Basic `{hejmicroblog_location}`.
2. *Archive:* new template "Archive", condition "Post type archive: Micro post" (covers `/micro/<format>/` as well). A heading `{archive_title}` with class `p-name` and links to the format archives (a Nav Menu or Text elements with the URLs from "URLs"). A container with class `h-feed` as loop container, inside it a Query Loop (main query) on a block with class `h-entry` (it gets `format-<slug>` and `data-micro-format` automatically), containing the meta row as above and **Post Content** (class `e-content`) or an excerpt. Use the condition "Microblog: Post format" to show different layouts per format, e.g. a larger image for `image`.
3. Style via Global Classes and the CSS variables above (e.g. `--hej-microblog-slider-aspect-ratio: 4 / 5` on `.hej-microblog-slider__track`), per format with the attribute selector, e.g. `[data-micro-format="image"] { … }` or `[data-micro-format="standard"] { … }`, on single pages also `.single-format-image …`.
4. Camera data and location appear in the single template; in the archive loop only with the option for lists.
5. *Comments:* in the single template, below Post Content, the element **Comments** (Bricks renders list and form; class `p-comment` on the comment items if you want microformats). In the archive loop no comments, but a link: a Text Basic or Button with the text `{hejmicroblog_comments_label}` and the link `{hejmicroblog_comments_url}`; give it the condition "Dynamic data" `{hejmicroblog_comments_label}` is not empty to hide it on posts with closed comments.

### Feeds

- **Microblog feeds:** `/micro/feed/` and `/micro/<format>/feed/` (and their variants such as `/atom/`) always exist.
- **Main feed:** with **Settings → Microblog → General → Feeds → Include micro posts in the main feed** (option `hejmicroblog_in_main_feed`, off by default), `/feed/` and its variants list micro posts in addition to posts. Category, tag, author, date, search and comment feeds stay unchanged.
- **Content:** micro posts always have their full content in feeds, also with *Settings → Reading → For each post in a feed, include: Excerpt*. Galleries become a plain sequence of images with their captions (the caption of the gallery follows as a paragraph); there is no slider markup and no controls, no camera data line, no location and no empty paragraphs.
- **Title:** empty by default, the convention of microblogs: feed readers then show the content. To use the fallback title instead:

  ```php
  add_filter( 'hejmicroblog_feed_title', fn( $title, $post ) => hejmicroblog_get_fallback_title( $post ), 10, 2 );
  ```

- **Render contexts:** `single` (page of the micro post), `list` (archives, loops) and `feed`. Feeds are a *syndication context*: content leaves the website and gets plain markup. The context `federation` (see "Fediverse") is a syndication context as well; further contexts join with the filters `hejmicroblog_contexts` and `hejmicroblog_syndication_contexts`.

### Search engines

**Settings → Microblog → Search engines**:

- **Micro posts:** *Index* or *Noindex* per post format, including micro posts without a format (option `hejmicroblog_robots`). Default: **noindex** for every format.
- **Archives:** *Index* or *Noindex* for `/micro/` and `/micro/<format>/` (option `hejmicroblog_robots_archive`, default **index**).
- **Per micro post:** the editor sidebar "Microblog" (meta `_hejmicroblog_robots`: `''` default of the format, `index`, `noindex`).

Resolution: the post meta wins, otherwise the default of the format; only published micro posts without a password can be indexed. `noindex` is always output as `noindex, follow`.

Output:

- **Without an SEO plugin:** the robots tag of WordPress (`wp_robots`) for single micro posts and the archives.
- **With SEOPress** (feature "Titles & Metas" on): the result is passed to SEOPress, which renders the only robots tag. The SEOPress checkbox "noindex" of a micro post also leads to noindex. The values replace the SEOPress setting for the post type "Micro posts"; SEOPress still wins with its site-wide noindex (Titles & Metas → Advanced), for password protected posts and for paginated archives with "noindex on paged archives". The settings page shows a note when SEOPress settings for micro posts contradict these values (post type or archive noindex, site-wide noindex, micro posts missing in the SEOPress sitemap).
- **With another SEO plugin** (Yoast SEO, Rank Math, All in One SEO, The SEO Framework): that plugin decides about the robots tag, the titles and the sitemap; set them there for the post type "Micro posts". HEJ Microblog does not change its robots tag, neither with the settings nor with the selection of a micro post. The selection only applies to the core sitemap, and all four plugins switch that off while their own sitemap is on; their own sitemap may list micro posts set to noindex here. The settings page names the plugin and says so, and so does the help text of "Indexing" in the editor. Everything can still be changed, stays saved and applies again without the other plugin. Rank Math outputs nothing until its setup is completed or skipped.
- **With SEOPress while "Titles & Metas" is off:** like without an SEO plugin, or like with another SEO plugin if one of these four is active, too. The XML sitemap of SEOPress still lists only indexable micro posts.
- **With Slim SEO:** the indexing of this plugin applies, because Slim SEO uses the robots tag of WordPress (`wp_robots`), too. A noindex set in Slim SEO (post type or single post) always stays, even if HEJ Microblog says "index". Slim SEO replaces the core sitemap with its own, which knows only its own noindex: micro posts set to noindex here may be listed there. To remove single micro posts, set noindex for them in Slim SEO. **Careful:** noindex for the whole post type "Micro posts" in Slim SEO removes all of them from its sitemap, but also sets all of them to noindex, including those with "index" here. If its sitemap feature is off, the core sitemap stays and lists only indexable micro posts.

HEJ Microblog recognises these plugins by their constants (`Seo\Integration`); the filter `hejmicroblog_seo_mode` changes the result (`seopress`, `other`, `core`). Never answer `other` for Slim SEO: micro posts set to noindex would become indexable.

### SEOPress

Besides the robots tag, for single micro posts:

- **Title:** if SEOPress would render an empty title or only the site name, it gets "<fallback title> <separator> <site name>" (the variables `%%post_title%%`/`%%title%%` hold the fallback title). A title set in the micro post wins.
- **Meta description:** if the micro post has none of its own, the excerpt or the text of the micro post, without HTML, shortened to 160 characters at a word boundary. None for a post with a password, also if it has an excerpt.
- **Open Graph / Twitter Card:** the social image follows the setting "Social image" (see below); the first image of the micro post comes with width, height and alt text (`og:image`), `twitter:image` with alt text. Titles and descriptions follow the SEO title and description.

Without SEOPress the plugin only sets the document `<title>` (see "Display titles") and renders no Open Graph tags.

### Social image and Image Socialiser

Optional: [Image Socialiser](https://github.com/krafit/image-socialiser) by Simon Kraft (GPL-2.0) generates branded Open Graph images per post as static files and passes them to SEOPress. HEJ Microblog works without it.

**Settings → Microblog → Search engines → Social image** (option `hejmicroblog_social_image`). The field only appears with SEOPress and its feature "Social Networks", because the social image is output through it (SEOPress Pro has no output of its own without it). While the field is hidden, the stored value stays. With SEOPress alone it has no choice: it says that micro posts use their first image, otherwise the SEOPress default image, and links Image Socialiser once. With SEOPress and Image Socialiser active, it offers three options:

- **First image, then Image Socialiser** (`first_image_then_plugin`, default): micro posts with an image use their first image; micro posts without an image use the image of Image Socialiser if it is available, otherwise the SEOPress default.
- **First image** (`first_image`): micro posts with an image use their first image; without an image the SEOPress value stays.
- **Image Socialiser** (`plugin`): every micro post uses the image of Image Socialiser; the first image is not set.

**With a password** the setting does not apply: no photo of the post and no generated card (it may show the photo or the former text). What stays is the value of SEOPress itself, i.e. an image set in the post or the default image. If that is one of the photos of the post (SEOPress uses the featured image also for posts with a password), there is no social image. The stored password counts, not the cookie of the visitor, because the tags end up in caches.

Order of precedence without a password, per network (`og:image`, `twitter:image`):

1. An image set in the micro post in SEOPress always wins.
2. An image chosen in the micro post in Image Socialiser (its sidebar), if Image Socialiser is available.
3. The setting above.

Image Socialiser counts as available if it is active, micro posts are enabled there (Settings → Social Images → General → Post types) and it outputs through SEOPress (it picks the first active SEO plugin it supports). Otherwise every setting behaves like "First image". While Image Socialiser is active but not available, a notice on the settings page says why. With "First image" and micro posts enabled in Image Socialiser, a notice says that its images are generated but not used.

How the result stays the same in any load order:

- Image Socialiser resolves every image of a post through its filter `image_socialiser_resolved_image`. HEJ Microblog returns `null` there (priority `PHP_INT_MAX`) for micro posts whose image does not come from Image Socialiser. Image Socialiser then keeps the SEOPress value and prints nothing on its own (its `og:image` on `wp_head` 99 if SEOPress never called the image filters, and the oEmbed thumbnail).
- HEJ Microblog captures the SEOPress value at the lowest priority of `seopress_social_og_thumb`/`seopress_social_twitter_card_thumb` and decides at the highest one: first image, the captured SEOPress value (image set in the post), or the current value (Image Socialiser or the SEOPress default). Each call returns one tag block, so `og:image` and `twitter:image` appear once.
- Generation stays in Image Socialiser; HEJ Microblog never renders or deletes its images.

**Card text:** micro posts usually have no title, and Image Socialiser reads its own field "title" (`_image_socialiser_title`) first, then the post title. Its content hash (which decides when a card is regenerated) and its editor preview read the same field. So HEJ Microblog writes the fallback title (first words of the text, see "Display titles") into that field whenever a micro post is saved:

- Only if Image Socialiser is active and micro posts are enabled there (filter `hejmicroblog_image_socialiser_sync_title`, `$sync`, `$post`).
- Only if the field is empty or still holds the value HEJ Microblog wrote last (remembered in `_hejmicroblog_is_title`). A title you set in the Image Socialiser sidebar stays; empty the field to get the fallback title back.
- It runs on `save_post_hejmicroblog` (after the location data removal) and again after the REST API wrote the meta of the request (the block editor may send the old value back), both before `wp_after_insert_post`. Image Socialiser therefore sees the new title, and an edited text regenerates the card.
- If a micro post gets a password later, the date replaces the stored title from the text, also while the sync is switched off (Image Socialiser shows the field in the REST API). A title set by hand stays. Micro posts that already had a password: save them once or run the command below.
- Existing micro posts: `wp hej-microblog image-socialiser sync-titles` (`--dry-run` to preview), then `wp image-socialiser regenerate <ids>` as the command suggests.
- If the field stays empty (sync switched off, not synced yet), the filter `image_socialiser_binding_text` (source `title`) still puts the fallback title on the rendered card, but the hash does not notice text changes then.

**Recommendation:** do not set the subtitle source of Image Socialiser to "Excerpt" for micro posts. The excerpt starts with the same words as the fallback title, so the card would show them twice. Use "Category", "Tagline" or none, or set a subtitle in the micro post.

### Sitemaps

Only indexable micro posts are listed in these two sitemaps. Other SEO plugins, including Slim SEO, replace the core sitemap with their own, see "Search engines".

- **Core sitemap** (`/wp-sitemap.xml`): micro posts with noindex (format default or post meta) are left out; if none is indexable, the post type is removed from the sitemap.
- **SEOPress sitemap** (`/sitemaps.xml`): the same selection, also for the counts in the index; if none is indexable, micro posts are removed from the index (and `/hejmicroblog-sitemap1.xml` returns 404). The SEOPress setting itself stays unchanged.

The selection runs in the database (`tax_query`/`meta_query`, with mixed format defaults two ID queries, never one query per post) and is cached until posts or terms change. The filter `hejmicroblog_indexable` changes single decisions (robots tag, `hejmicroblog_is_indexable()`), not the database selection; use `hejmicroblog_sitemap_query_args` for the sitemaps.

### Display titles

The stored title stays empty. Where a title is needed (admin list, document `<title>`), the plugin shows the first words of the content without HTML and shortcodes, otherwise "Micro post from {date}, {time}" in the date and time format of the site.

A micro post with a password always gets the date, also after the password was entered: titles end up in `<title>`, SEO tags, caches and generated images. In the admin, users who may edit the post still see the text. For other posts the admin shows the text only to users who may read the post (`read_post`), otherwise the date, e.g. for drafts of others. The filters `hejmicroblog_fallback_title` and `hejmicroblog_fallback_title_words` are not asked for these date titles.

### URLs

| URL | Content |
| --- | --- |
| `/micro/` | Archive of all micro posts |
| `/micro/feed/` | Feed of all micro posts (see "Feeds") |
| `/micro/<format>/` | Micro posts of one post format, e.g. `/micro/image/` |
| `/micro/<format>/feed/` | Feed of one post format |
| `/micro/<format>/page/2/` | Pagination |
| `/micro/<timestamp>/` | Single micro |

The URL base `micro` can be changed under **Settings → Permalinks → Microblog base**. The rewrite rules are regenerated automatically.

### Settings

**Settings → Microblog** (heading "HEJ Microblog") has one tab per topic; each tab is saved on its own and keeps the values of the other tabs:

- **General**
  - **Microblog base:** the current URL base, changed under Settings → Permalinks.
  - **Display → Camera data:** **Show camera data by default** (option `hejmicroblog_show_exif`, off by default). Each micro post can override it in the editor.
  - **Display → Lists and archives:** **Show camera data and location in lists and archives** (option `hejmicroblog_details_in_lists`, off by default). Off: camera data and location only appear on the page of the micro post, see "Output → Details".
  - **Feeds → Main feed:** **Include micro posts in the main feed** (option `hejmicroblog_in_main_feed`, off by default), see "Feeds".
- **Search engines:** indexing per post format and of the archives, see "Search engines"; source of the social image (only with SEOPress; a choice only with Image Socialiser as well), see "Social image and Image Socialiser". With SEOPress, notices show how the values reach SEOPress and where its settings contradict them.
- **Fediverse** (only with the ActivityPub plugin active): status of ActivityPub and **Do not federate micro posts while location data could not be removed from an image or video** (option `hejmicroblog_hold_federation_on_gps_failure`, on by default), see "Fediverse".
- **Advanced**
  - **Uninstall → Delete content:** **Also remove all content when the plugin is deleted** (off by default).
  - **System status:** what the removal of location data needs on the server: the built-in cleaner and a writable uploads folder (required; if missing, a notice appears on the micro post screens and this page, with a link to this tab), the PHP extension exif, Imagick with HEIC support (server-side HEIC conversion) and GD, each with what it means.

Tabs are addressed with the parameter `tab` (`options-general.php?page=hej-microblog&tab=search`); an unknown tab, or "Fediverse" without ActivityPub, opens "General". The plugin list has a "Settings" link to the page.

## Uninstall

Deleting the plugin removes all `hejmicroblog_*` options on every site. Only on sites where the option above is enabled, all micro posts are deleted as well, with their meta, revisions, comments and the attached images that no other post uses (as featured image or in its content), the stored location data of all images (`_hejmicroblog_gps`, `_hejmicroblog_gps_status`, `_hejmicroblog_gps_report`), and the card titles written for Image Socialiser (`_hejmicroblog_is_title`; `_image_socialiser_title` only where it still holds that value). The Geodata fields `geo_*` are deleted with the micro posts; on other posts they are never touched. This cannot be undone.

## For developers

| Hook / function | Purpose |
| --- | --- |
| `hejmicroblog_get_fallback_title( $post )` | Display title of a micro post |
| `hejmicroblog_get_slug()` | Current URL base |
| `hejmicroblog_show_exif( $post )` | Whether the camera data of a micro post is shown (meta, otherwise the site setting) |
| Filter `hejmicroblog_show_exif` | Change that decision (`$show`, `$post`) |
| Filter `hejmicroblog_allowed_blocks` | Block types in the editor of micro posts |
| Filter `hejmicroblog_format_templates` | Templates per format (`format => [ [ name, attributes, inner blocks ], … ]`, key `_default` for the rest); add it before `init` |
| Filter `hejmicroblog_format_labels` | Labels of the post formats (`format => label`) |
| Filter `hejmicroblog_format_icons` | Icons of the post formats (`format => absolute path of an SVG file`, rendered inline, use `currentColor`) |
| Filter `hejmicroblog_admin_bar_after` | Item of the "+ New" menu in the admin bar after which "Micro post" is shown (default `new-post`) |
| Filter `hejmicroblog_editor_unloaded_blocks` | Blocks whose editor scripts are not loaded for micro posts (default `ollie/pattern-block`, the "Patterns" toolbar button of Ollie Pro) |
| Filter `hejmicroblog_fallback_title` | Change the display title (`$title`, `$post`); not asked for posts with a password |
| Filter `hejmicroblog_fallback_title_words` | Number of words (default 8) |
| Filter `hejmicroblog_post_formats` | Allowed post formats (core formats only) |
| Filter `hejmicroblog_restrict_post_formats_to_micro` | `false` keeps the format selection on regular posts |
| Action `hejmicroblog_settings_sections` | Add sections and settings to a tab of Settings → Microblog; fires once per tab (`$tab`, `$page`, `$group`), see below |
| `hejmicroblog_get_attachment_gps( $attachment_id )` | Stored location data of an image (array, see "Photos") or `null`, e.g. for "use the place of the photo" |
| Filter `hejmicroblog_attachment_gps` | Change that data (`$location`, `$attachment_id`) |
| `hejmicroblog_get_gps_status( $attachment_id )` | `none`, `pending`, `removed`, `failed` or `''` (never checked) |
| Action `hejmicroblog_gps_removed` | Fires once the location data of an image was removed from all its files (`$attachment_id`, `$location`) |
| Filter `hejmicroblog_system_status` | Add or change checks of the system status |
| `hejmicroblog_get_format( $post )` | Post format slug of a micro post (`standard` without format, `''` for other posts) |
| `hejmicroblog_get_format_url( $format )` | URL of a format archive (`''` for `standard` and unknown formats) |
| `hejmicroblog_get_camera_data( $attachment_id, $post )` | Camera data line of an image (plain text); with `$post` only if it is shown for that micro post; empty while the password is required |
| `hejmicroblog_get_location( $post )` | Public location (`address`, `latitude`, `longitude`, `text`) or `null` |
| Filter `hejmicroblog_camera_data_parts` | Change or reorder the parts (`$parts` with the keys `body`, `lens`, `focal_length`, `aperture`, `shutter`, `iso`; `$attachment_id`, `$image_meta`) |
| Filter `hejmicroblog_camera_data_separator` | Separator of the parts (default ` · `) |
| Filter `hejmicroblog_auto_camera_data` | `false` stops the automatic camera line below images (`$auto`, `$post`, `$attachment_id`) |
| Filter `hejmicroblog_gallery_slider` | `false` keeps a gallery as it is (`$slider`, `$post`, `$block`) |
| Filter `hejmicroblog_gallery_slider_aspect_ratio` | Aspect ratio of a slider (`$ratio` such as `3 / 2`, `$post`, `$block`); `''` sets no inline value |
| Filter `hejmicroblog_location_public` | Whether the location of a micro post is public (`$public`, `$post`) |
| Filter `hejmicroblog_location` | Change the public location (`$location`, `$post`) |
| `hejmicroblog_show_details( $post )` | Whether camera data and location of a micro post are shown here (page of the post, or lists with the option) |
| Filter `hejmicroblog_show_details` | Change that decision (`$show`, `$post`, `$context` `single`, `list`, `feed` or `federation`); always `false` in syndication contexts |
| Filter `hejmicroblog_details_context` | Change the context (`$context`, `$post`); Bricks uses it for the builder preview |
| Filter `hejmicroblog_contexts` | Known render contexts (default `single`, `list`, `feed`, `federation`) |
| Filter `hejmicroblog_syndication_contexts` | Contexts with plain markup, no slider and no details (default `feed`, `federation`) |
| Filter `hejmicroblog_main_feed_post_types` | Post types of the main feed when micro posts are included (`$post_types`, `$query`) |
| Filter `hejmicroblog_feed_title` | Title of a micro post in feeds (`$feed_title` default `''`, `$post`, `$title`) |
| `hejmicroblog_is_indexable( $post )` | Whether search engines may index a micro post |
| Filter `hejmicroblog_indexable` | Change that decision (`$indexable`, `$post`) |
| Filter `hejmicroblog_archive_indexable` | Indexing of the archives (`$indexable`, `$format`, `''` for `/micro/`) |
| Filter `hejmicroblog_seo_mode` | Who renders the robots tag: `seopress`, `other` or `core` |
| Filter `hejmicroblog_meta_description` | Generated meta description for SEOPress (`$description`, `$post`) |
| Filter `hejmicroblog_meta_description_length` | Its maximum length (default 160) |
| Filter `hejmicroblog_social_image_source` | Source of the social image of a micro post (`$source` `own`, `first_image`, `plugin` or `seopress`; `$post`, `$network` `og` or `twitter`, `$setting`) |
| Filter `hejmicroblog_image_socialiser_available` | Whether Image Socialiser provides social images of micro posts (`$available`) |
| Filter `hejmicroblog_image_socialiser_sync_title` | Whether the fallback title is written to the card title field of Image Socialiser (`$sync`, `$post`) |
| Filter `hejmicroblog_sitemap_query_args` | Query arguments of micro posts in the core and SEOPress sitemaps (`$args`, `$plan`) |
| Filter `hejmicroblog_bricks_format_attributes` | `false` stops `format-<slug>` and `data-micro-format` on Bricks loop roots and Post Content (`$enabled`, `$post`, `$element`) |
| Filter `hejmicroblog_location_ui` | `false` hides the location panel of the editor (`$show`, `$post`) |
| Filter `hejmicroblog_location_address` | Address written by "Use location from photo or video" (`$address`, `$place`, `$post`, `$attachment_id`) |
| Filter `hejmicroblog_location_from_image` | Values written by "Use location from photo or video" (`$values` with `latitude`, `longitude`, `address`, `public`; `$post`, `$attachment_id`, `$gps`); `false` writes nothing, a `WP_Error` is returned to the editor |
| Action `hejmicroblog_location_from_image_saved` | After "Use location from photo or video" wrote the fields (`$post`, `$attachment_id`, `$values`) |
| Filter `hejmicroblog_activitypub_support` | `true` adds ActivityPub support to micro posts regardless of the ActivityPub settings (default `false`) |
| Filter `hejmicroblog_activitypub_location` | `Place` sent to the Fediverse (`$place` or `null`, `$post`) |
| Filter `hejmicroblog_activitypub_dedupe_images` | `false` keeps attached images in the federated text (`$dedupe`, `$post`) |
| `hejmicroblog_is_federation_held( $post )` | Whether federation of a micro post is held back because of location data |
| Filter `hejmicroblog_hold_federation` | Change that decision (`$held`, `$post`) |
| Filter `hejmicroblog_alt_filename_patterns` | Regular expressions (without delimiters, matched against the normalized alternative text) that look like file names |
| `hejmicroblog_get_comments_url( $post )`, `hejmicroblog_get_comments_label( $post )` | Comments link and label, as the Bricks tags |
| Filter `hejmicroblog_comments_label` | Change the label (`$label`, `$count`, `$post`) |
| Filter `hejmicroblog_template_reactions` | `false` leaves the Fediverse reactions out of the single template |
| Filter `hejmicroblog_archive_title` | Title of the micro post archives (`$title`, `$format`; `''` on the archive of all micro posts) |

Post meta `_hejmicroblog_show_exif`: `''` (default of the site), `show` or `hide`; `_hejmicroblog_robots`: `''` (default of the format), `index` or `noindex`. Both in the REST API for users who can edit the post, as the Geodata fields `geo_*` (context `edit`).

#### Location data: REST API and WP-CLI

REST (cookie authentication with the REST nonce, `edit_post` for every image; the image endpoints never contain coordinates, place names only for the selection of "Use location from photo or video"):

- `GET /wp-json/hej-microblog/v1/images?ids=1,2,3`: status of several images (with `has_coordinates` and `place_label`)
- `GET /wp-json/hej-microblog/v1/images/<id>`: status of one image
- `POST /wp-json/hej-microblog/v1/images/<id>/strip`: remove the location data again
- `POST /wp-json/hej-microblog/v1/posts/<id>/location-from-image` with `attachment_id`: copy the location of an image used in the micro post into its Geodata fields (`edit_post` for the post and the image; `404` for other post types, `400` if the image is not in the post or has no location, `409` while the location panel is hidden with `hejmicroblog_location_ui`, e.g. because HEJ Location manages the location); the response returns the written values to the editor

WP-CLI (on multisite with `--url=<site>`); coordinates and place names only with `--show-coordinates`:

```sh
wp hej-microblog gps status <attachment-id> [--show-coordinates]  # status, every file and whether it still contains location data
wp hej-microblog gps strip <attachment-id>... | --all-micro         # remove again (--all-micro: all images and videos of micro posts)
wp hej-microblog gps inspect <file> [--show-coordinates]          # EXIF/XMP/IPTC location data of any file, e.g. a test image
```

#### Dependencies

None. The cleaner is part of the plugin (`src/Gps/`, plain PHP 8.3, GPL-2.0-or-later). [PEL](https://github.com/pel/pel) was considered: it is archived (last release 0.9.12 from 2022) and rewrites the whole EXIF block, which breaks offsets inside maker notes and embedded images of phone photos. The in-place approach avoids both.

Optional PHP extensions: exif (WordPress reads camera data of JPEG itself), Imagick with HEIC support (server-side HEIC conversion), GD (fallback editor, decode check).

#### Settings extensions

The settings page is built with the Settings API, in tabs. Each tab has its own page slug (`hej-microblog-<tab>`) and its own option group (`hejmicroblog_settings_<tab>`): saving a tab only stores the settings registered on its group, so settings of the other tabs are never reset. The action `hejmicroblog_settings_sections` fires on `admin_init` once per available tab (`general`, `search`, `fediverse` only with ActivityPub, `advanced`) with the tab, its page slug and its option group. Register your setting on the group of the tab it is shown on:

```php
add_action( 'hejmicroblog_settings_sections', function ( $tab, $page, $group ) {
	if ( 'general' !== $tab ) {
		return;
	}
	register_setting( $group, 'my_micro_option', array( 'type' => 'boolean', 'sanitize_callback' => 'rest_sanitize_boolean' ) );
	add_settings_section( 'my_micro_section', __( 'My section', 'my-plugin' ), '__return_null', $page );
	add_settings_field( 'my_micro_option', __( 'My option', 'my-plugin' ), 'my_micro_render_option', $page, 'my_micro_section' );
}, 30, 3 );
```

The plugin adds its own sections the same way. Sections appear in the order of the callbacks: General 5 (Microblog base), 10 (Display), 20 (Feeds); Search engines 10; Fediverse 10; Advanced 10 (Uninstall, followed by the system status outside the form). Until 1.0.0-beta.1 the action fired once with `$page` and `$group` for a single group `hejmicroblog_settings`, which no longer exists.

#### Editor extensions

The editor script (handle `hejmicroblog-editor`, plain JavaScript without a build step) provides a slot at the end of the sidebar panel "Microblog":

```js
const { SidebarFill } = window.hejmicroblog.editor;

wp.plugins.registerPlugin( 'my-micro-addon', {
	render: () =>
		wp.element.createElement( SidebarFill, null, ( { postId, format } ) =>
			wp.element.createElement( 'p', null, format )
		),
} );
```

The plugin itself uses the slot for the location, the list of images with their location data status and the notices on alternative text and the Fediverse. Enqueue such a script on `enqueue_block_editor_assets` with the dependency `hejmicroblog-editor`. `window.hejmicroblog.editor` also exposes `templates`, `formats` (slug, label, icon) and `insertTemplate( format )`.

Asset URLs come from `plugins_url()`. Script translations are JSON files in `languages/` (`wp i18n make-json`, see "Development").

Prefixes: functions, hooks and options `hejmicroblog_`, post type `hejmicroblog`, post meta `_hejmicroblog_`, constants `HEJMICROBLOG_`, namespace `HejChris\HejMicroblog` (PSR-4 in `src/`), blocks and REST routes `hej-microblog/…`, WP-CLI `wp hej-microblog`. Older names are listed in [CHANGELOG.md](CHANGELOG.md).

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).

The format icons in `assets/icons/formats/` and the arrows of the gallery slider are from [Tabler Icons](https://tabler.io/icons) (MIT License), see [NOTICE.txt](assets/icons/NOTICE.txt). The admin menu icon is the plugin's own (GPL-2.0-or-later), drawn after the plugin icon.
