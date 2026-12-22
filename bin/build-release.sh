#!/usr/bin/env bash
# Builds the release folder dist/hej-microblog/ and the ZIP from it.
#
# Usage: bin/build-release.sh [--dir-only]
#
# The one rule for what ships is .distignore (also what goes to SVN trunk/).
# There is no build step: the scripts in assets/js/ ship as they are. The same
# script runs locally (composer release) and in CI, so Plugin Check and the
# GitHub release see the same files.
#
# Before copying, the translations are checked (bin/check-translations.php): every
# languages/*.po needs its .mo, and every script referenced in a .po the JSON file WordPress loads
# for it (<domain>-<locale>-<md5 of the path relative to the plugin>.json), and both must hold
# exactly what wp i18n make-mo / make-json would build from the current .po; a JSON file that no
# script needs stops the build too. Needs PHP (PHP=… picks the binary).
set -euo pipefail

cd "$(dirname "$0")/.."

slug="hej-microblog"
dist="dist"
target="$dist/$slug"
max_bytes=$((10 * 1024 * 1024))

dir_only=0
if [[ "${1:-}" == "--dir-only" ]]; then
	dir_only=1
fi

"${PHP:-php}" bin/check-translations.php

version=$(sed -n 's/^ \* Version: *\([^ ]*\).*/\1/p' "$slug.php" | head -n 1)

rm -rf "$target" "$dist/$slug-$version.zip"
mkdir -p "$target"

rsync -a --delete --exclude-from=.distignore ./ "$target/"

echo "Release folder: $target ($(find "$target" -type f | wc -l | tr -d ' ') files)"

if [[ "$dir_only" -eq 1 ]]; then
	exit 0
fi

zip_path="$dist/$slug-$version.zip"
( cd "$dist" && zip -qr -X "$slug-$version.zip" "$slug" )

size=$(wc -c < "$zip_path" | tr -d ' ')
if (( size >= max_bytes )); then
	echo "$zip_path is $size bytes, the limit is $max_bytes." >&2
	exit 1
fi

echo "ZIP: $zip_path ($size bytes)"
