#!/usr/bin/env bash
# Checks that every place that names the plugin version agrees with a tag.
#
# Usage: bin/check-version.sh <version>   (e.g. 1.0.0 or 1.0.0-beta.2; a leading "v" is ignored)
#
# Compared: the plugin header, HEJ_MICROBLOG_VERSION, "Stable tag" in
# readme.txt, package.json and both fields of package-lock.json. The release
# workflow stops on any difference, so a tag never ships a mixed version.
set -euo pipefail

cd "$(dirname "$0")/.."

expected="${1:-}"
expected="${expected#v}"

if [[ ! "$expected" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z]+(\.[0-9A-Za-z]+)*)?$ ]]; then
	echo "Usage: $0 <major.minor.patch[-suffix]>" >&2
	exit 2
fi

header=$(sed -n 's/^ \* Version: *\([^ ]*\).*/\1/p' hej-microblog.php | head -n 1)
constant=$(sed -n "s/^define( 'HEJ_MICROBLOG_VERSION', '\([^']*\)' );/\1/p" hej-microblog.php | head -n 1)
stable=$(sed -n 's/^Stable tag: *\([^ ]*\).*/\1/p' readme.txt | head -n 1 | tr -d '\r')
package=$(node -p "require('./package.json').version")
lock=$(node -p "require('./package-lock.json').version")
lock_root=$(node -p "require('./package-lock.json').packages[''].version")

status=0
for pair in \
	"Plugin header:$header" \
	"HEJ_MICROBLOG_VERSION:$constant" \
	"readme.txt Stable tag:$stable" \
	"package.json:$package" \
	"package-lock.json:$lock" \
	"package-lock.json packages[\"\"]:$lock_root"; do
	name="${pair%%:*}"
	value="${pair#*:}"
	if [[ "$value" == "$expected" ]]; then
		echo "ok    $name: $value"
	else
		echo "error $name: '$value', expected '$expected'" >&2
		status=1
	fi
done

exit "$status"
