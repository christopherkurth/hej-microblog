#!/usr/bin/env bash
# Render tests of HEJ Microblog with WordPress (composer test:playground).
#
# Runs the test scripts of this folder with WP-CLI in throwaway WordPress Playground sites
# (@wp-playground/cli run-blueprint, SQLite), like composer screenshots. No local WordPress
# install, site or database is touched; the test scripts refuse to run anywhere else.
#
#   tests/wordpress/run.sh                      every pass
#   HEJ_TESTS_ONLY=core tests/wordpress/run.sh  only some passes (comma-separated)
#
# Passes (one fresh site each, side by side, gone when the pass ends):
#   core          HEJ Microblog alone, English, Twenty Twenty-Five (blueprint-core.json):
#                 render-test.php, media-test.php (uploads of videos and motion photos) and access-test.php
#                 (roles, passwords, admin lists, notices)
#   integrations  the same with SEOPress and ActivityPub from WordPress.org, German site language
#                 (blueprint-integrations.json); needs a connection to download them
#   seo-plugins   next to other SEO plugins (blueprint-seo-plugins.json, seo-plugins-test.php): one
#                 process per scenario; Yoast SEO, Rank Math, All in One SEO, The SEO Framework,
#                 Slim SEO and Image Socialiser are simulated, SEOPress comes from WordPress.org
#   hej-location  with the unchanged release ZIP of HEJ Location from GitHub, enabled for micro
#                 posts and not (blueprint-hej-location.json, location-test.php); the ZIP is kept in
#                 .cache/ and checked against a fixed SHA-256
#   migrate       bin/migrate-prefix.php with invented old data (blueprint-migrate.json,
#                 migrate-test.php): dry run, run, second run, conflicts, runs that break off
#   migrate-network  the same on a network with two sites (blueprint-migrate-network.json)
#
# HEJ Microblog comes from the release folder (bin/build-release.sh --dir-only), so the tests see
# what ships. tests/wordpress/guard.php blocks mail and outgoing HTTP inside the sites.
# Logs: tests/output/wordpress/<pass>*.log. Test files are built at runtime from tests/fixtures
# (mounted as /fixtures). Random values come from one seed, printed at the start;
# HEJ_TESTS_SEED=<n> repeats a run.
#
# Manual only: the checks for Bricks (commercial theme) and the real Image Socialiser (not on
# WordPress.org) are skipped here, because a blueprint cannot install them; Image Socialiser is
# partly simulated. See the header of render-test.php.

set -euo pipefail

DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$DIR/../.." && pwd)"
OUT="$ROOT/tests/output/wordpress"
CACHE="$ROOT/.cache"
CLI="$ROOT/node_modules/.bin/wp-playground-cli"
PASSES="${HEJ_TESTS_ONLY:-core,integrations,seo-plugins,hej-location,migrate,migrate-network}"

LOCATION_VERSION="1.0.4"
LOCATION_SHA256="f1186bbb82c5624576e1e15a6255aa681210bca99812be3c1d9a82653b612e8e"
LOCATION_URL="https://github.com/christopherkurth/hej-location/releases/download/$LOCATION_VERSION/hej-location-$LOCATION_VERSION.zip"

[ -x "$CLI" ] || { echo "Run npm ci first." >&2; exit 1; }

IFS=',' read -r -a passes <<< "$PASSES"
for pass in "${passes[@]}"; do
	[ -f "$DIR/blueprint-$pass.json" ] || { echo "Unknown pass: $pass" >&2; exit 1; }
done

# Temporary site folders of the Playground CLI (one per run, removed when it ends).
playground_sites() {
	find "${TMPDIR:-/tmp}" -maxdepth 1 -name 'node-playground-cli-site-*' 2> /dev/null | sort
}

# Logs with a result line that a pass must leave behind.
expected_logs() {
	case "$1" in
		hej-location) echo "hej-location-enabled hej-location-disabled" ;;
		migrate | migrate-network) echo "$1" ;;
		seo-plugins) sed -n 's/.*\/output\/\(seo-plugins-[a-z-]*\)\.log.*/\1/p' "$DIR/blueprint-seo-plugins.json" ;;
		*) echo "$1 $1-media $1-access" ;;
	esac
}

# The release ZIP of HEJ Location, unpacked anew on every run.
hej_location() {
	local zip="$CACHE/hej-location-$LOCATION_VERSION.zip"

	mkdir -p "$CACHE"
	if [ ! -f "$zip" ]; then
		curl -fsSL -o "$zip.part" "$LOCATION_URL"
		mv "$zip.part" "$zip"
	fi
	if ! echo "$LOCATION_SHA256  $zip" | shasum -a 256 -c - > /dev/null 2>&1; then
		echo "$zip is not the release ZIP of HEJ Location $LOCATION_VERSION (SHA-256). Delete it to download it again." >&2
		return 1
	fi
	rm -rf "$OUT/plugins/hej-location"
	mkdir -p "$OUT/plugins"
	unzip -q "$zip" -d "$OUT/plugins"
}

run_pass() {
	local pass="$1" mounts=()

	if [ "$pass" = "hej-location" ]; then
		mounts=(--mount="$OUT/plugins/hej-location:/wordpress/wp-content/plugins/hej-location")
	elif [[ "$pass" == migrate* ]]; then
		mounts=(--mount="$ROOT/bin:/bin-src")
	fi

	cd "$ROOT" && "$CLI" run-blueprint \
		--php=8.3 --wp=latest \
		--blueprint="$DIR/blueprint-$pass.json" \
		--mount="$ROOT/dist/hej-microblog:/wordpress/wp-content/plugins/hej-microblog" \
		--mount="$DIR:/tests" \
		--mount="$ROOT/tests/fixtures:/fixtures" \
		--mount="$OUT:/output" \
		${mounts[@]+"${mounts[@]}"} > "$OUT/$pass.playground.log" 2>&1
}

echo "== Release folder"
(cd "$ROOT" && bin/build-release.sh --dir-only)

mkdir -p "$OUT"
case ",$PASSES," in
	*,hej-location,*) hej_location ;;
esac
failed=0

SEED="${HEJ_TESTS_SEED:-$(( (RANDOM << 15 | RANDOM) + 1 ))}"
echo "$SEED" > "$OUT/seed"
echo "== Seed $SEED (HEJ_TESTS_SEED=$SEED repeats this run)"

playground_sites > "$OUT/sites-before.txt"

# Side by side: every pass has its own site and its own logs.
pids=()
for pass in "${passes[@]}"; do
	rm -f "$OUT/$pass.playground.log"
	for log in $(expected_logs "$pass"); do
		rm -f "$OUT/$log.log"
	done
	run_pass "$pass" &
	pids+=("$!")
done

for index in "${!passes[@]}"; do
	pass="${passes[$index]}"
	status=0
	wait "${pids[$index]}" || status=$?

	echo "== Pass $pass"
	for log in $(expected_logs "$pass"); do
		if [ -s "$OUT/$log.log" ]; then
			cat "$OUT/$log.log"
		fi
	done
	if [ "$status" -ne 0 ]; then
		# A failed check, a fatal error or a failed setup step: the CLI log has the details.
		tail -n 40 "$OUT/$pass.playground.log"
		echo "FAIL pass $pass (exit $status)"
		failed=1
	else
		for log in $(expected_logs "$pass"); do
			if ! grep -Eq 'Success:[^ ]* All [0-9]+ checks passed' "$OUT/$log.log" 2> /dev/null; then
				echo "FAIL pass $pass: no result in $log.log"
				failed=1
			fi
		done
	fi
done

left="$(playground_sites | comm -13 "$OUT/sites-before.txt" - | head -n 1)"
if [ -n "$left" ]; then
	echo "FAIL temporary site $left is left"
	failed=1
fi
rm -f "$OUT/sites-before.txt"

exit "$failed"
