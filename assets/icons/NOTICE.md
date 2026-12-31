# Icons

## Format icons (`formats/`)

The SVG files in `formats/` are icons from [Tabler Icons](https://tabler.io/icons) 3.57.0 (outline style, `https://github.com/tabler/tabler-icons`), licensed under the MIT License, see [formats/LICENSE](formats/LICENSE). The files are unchanged, only renamed after the post format.

| File | Tabler icon |
| --- | --- |
| `standard.svg` | `article` (posts without format, admin list) |
| `status.svg` | `message-circle` |
| `image.svg` | `photo` |
| `gallery.svg` | `library-photo` |
| `link.svg` | `link` |
| `quote.svg` | `quote` |
| `video.svg` | `video` |
| `audio.svg` | `music` |
| `aside.svg` | `note` |
| `chat.svg` | `messages` |

The plugin renders them inline with `aria-hidden="true"` and `currentColor`.

## Comments link

The block `hej-microblog/comments-link` uses `comments.svg`, the icon `message` from [Tabler Icons](https://tabler.io/icons) 3.57.0 (outline style, MIT License, see [formats/LICENSE](formats/LICENSE)). The file is unchanged, only renamed. The plugin renders it inline with `aria-hidden="true"` and `currentColor`.

## Slider arrows

The previous and next buttons of the gallery slider use the icons `chevron-left` and `chevron-right` from [Tabler Icons](https://tabler.io/icons) 3.57.0 (outline style, MIT License, see [formats/LICENSE](formats/LICENSE)). They are embedded in `src/Output/GallerySlider.php` (`ICON_PREV`, `ICON_NEXT`); only the attributes changed (`width`, `height` and `class` removed, `aria-hidden` and `focusable` added; the path for the empty bounding box is left out).

## Menu icon

The admin menu icon of the post type is part of HEJ Microblog (GPL-2.0-or-later, like the plugin): the plugin icon (`.wordpress-org/icon.svg`, a circle above two lines) redrawn on a 20 × 20 grid as a single path with one `fill` and no stroke. The admin menu (`svg-painter.js`) only recolors `fill`, so the icon follows the admin color scheme in its normal, hover and current states. It is embedded in `src/PostType.php` (`MENU_ICON_SVG`) and passed to WordPress as a base64 SVG data URI.

Until 1.0.0-beta.1 the menu icon was `post` from [`@wordpress/icons`](https://github.com/WordPress/gutenberg/tree/trunk/packages/icons) (GPL-2.0-or-later); it is no longer used.
