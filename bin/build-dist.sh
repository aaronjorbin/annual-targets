#!/usr/bin/env bash
#
# Assembles the plugin as it is distributed: everything that .distignore does not list.
#
# Usage: bin/build-dist.sh [<version>]
#
# The plugin is assembled in dist/annual-targets and zipped as dist/annual-targets.zip.
# When a version is given, such as the tag of a release, it must be the version of the plugin.

set -euo pipefail

cd "$(dirname "$0")/.."

SLUG=annual-targets

if [ $# -gt 0 ]; then
	expected="${1#v}"
	header="$(sed -n 's/^ \* Version: *//p' "$SLUG.php")"
	constant="$(sed -n "s/^const VERSION *= *'\(.*\)';$/\1/p" "$SLUG.php")"
	stable="$(sed -n 's/^Stable tag: *//p' readme.txt)"

	if [ "$header" != "$expected" ] || [ "$constant" != "$expected" ] || [ "$stable" != "$expected" ]; then
		echo "Version $expected was requested, but the plugin header says \"$header\", VERSION is \"$constant\" and the stable tag of readme.txt is \"$stable\"." >&2
		exit 1
	fi
fi

rm -rf "dist/$SLUG" "dist/$SLUG.zip"
mkdir -p "dist/$SLUG"
rsync -a --exclude-from=.distignore --exclude=.DS_Store ./ "dist/$SLUG/"

( cd dist && zip -q -r -X "$SLUG.zip" "$SLUG" )

echo "Built dist/$SLUG.zip:"
unzip -Z1 "dist/$SLUG.zip"
