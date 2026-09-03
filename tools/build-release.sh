#!/usr/bin/env bash

set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
slug="lineweb-withdrawal-for-woocommerce"
release_root="$root/.release"
build_dir="$release_root/$slug"

main_version="$(sed -n 's/^ \* Version:[[:space:]]*//p' "$root/$slug.php" | head -1)"
stable_tag="$(sed -n 's/^Stable tag:[[:space:]]*//p' "$root/readme.txt" | head -1)"

if [[ "$main_version" != "$stable_tag" ]]; then
	echo "Version mismatch: plugin=$main_version readme=$stable_tag" >&2
	exit 1
fi

archive="$release_root/$slug-$main_version.zip"

rm -rf "$build_dir" "$archive"
mkdir -p "$build_dir"

rsync -a --delete --exclude-from="$root/.distignore" "$root/" "$build_dir/"

find "$build_dir" -name '.DS_Store' -delete
php "$root/tools/check-release.php" "$build_dir"

(
	cd "$release_root"
	zip -qr "$(basename "$archive")" "$slug"
)

echo "$archive"
