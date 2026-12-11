#!/usr/bin/env bash
# Builds releases/biz-forms-<version>.zip for upload under Plugins > Add New > Upload Plugin.
# Only files tracked by git go in (from the working tree), under a top folder "biz-forms/".
# Dev-only files (.gitignore, .gitattributes, tools/, releases/) are left out.
#
# Usage: tools/build-zip.sh [--force]
#   --force   overwrite a zip that already exists for this version
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"

force=0
[ "${1:-}" = "--force" ] && force=1

# Version must match in the plugin header and the BIZFORMS_VERSION constant.
header_ver="$(sed -n 's/^ \* Version:[[:space:]]*\([^[:space:]]*\).*/\1/p' biz-forms.php | head -1)"
const_ver="$(sed -n "s/.*define( 'BIZFORMS_VERSION', '\([^']*\)'.*/\1/p" biz-forms.php | head -1)"
if [ -z "$header_ver" ] || [ "$header_ver" != "$const_ver" ]; then
	echo "Version mismatch in biz-forms.php: header '$header_ver' vs BIZFORMS_VERSION '$const_ver'" >&2
	exit 1
fi
version="$header_ver"

if [ -n "$(git status --porcelain)" ]; then
	echo "Warning: uncommitted changes; the zip includes them as they are on disk." >&2
fi

mkdir -p releases
zip_path="$root/releases/biz-forms-$version.zip"
if [ -e "$zip_path" ] && [ "$force" -ne 1 ]; then
	echo "$zip_path already exists. Bump the version in biz-forms.php, or pass --force." >&2
	exit 1
fi

stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
mkdir "$stage/biz-forms"

count=0
while IFS= read -r f; do
	case "$f" in
		.gitignore|.gitattributes|tools/*|releases/*) continue ;;
	esac
	mkdir -p "$stage/biz-forms/$(dirname "$f")"
	cp -p "$f" "$stage/biz-forms/$f"
	count=$((count + 1))
done < <(git ls-files)

rm -f "$zip_path"
# -X drops macOS extended attributes; no __MACOSX or .DS_Store entries.
(cd "$stage" && zip -qrX "$zip_path" biz-forms)

size_kb=$(( $(stat -f%z "$zip_path" 2>/dev/null || stat -c%s "$zip_path") / 1024 ))
echo "$zip_path  (${size_kb} KB, $count files)"
