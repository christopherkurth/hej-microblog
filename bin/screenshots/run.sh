#!/usr/bin/env bash
# WordPress.org screenshots of HEJ Microblog (composer screenshots).
#
# HEJ Microblog has no database table of its own, so everything works under SQLite: the screenshots
# are taken in a throwaway WordPress Playground (@wp-playground/cli, blueprint.json) on this
# machine. No local WordPress install, site or database is touched.
#
#   bin/screenshots/run.sh            everything: photos, Playground, seed, capture, optimise, stop, proof
#   HEJ_SHOTS_ONLY=1,4 bin/screenshots/run.sh   only some screenshots
#
# Environment: HEJ_SHOTS_PORT (default 9417), HEJ_SHOTS_ONLY.
#
# Photos: JPEG files in .cache/screenshots/photos/ (gitignored) are used if there are any (copies,
# all metadata stripped). Otherwise bin/screenshots/photos.mjs draws plain landscape illustrations.
# Either way the copies get invented camera and GPS data (exiftool), so the plugin's removal of
# location data really runs on upload.
#
# The Playground: WordPress latest, English, Twenty Twenty-Five, HEJ Microblog from the release
# folder (bin/build-release.sh --dir-only), no other plugin. bin/screenshots/guard.php blocks mail
# and outgoing HTTP inside it. The site lives in a temporary folder of the CLI and is gone when the
# server stops; the proof at the end checks that.

set -euo pipefail

DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$DIR/../.." && pwd)"
PORT="${HEJ_SHOTS_PORT:-9417}"
SITE="http://127.0.0.1:$PORT/"
STATE="$ROOT/tests/output/screenshots"
RAW="$STATE/raw"
PHOTOS="$STATE/photos"
OWN_PHOTOS="$ROOT/.cache/screenshots/photos"
OUT="$ROOT/.wordpress-org"
LOG="$STATE/playground.log"
PID=""

# Names the seed uses (bin/screenshots/seed.php), with invented exposure data:
# name, f-number, exposure time, ISO, focal length, latitude, longitude.
PHOTO_DATA=(
	"lake-morning 5.6 1/250 200 23 46.551 7.982"
	"coast-cliffs 8 1/500 100 35 43.412 -8.234"
	"coast-dunes 8 1/640 100 23 43.398 -8.211"
	"coast-harbour 5.6 1/320 160 50 43.377 -8.190"
	"coast-evening 4 1/125 400 35 43.361 -8.172"
	"forest-hills 6.4 1/200 200 23 47.103 9.817"
	"valley-dusk 2.8 1/60 800 35 46.902 10.411"
	"snow-peaks 11 1/400 100 56 46.633 8.105"
)

# Temporary site folders of the Playground CLI (one per server, removed when it stops).
playground_sites() {
	find "${TMPDIR:-/tmp}" -maxdepth 1 -name 'node-playground-cli-site-*' 2> /dev/null | sort
}

# The Playground answers a first request with a redirect that sets a cookie.
get() {
	curl -sL -b "$STATE/cookies.txt" -c "$STATE/cookies.txt" "$@"
}

need() {
	command -v "$1" > /dev/null || { echo "$1 is missing: $2" >&2; exit 1; }
}

photos() {
	echo "== Photos"
	rm -rf "$PHOTOS"
	mkdir -p "$PHOTOS"

	local own=()
	if [ -d "$OWN_PHOTOS" ]; then
		while IFS= read -r -d '' file; do own+=( "$file" ); done < <(find "$OWN_PHOTOS" -maxdepth 1 -type f \( -iname '*.jpg' -o -iname '*.jpeg' \) -print0 | sort -z)
	fi

	if [ "${#own[@]}" -gt 0 ]; then
		echo "Using ${#own[@]} photo(s) from .cache/screenshots/photos/"
		local i=0 row name
		for row in "${PHOTO_DATA[@]}"; do
			name="${row%% *}"
			# Upright, at most 2400 px, every metadata field removed (the real GPS data first of all).
			magick "${own[$(( i % ${#own[@]} ))]}" -auto-orient -resize '2400x2400>' -strip -quality 88 "$PHOTOS/$name.jpg"
			i=$(( i + 1 ))
		done
	else
		echo "No photos in .cache/screenshots/photos/: drawing illustrations"
		(cd "$ROOT" && node "$DIR/photos.mjs" "$PHOTOS" > /dev/null)
	fi

	local row name f t iso fl lat lng
	for row in "${PHOTO_DATA[@]}"; do
		read -r name f t iso fl lat lng <<< "$row"
		exiftool -q -overwrite_original \
			-Make=Northlight -Model="Northlight NL-2" -LensModel="NL 18-55mm F2.8-4" \
			-FNumber="$f" -ExposureTime="$t" -ISO="$iso" -FocalLength="$fl" \
			-DateTimeOriginal="2026:09:14 07:12:00" \
			-GPSLatitude="${lat#-}" -GPSLatitudeRef="$([[ $lat == -* ]] && echo S || echo N)" \
			-GPSLongitude="${lng#-}" -GPSLongitudeRef="$([[ $lng == -* ]] && echo W || echo E)" \
			-GPSAltitude=420 -GPSAltitudeRef=0 \
			-XMP-photoshop:City="Example Town" -XMP-photoshop:Country="Example Country" \
			"$PHOTOS/$name.jpg"
		[ -n "$(exiftool -s3 -GPSLatitude "$PHOTOS/$name.jpg")" ] || { echo "No GPS data written to $name.jpg" >&2; exit 1; }
	done
}

start() {
	echo "== Release folder"
	(cd "$ROOT" && bin/build-release.sh --dir-only)

	if curl -s -o /dev/null "$SITE"; then
		echo "Port $PORT is in use. Set HEJ_SHOTS_PORT." >&2
		exit 1
	fi

	echo "== Playground"
	playground_sites > "$STATE/sites-before.txt"
	(cd "$ROOT" && exec npx @wp-playground/cli server \
		--port="$PORT" --php=8.3 --wp=latest \
		--blueprint="$DIR/blueprint.json" \
		--mount="$ROOT/dist/hej-microblog:/wordpress/wp-content/plugins/hej-microblog" \
		--mount="$DIR:/screenshots" \
		--mount="$PHOTOS:/photos") > "$LOG" 2>&1 &
	PID=$!

	local i
	for i in $(seq 1 200); do
		if grep -q 'Ready!' "$LOG"; then
			break
		fi
		if ! kill -0 "$PID" 2> /dev/null; then
			cat "$LOG" >&2
			echo "The Playground did not start." >&2
			exit 1
		fi
		sleep 1
	done
	grep -q 'Ready!' "$LOG" || { cat "$LOG" >&2; echo "The Playground did not get ready." >&2; exit 1; }

	# The seed must have made the micro posts, and the plugin must have cleaned their photos.
	local count
	count="$(get "${SITE}wp-json/wp/v2/hejmicroblog?per_page=50&_fields=id" | grep -o '"id"' | wc -l | tr -d ' ')"
	[ "$count" -gt 0 ] || { cat "$LOG" >&2; echo "The seed made no micro posts." >&2; exit 1; }
	echo "$count micro posts"
}

check_gps() {
	echo "== Location data in the uploaded photos"
	local fail=0 url file
	mkdir -p "$STATE/check"
	while IFS= read -r url; do
		file="$STATE/check/$(basename "$url")"
		get -o "$file" "$url"
		if [ -n "$(exiftool -s3 -GPSLatitude -XMP-photoshop:City "$file")" ]; then
			echo "FAIL $(basename "$url") still has location data"
			fail=1
		elif [ -z "$(exiftool -s3 -Model "$file")" ]; then
			echo "ok   $(basename "$url"): no location data (no EXIF at all)"
		else
			echo "ok   $(basename "$url"): no location data, camera data kept"
		fi
	done < <(get "${SITE}wp-json/wp/v2/media?per_page=50&_fields=source_url" | grep -o '"source_url":"[^"]*"' | sed 's/.*:"\(.*\)"/\1/; s#\\/#/#g')
	rm -rf "$STATE/check"
	return "$fail"
}

capture() {
	rm -rf "$RAW"
	echo "== Capture"
	(cd "$ROOT" && npx playwright install chromium > /dev/null)
	(cd "$ROOT" && HEJ_SHOTS_URL="$SITE" HEJ_SHOTS_USER=admin HEJ_SHOTS_PASS=password \
		HEJ_SHOTS_RAW="$RAW" HEJ_SHOTS_ONLY="${HEJ_SHOTS_ONLY:-}" node "$DIR/capture.mjs")

	echo "== Optimise"
	local file name target quality
	for file in "$RAW"/screenshot-*.png; do
		name="$(basename "$file")"
		target="$OUT/$name"
		magick "$file" -filter Lanczos -resize 1280x960 -strip "$STATE/$name"
		for quality in 80-95 65-85 50-75 35-60; do
			pngquant --force --skip-if-larger --strip --speed 1 --quality="$quality" --output "$target" "$STATE/$name" \
				|| cp "$STATE/$name" "$target"
			[ "$(stat -f%z "$target")" -lt 307200 ] && break
		done
		echo "$name $(magick identify -format '%wx%h' "$target") $(( $(stat -f%z "$target") / 1024 )) KB"
	done
}

stop() {
	[ -n "$PID" ] || return 0
	echo "== Stop"
	# npx starts the CLI as a child: stop the whole group of this server only.
	pkill -TERM -P "$PID" 2> /dev/null || true
	kill -TERM "$PID" 2> /dev/null || true
	local i
	for i in $(seq 1 20); do
		kill -0 "$PID" 2> /dev/null || break
		sleep 0.5
	done

	echo "== Proof"
	local fail=0 left
	if kill -0 "$PID" 2> /dev/null; then echo "FAIL Playground process $PID still runs"; fail=1; else echo "ok   Playground process stopped"; fi
	if curl -s -o /dev/null "$SITE"; then echo "FAIL port $PORT still answers"; fail=1; else echo "ok   port $PORT is free"; fi
	left="$(playground_sites | comm -13 "$STATE/sites-before.txt" - | head -n 1)"
	if [ -n "$left" ]; then echo "FAIL temporary site $left is left"; fail=1; else echo "ok   no temporary Playground site left"; fi
	PID=""
	rm -f "$STATE/cookies.txt"
	return "$fail"
}

need magick "brew install imagemagick"
need pngquant "brew install pngquant"
need exiftool "brew install exiftool"
[ -d "$ROOT/node_modules/@wp-playground/cli" ] || { echo "Run npm ci first." >&2; exit 1; }

mkdir -p "$STATE" "$OUT"
trap 'stop || true' EXIT
photos
start
check_gps
capture
trap - EXIT
stop
