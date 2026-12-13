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

The block `hej-micro/comments-link` uses `comments.svg`, the icon `message` from [Tabler Icons](https://tabler.io/icons) 3.57.0 (outline style, MIT License, see [formats/LICENSE](formats/LICENSE)). The file is unchanged, only renamed. The plugin renders it inline with `aria-hidden="true"` and `currentColor`.

## Slider arrows

The previous and next buttons of the gallery slider use the icons `chevron-left` and `chevron-right` from [Tabler Icons](https://tabler.io/icons) 3.57.0 (outline style, MIT License, see [formats/LICENSE](formats/LICENSE)). They are embedded in `src/Output/GallerySlider.php` (`ICON_PREV`, `ICON_NEXT`); only the attributes changed (`width`, `height` and `class` removed, `aria-hidden` and `focusable` added; the path for the empty bounding box is left out).

## Menu icon

The admin menu icon of the post type is the icon `post` from [`@wordpress/icons`](https://github.com/WordPress/gutenberg/tree/trunk/packages/icons) (GPL-2.0-or-later, by the contributors of the Gutenberg project), in its fill-based variant. Newer versions of the package draw `post` with strokes; the admin menu only recolors `fill`, so the fill variant is used. It is embedded in `src/PostType.php` (`MENU_ICON_SVG`) and passed to WordPress as a base64 SVG data URI, so it follows the admin color scheme.
