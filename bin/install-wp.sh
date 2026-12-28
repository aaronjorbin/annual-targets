#!/usr/bin/env bash
# Downloads WordPress and its SQLite drop-in to .cache, so tests need no database server.
# Set WP_VERSION to test another release, for example WP_VERSION=6.9, or WP_VERSION=nightly for the
# latest nightly build. Defaults to the latest release.
set -euo pipefail

cd "$(dirname "$0")/.."
version="${WP_VERSION:-latest}"
dir=".cache/wordpress-$version"
[ -f "$dir/wp-content/db.php" ] && exit 0

case "$version" in
	latest) archive=latest.zip ;;
	nightly) archive=nightly-builds/wordpress-latest.zip ;;
	*) archive="wordpress-$version.zip" ;;
esac

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
curl -fsSL "https://wordpress.org/$archive" -o "$tmp/wp.zip"
curl -fsSL https://downloads.wordpress.org/plugin/sqlite-database-integration.zip -o "$tmp/sqlite.zip"
unzip -q "$tmp/wp.zip" -d "$tmp"
unzip -q "$tmp/sqlite.zip" -d "$tmp/wordpress/wp-content/plugins"

cp "$tmp/wordpress/wp-content/plugins/sqlite-database-integration/db.copy" "$tmp/wordpress/wp-content/db.php"

mkdir -p .cache
rm -rf "$dir"
mv "$tmp/wordpress" "$dir"
