#!/usr/bin/env bash
# Render tests of HEJ Microblog with WordPress (composer test:playground).
#
# Runs tests/wordpress/render-test.php and media-test.php (uploads of videos and motion photos)
# with WP-CLI in a throwaway WordPress Playground
# (@wp-playground/cli run-blueprint, SQLite), like composer screenshots. No local WordPress
# install, site or database is touched; render-test.php refuses to run anywhere else.
#
#   tests/wordpress/run.sh                      every pass
#   HEJ_TESTS_ONLY=core tests/wordpress/run.sh  only some passes (comma-separated)
#
# Passes (one fresh site each, gone when the pass ends):
#   core          HEJ Microblog alone, English, Twenty Twenty-Five (blueprint-core.json)
#   integrations  with SEOPress and ActivityPub from WordPress.org, German site language
#                 (blueprint-integrations.json); needs a connection to download them
#
# HEJ Microblog comes from the release folder (bin/build-release.sh --dir-only), so the tests see
# what ships. tests/wordpress/guard.php blocks mail and outgoing HTTP inside the sites.
# Logs: tests/output/wordpress/<pass>.log and <pass>-media.log. Test files are built at runtime
# from tests/fixtures (mounted as /fixtures). Random values come from one seed, printed at the
# start; HEJ_TESTS_SEED=<n> repeats a run.
#
# Manual only: the checks for Bricks (commercial theme) and the real Image Socialiser (not on
# WordPress.org) are skipped here, because a blueprint cannot install them; Image Socialiser is
# partly simulated. See the header of render-test.php.

set -euo pipefail

DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$DIR/../.." && pwd)"
OUT="$ROOT/tests/output/wordpress"
CLI="$ROOT/node_modules/.bin/wp-playground-cli"
PASSES="${HEJ_TESTS_ONLY:-core,integrations}"

[ -x "$CLI" ] || { echo "Run npm ci first." >&2; exit 1; }

# Temporary site folders of the Playground CLI (one per run, removed when it ends).
playground_sites() {
	find "${TMPDIR:-/tmp}" -maxdepth 1 -name 'node-playground-cli-site-*' 2> /dev/null | sort
}

echo "== Release folder"
(cd "$ROOT" && bin/build-release.sh --dir-only)

mkdir -p "$OUT"
failed=0

SEED="${HEJ_TESTS_SEED:-$(( (RANDOM << 15 | RANDOM) + 1 ))}"
echo "$SEED" > "$OUT/seed"
echo "== Seed $SEED (HEJ_TESTS_SEED=$SEED repeats this run)"

IFS=',' read -r -a passes <<< "$PASSES"
for pass in "${passes[@]}"; do
	blueprint="$DIR/blueprint-$pass.json"
	[ -f "$blueprint" ] || { echo "Unknown pass: $pass" >&2; exit 1; }

	echo "== Pass $pass"
	rm -f "$OUT/$pass.log" "$OUT/$pass-media.log" "$OUT/$pass.playground.log"
	playground_sites > "$OUT/sites-before.txt"

	status=0
	(cd "$ROOT" && "$CLI" run-blueprint \
		--php=8.3 --wp=latest \
		--blueprint="$blueprint" \
		--mount="$ROOT/dist/hej-microblog:/wordpress/wp-content/plugins/hej-microblog" \
		--mount="$DIR:/tests" \
		--mount="$ROOT/tests/fixtures:/fixtures" \
		--mount="$OUT:/output") > "$OUT/$pass.playground.log" 2>&1 || status=$?

	for log in "$OUT/$pass.log" "$OUT/$pass-media.log"; do
		if [ -s "$log" ]; then
			cat "$log"
		fi
	done
	if [ "$status" -ne 0 ]; then
		# A failed check, a fatal error or a failed setup step: the CLI log has the details.
		tail -n 40 "$OUT/$pass.playground.log"
		echo "FAIL pass $pass (exit $status)"
		failed=1
	else
		for log in "$OUT/$pass.log" "$OUT/$pass-media.log"; do
			if ! grep -q 'Success: All [0-9]* checks passed' "$log" 2> /dev/null; then
				echo "FAIL pass $pass: no result in $(basename "$log")"
				failed=1
			fi
		done
	fi

	left="$(playground_sites | comm -13 "$OUT/sites-before.txt" - | head -n 1)"
	if [ -n "$left" ]; then
		echo "FAIL temporary site $left is left"
		failed=1
	fi
	rm -f "$OUT/sites-before.txt"
done

exit "$failed"
