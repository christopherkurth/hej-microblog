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
# Before copying, the translations are checked: every languages/*.po needs its
# .mo, and every script referenced in a .po needs the JSON file WordPress
# loads for it (<domain>-<locale>-<md5 of the path relative to the plugin>.json).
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

md5_of() {
	if command -v md5sum > /dev/null; then
		printf '%s' "$1" | md5sum | cut -d ' ' -f 1
	else
		printf '%s' "$1" | md5 -q
	fi
}

status=0
shopt -s nullglob
for po in languages/"$slug"-*.po; do
	base="${po%.po}"
	if [[ ! -f "$base.mo" ]]; then
		echo "$base.mo is missing: run wp i18n make-mo languages." >&2
		status=1
	fi
	# Scripts with strings in this .po (references like "#: assets/js/editor.js:12").
	for script in $(grep -o 'assets/js/[A-Za-z0-9_./-]*\.js' "$po" | sort -u); do
		json="$base-$(md5_of "$script").json"
		if [[ ! -f "$script" ]]; then
			echo "$po references $script, which does not exist: update the .pot and .po." >&2
			status=1
		elif [[ ! -f "$json" ]]; then
			echo "$json ($script) is missing: run wp i18n make-json languages." >&2
			status=1
		fi
	done
done
for json in languages/"$slug"-*-*.json; do
	source=$(sed -n 's/.*"source":"\([^"]*\)".*/\1/p' "$json" | sed 's#\\/#/#g')
	if [[ -z "$source" || ! -f "$source" ]]; then
		echo "$json belongs to no script ('$source'): remove it and run wp i18n make-json languages." >&2
		status=1
	fi
done
if [[ "$status" -ne 0 ]]; then
	exit "$status"
fi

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
