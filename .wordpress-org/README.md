# WordPress.org assets

Source of the SVN `assets/` directory (copied by hand without this README, see "Releases" in the
main `readme.md`). Not part of the plugin ZIP (`.distignore`).

| File | Size | Use |
| --- | --- | --- |
| `icon.svg` | vector | Plugin icon |
| `icon-128x128.png`, `icon-256x256.png` | 128 × 128, 256 × 256 | Plugin icon (fallback, retina) |
| `banner-1544x500.png` | 1544 × 500 | Plugin page banner (retina) |
| `screenshot-1.png` … `screenshot-7.png` | 1280 × 960 | Screenshots, captions under "Screenshots" in `readme.txt` |

The normal-size banner `banner-772x250.png` is not there yet.

The screenshots are made by `composer screenshots` (see "Screenshots" in the main readme); do not
edit them by hand, run it again. The GitHub readme banners (`banner-light.png`, `banner-dark.png`)
live in `.github/`.

https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/
