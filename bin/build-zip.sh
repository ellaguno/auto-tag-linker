#!/usr/bin/env bash
# Build dist/auto-tag-linker-<version>.zip with production files only.
set -euo pipefail
cd "$(dirname "$0")/.."
SLUG=auto-tag-linker
MAIN=auto-tag-linker.php
VERSION=$(grep -m1 -E '^\s*\*\s*Version:' "$MAIN" | awk '{print $NF}')
CONST=$(grep -oP "define\( 'AUTO_TAG_LINKER_VERSION', '\K[0-9.]+" "$MAIN")
STABLE=$(grep -m1 -E '^Stable tag:' readme.txt | awk '{print $NF}')
if [ "$VERSION" != "$STABLE" ] || [ "$VERSION" != "$CONST" ]; then
  echo "Version mismatch: header $VERSION, constant $CONST, readme Stable tag $STABLE" >&2
  exit 1
fi
BUILD=$(mktemp -d); trap 'rm -rf "$BUILD"' EXIT
mkdir -p "$BUILD/$SLUG" dist
cp -r "$MAIN" uninstall.php readme.txt languages "$BUILD/$SLUG/"
find "$BUILD/$SLUG" -name '.*' -exec rm -rf {} +
chmod -R u=rwX,go=rX "$BUILD/$SLUG"
rm -f "dist/$SLUG-$VERSION.zip"
(cd "$BUILD" && zip -qr9 - "$SLUG") > "dist/$SLUG-$VERSION.zip"
echo "dist/$SLUG-$VERSION.zip ($(du -h "dist/$SLUG-$VERSION.zip" | cut -f1))"
