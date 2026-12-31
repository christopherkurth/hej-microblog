# HEJ Microblog

WordPress plugin for micro posts: short posts without a title, built on the core post formats, with
timestamp permalinks, post format archives and feeds, and removal of location data from their photos.
Target: release on WordPress.org. Works per site; may be network-activated on multisite.

Formerly a module of a child theme; since 1.0.0-beta.2 it is a standalone plugin and is developed only
in this repository. There is no copy bundled inside a theme any more, no double-load guard and no
Git Updater integration.

## Architecture

- Bootstrap `hej-microblog.php`: constants `HEJMICROBLOG_VERSION` (literal, checked by
  `bin/check-version.sh`), `HEJMICROBLOG_FILE`, `HEJMICROBLOG_DIR`; `includes/autoload.php`
  (PSR-4 for `HejChris\HejMicroblog\` from `src/`, no Composer at runtime), `includes/functions.php`
  (public `hejmicroblog_*()` functions), activation/deactivation (`Lifecycle`), then `Plugin::boot()`.
- `Plugin::boot()` is the one place that wires components. Every class registers its own hooks in a
  static `register()`; admin-only classes are booted inside `is_admin()`.
- Data model (stable, see "Stability" in readme.md): post type `hejmicroblog` (`PostType::NAME`),
  timestamp slugs locked after publishing (`PostSlug`, meta `_hejmicroblog_slug_locked`), post meta
  `_hejmicroblog_*` (`PostMeta`), Geodata `geo_*` (`Location\GeoMeta`, registered only if nobody else
  did), attachment meta `_hejmicroblog_gps*` (`auth_callback` always false: only the plugin itself
  writes them, with `update_post_meta()`; every other `auth_callback` checks the given user), options `hejmicroblog_*` (`Options`, per site).
- URLs: base `Options::get_slug()` (default `micro`); `Rewrite` adds `/<base>/<format>/` with feeds
  and pagination and restores `post_type=hejmicroblog` after core's `_post_format_request()`.
  `Rewrite::maybe_flush()` (init 99) regenerates the rules once whenever `<version>|<slug>` changes
  (option `hejmicroblog_rewrite_state`). Keep it: updates run no activation hook.
- Assets: `Assets::path()` / `Assets::url()` (`plugins_url()`) / `Assets::version()` (mtime).
  `assets/js/` is plain JavaScript with the WordPress globals, no build step.
- I18n: WordPress loads the bundled de_DE through the header `Domain Path` (6.8+), no
  `load_plugin_textdomain()`; `I18n::DOMAIN` is the text domain; scripts get
  `wp_set_script_translations( …, HEJMICROBLOG_DIR . '/languages' )`.
- Location data of photos and videos (`Gps\*`, `Media\AttachmentGps`): removed in place without
  re-encoding, on `add_attachment`, `wp_generate_attachment_metadata` and `save_post_hejmicroblog` (priority 5,
  before ActivityPub schedules federation). Values are stored privately in `_hejmicroblog_gps`, never
  output; only "Use location from photo" (`Location\FromImage`, REST) copies them into `geo_*`, and
  only while `Location\LocationUi::enabled()` (filter `hejmicroblog_location_ui`, one decision for
  panel and REST route).
- `src/Gps` works without WordPress. Images: `Formats\Jpeg`, `Png`, `Webp`, `Isobmff` (HEIC/AVIF).
  Videos: `Formats\Movie` (MP4/MOV/3GP, streams through a `Gps\Reader`: `FileReader` or
  `StringReader`, skips `mdat`, limits for depth, boxes and metadata size), `Formats\Boxes` (box
  parser shared with `Isobmff`), `Formats\MotionPhoto` (video inside a JPEG or HEIF). Every change
  keeps the length; a video is copied to a temporary file in the same folder, patched, verified and
  then renamed (`FileProcessor::strip_video()`). Anything that cannot be checked for sure is
  "failed" with a reason (`FileProcessor::BLOCKING`), never "clean"; before "clean", `Movie` searches every
  `udta`/`meta` for ISO 6709 text left (`residual_location`), and a Throwable inside `FileProcessor`
  becomes `unexpected_error` (never escapes, temporary file deleted). Position tracks are reported
  (`location_track`), not removed. `PostImages::ids()` stays images only (SEO, social image, camera
  data); `PostImages::media_ids()` adds videos for the GPS hooks, the federation gate and WP-CLI.
- HEJ Location (`Location\HejLocation`, 1.0.4 or later): `is_responsible()` = HEJ Location registered
  `_hejlocation_exact` for micro posts, i.e. they are enabled there. Then `LocationUi::enabled()` is
  false before its filter is asked, and nothing of this plugin writes `geo_*`. `GeoMeta` registers on
  init 30, after HEJ Location (25). `has_location()`: a post that still has its location while the
  type is not enabled gets no photo button (`FromImage` answers 409). HEJ Location knows nothing of this
  plugin's post type, so the decision is made here. Answers `hejlocation_attachment_gps` (priority 10)
  with `{ lat, lng, captured_at }` from `hejmicroblog_get_attachment_gps()`, keeps an earlier answer,
  `null` without data.
- A location goes out only through `Output\PostData::location()`: nothing while the password is
  required (before any filter), and every `geo_public` row must be `1`. ActivityPub gets none for a
  post with a password.
- Password: before it is entered, nothing of the content gets out. Direct output (camera data,
  location) checks `post_password_required()` before any filter. Everything that ends up in `<title>`,
  SEO tags, caches, generated images or the Fediverse checks the stored `post_password`, never the
  cookie: `FallbackTitle::get()` is the date, `Description::for_post()` empty, no photo of the post
  and no generated card as social image (`SeoPress::filter_image()`), the stored card title is replaced.
- Admin lists show nothing about content of others: location status only with `edit_post`, the title
  from the text only with `read_post` (with a password `edit_post`). Notices of `SystemStatus` only on
  the settings page and the screens of micro posts, nothing on activation.
- Output: `Output\RenderContext` (`single`, `list`, `feed`, `federation`; syndication contexts get
  plain markup), `Output\PostData` is the one API for blocks (`blocks/`, `Blocks\*`), Bricks
  (`Bricks\*`, loaded from `includes/bricks.php` on `after_setup_theme` only if Bricks is active)
  and themes. Block templates in `templates/` only for block themes.
- Menu icon `PostType::MENU_ICON_SVG`: the plugin icon on a 20 × 20 grid, one path with one `fill`
  and no stroke (the admin's `svg-painter.js` only recolors `fill`), see `assets/icons/NOTICE.txt`.
- Integrations, each detected at runtime and optional: SEOPress (`Seo\*`, constant
  `SEOPRESS_VERSION`), ActivityPub (`Fediverse\*`, constant `ACTIVITYPUB_PLUGIN_VERSION`; federation
  is chosen only in the ActivityPub settings), Image Socialiser (`Seo\ImageSocialiser`), Bricks.
  PHPStan knows them through the stubs in `tests/phpstan/`.
- Other SEO plugins (`Seo\Integration`): with Yoast SEO, Rank Math, All in One SEO or The SEO Framework
  (`OTHER_PLUGINS`, mode `other`) nothing is changed, only named in the settings and the editor. Slim SEO
  (`SLIM_SEO_VER`) stays in mode `core`, because it uses `wp_robots` (10, this plugin 20); never add it to
  `OTHER_PLUGINS`, micro posts set to noindex would become indexable. Only its sitemap is its own.
  The social image field needs SEOPress with "Social Networks" (`seopress_feature( 'social' )`).
- REST `hej-microblog/v1` (`Rest\GpsController`, `Rest\LocationController`; for the plugin's own editor,
  not a public API). WP-CLI `wp hej-microblog gps …`, `wp hej-microblog image-socialiser sync-titles`.
- `uninstall.php` removes all `hejmicroblog_*` options on every site; content only where the site
  enabled `hejmicroblog_delete_data_on_uninstall`.

## Rules

- No functional changes unless asked: post type, meta keys, options, public functions, REST routes
  and URLs stay as they are.
- Names since 1.0.0-rc.1, no aliases for older ones (table in CHANGELOG.md):
  - `hejmicroblog_…` for functions, hooks, options, settings groups, columns, error codes;
    `_hejmicroblog_…` for meta; `hejmicroblog` for the post type (so `save_post_hejmicroblog`) and the
    Bricks group; `{hejmicroblog_…}` for Bricks tags, `hejmicroblog_post_format` for the condition.
  - `HEJMICROBLOG_…` for constants, `HejChris\HejMicroblog\` as namespace, `hejmicroblog…` for JS
    globals, `hejmicroblog-…` for script and style handles.
  - `hej-microblog` for blocks (`hej-microblog/format`), REST `hej-microblog/v1`, `wp hej-microblog`,
    CSS classes, custom properties, element IDs and `registerPlugin()` names.
  - Not prefixed on purpose: `geo_*`, the URL base `micro`, timestamp slugs, `data-micro-format`.
  - Names of different kinds may be equal (`hejmicroblog_show_exif` is an option, a filter and a
    function): never search and replace blindly.
- Old names appear only in CHANGELOG.md, the older entries of readme.txt, `bin/migrate-prefix.php`
  and its test. Whoever renames stored data again extends the script and its test.
- PHP 8.3+, WordPress 6.8+. `declare(strict_types=1);` in every PHP file.
- PSR-4 class files in `src/` are named like the class (`SettingsPage.php`).
- Slug and text domain `hej-microblog`. Display name "HEJ Microblog".
- WPCS 3: tabs, Yoda conditions, long `array()`, full docblocks with `@since`. New or changed
  elements get `@since 1.0.0-rc.1` until the version is raised.
- No parameter types on hook callbacks (other plugins may pass anything); validate inside.
- Comment the WHY, not the WHAT.
- Strings, code, comments and docs in English. Only translation: de_DE, informal (Du-Form).
- Security: capability checks, nonces via the Settings API or REST, sanitize on input, escape late,
  database only via WordPress APIs or `$wpdb->prepare()`; phpcs ignores only per line with a reason.
  `defined( 'ABSPATH' ) || exit;` in every file. Exception: test scripts and fixtures (`tests/`,
  never shipped) may use one file-wide `// phpcs:disable` with a reason.
- License GPL-2.0-or-later. No external requests, no runtime dependencies.
- Keep personal details out of tracked files: no real place names, post IDs, local paths or
  hostnames. Local details go to `CLAUDE.local.md` (gitignored, never shipped).

## Commands

The exact WP-CLI command (PHP binary, `--url`) and which sites hold real data are in
`CLAUDE.local.md`; read it before running WP-CLI.

- `composer lint` / `composer lint:fix` — PHPCS (WPCS 3 + PHPCompatibility, PHP 8.3+)
- `composer analyse` — PHPStan level 6
- `php -l` with PHP 8.3 on every PHP file (CI does the same)
- `composer test` — tests without WordPress (`tests/standalone/`: location data removal of images
  and videos (`gps-test.php`, `video-test.php`), indexing rules; job `tests` in `lint.yml`). `composer test:playground` (`tests/wordpress/run.sh`,
  `HEJ_TESTS_ONLY=core`) — render tests with WP-CLI in throwaway Playground sites (`core`: plugin
  alone; `integrations`: SEOPress, ActivityPub, de_DE; `seo-plugins`: one process per scenario, other SEO
  plugins simulated by their constants, SEOPress real; `hej-location`: HEJ Location 1.0.4 from
  `.cache/`; `migrate`, `migrate-network`: `bin/migrate-prefix.php`), all at the same time; `render-test.php` refuses to run elsewhere,
  never point it at a real site. Plain PHP scripts with their own check functions, no framework.
  Test data is invented (coordinates drawn at runtime); keep it that way. Test files are built in PHP
  at runtime (`tests/fixtures/`, no binary files in the repository); random values come from one
  seed (printed, `HEJ_TESTS_SEED=<n>` repeats it), skipped checks are listed at the end.
  `media-test.php` uploads videos and motion photos in the Playground with the real hooks;
  `access-test.php` checks roles, XML-RPC, passwords, admin lists, notices and the German texts.
  Real sample files in `.cache/location-samples/` (gitignored) are checked only as copies outside
  the repository; never print or commit their coordinates, places or file names. Run both after
  changes to `src/`; Bricks and Image Socialiser checks only run where those plugins are active.
- `npm ci`, `npm run lint:js` (assets/js, bin/screenshots), `npm run lint:css` (assets/css). Node version in `.nvmrc`.
  Dev dependencies for the screenshots: `@playwright/test`, `@wp-playground/cli` (pinned like HEJ Location).
- Translations: `wp i18n make-pot . languages/hej-microblog.pot --exclude=vendor,node_modules,dist,tests,bin`,
  `wp i18n update-po languages/hej-microblog.pot languages/`, translate,
  `wp i18n make-mo languages`, `wp i18n make-json languages`. `.mo` and JSON are committed; the JSON
  name is the MD5 of the script path relative to the plugin (`assets/js/editor.js`).
  `php bin/check-translations.php` checks that `.mo` and script JSON match the current `.po` (as
  WP-CLI would build them: `.mo` without script-only strings, fuzzy entries included);
  `bin/build-release.sh` and the `lint` job run it, so stale translations stop a release.
- `composer screenshots` (`bin/screenshots/run.sh`, `HEJ_SHOTS_ONLY=1,4`) — WordPress.org screenshots
  into `.wordpress-org/` from a throwaway WordPress Playground (`@wp-playground/cli`, SQLite,
  `blueprint.json`, guard mu-plugin, `seed.php` refuses to run outside it); photos from
  `.cache/screenshots/photos/` or drawn by `photos.mjs`, with invented EXIF/GPS (exiftool) so the
  removal really runs and is verified. Captions in `readme.txt` under `== Screenshots ==`. Needs
  ImageMagick, pngquant, exiftool. Look at every image after a run.
- `composer release` (`bin/build-release.sh` → `dist/`), `bin/build-release.sh --dir-only`,
  `bin/check-version.sh <version>`; Plugin Check:
  `wp plugin check "$PWD/dist/hej-microblog" --slug=hej-microblog`.

- `bin/migrate-prefix.php` — moves the data of 1.0.0-beta.2 and older to the new names (readme.md,
  "Update from 1.0.0-beta.2 or older"). Dry run by default. Never start it with `run` on a site with
  real data; that is up to the user. It stops at the first database error, and running it again must
  go on from there: keep every step independent of the others.

After every change to PHP files run `composer lint` and `composer analyse`, after changes to
`assets/` the JS/CSS lint, and fix everything before reporting a task as done.

## Release rules

- `.distignore` is the one rule for what ships (`bin/build-release.sh` locally and in CI, and so
  SVN `trunk/`). New dev-only files go there. `CHANGELOG.md` does not ship: never refer to it in
  shipped files, except as a link to GitHub in `readme.txt`.
- Versions: plugin header, `HEJMICROBLOG_VERSION`, `readme.txt` Stable tag, `package.json` and both
  fields of `package-lock.json`; `bin/check-version.sh` must pass (it also compares "Requires at
  least" in header, `readme.txt` and `phpcs.xml.dist`), and `CHANGELOG.md` needs the
  section (it is the release text). `readme.txt` gets a shortened changelog entry and an upgrade notice.
- Tags are annotated, without `v`, pushed by the user. `release.yml` makes a GitHub release: a version
  with a suffix (`1.0.0-beta.2`) as pre-release, one without as normal release. No workflow deploys
  to WordPress.org; SVN is maintained by hand by the user.
- Before a release: Plugin Check on `dist/hej-microblog` without errors.
- `.wordpress-org/` (icons, banner, screenshots, its `README.md`) is the source of SVN `assets/`
  and never ships in the ZIP.

## Repository format

The repository uses the SHA-256 object format. `actions/checkout` cannot fetch from it, so the
workflows check out with plain git (`git init --object-format=sha256`, fetch,
`checkout --detach FETCH_HEAD`). Any other action that checks out the repository needs the same.

## Git

- Git is done by Chris: no commits, branches, tags or pushes. Propose commits instead.
- Commit messages in English, Conventional Commits, no Co-Authored-By trailer.
- Do not edit `vendor/` or `node_modules/`. Do not add dependencies without asking.
