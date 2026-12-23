#!/usr/bin/env bash
# Builds one download of a release into dist/:
#   build-release.sh 9      golbarg-<version>-prestashop9-xampp.zip  PrestaShop 9.2 + Persian + the theme, for XAMPP
#   build-release.sh 8      golbarg-<version>-prestashop8-xampp.zip  the same with PrestaShop 8.2
#   build-release.sh theme  golbarg-<version>-theme.zip              the theme alone, for an existing 9.2 shop
# Runs in GitHub Actions (see .github/workflows/release.yml). Needs Composer, Node 20+, git, zip, and PHP 8.2
# for version 9 or PHP 8.1 for version 8.
set -euo pipefail
TARGET=${1:?8, 9 or theme}
REPO=$(cd "$(dirname "$0")/.." && pwd)
VERSION=$(sed -n 's/^version: *//p' "$REPO/golbarg/config/theme.yml")
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
mkdir -p "$REPO/dist"

mkdir "$WORK/theme"
cp -r "$REPO/golbarg/." "$WORK/theme/"
rm -rf "$WORK/theme/assets/cache"

case $TARGET in
  theme)
    rm -f "$REPO/dist/golbarg-$VERSION-theme.zip"
    (cd "$WORK/theme" && zip -qr "$REPO/dist/golbarg-$VERSION-theme.zip" .)
    exit ;;
  9) PS_VERSION=9.2.2; NAME=golbarg; PHP_VERSIONS="'8.1', '8.5'"; OPTIONS=(--distribution=open_source) ;;
  8) PS_VERSION=8.2.9; NAME=golbarg8; PHP_VERSIONS="'8.1', '8.2'"; OPTIONS=() ;;
  *) echo "Unknown target $TARGET" >&2; exit 1 ;;
esac

echo "==> PrestaShop $PS_VERSION, built with its own release tool"
git -c advice.detachedHead=false clone -q --depth 1 --branch "$PS_VERSION" https://github.com/PrestaShop/PrestaShop.git "$WORK/src"
mkdir -p "$WORK/src/var/logs"
BUILD_PATH=$PATH
if [[ $TARGET == 8 ]]; then
  # Its build tools are too old for current Node versions.
  npm install --silent --prefix "$WORK/node" node@16 npm@8
  BUILD_PATH=$WORK/node/node_modules/.bin:$PATH
  # node-sass is abandoned; sass is its replacement.
  sed -i 's/"node-sass": "[^"]*"/"sass": "1.32.13"/' "$WORK/src/themes/classic/_dev/package.json"
fi
PATH=$BUILD_PATH php "$WORK/src/tools/build/CreateRelease.php" --version="$PS_VERSION" --no-installer "${OPTIONS[@]}" --destination-dir="$WORK/release" \
  || { tail -40 "$WORK"/src/var/logs/*.log; exit 1; }
SHOP=$WORK/package/$NAME
mkdir -p "$SHOP"
unzip -q "$WORK/release/prestashop_$PS_VERSION.zip" -d "$SHOP"

if [[ $TARGET == 8 ]]; then
  # Version 8 ships without the parent theme of golbarg; see ps8/hummingbird.patch.
  echo "==> Hummingbird"
  H=$SHOP/themes/hummingbird
  mkdir "$H"
  curl -fsSL https://codeload.github.com/PrestaShop/hummingbird/tar.gz/refs/tags/v2.1.3 | tar xz -C "$H" --strip 1
  patch -s -p1 -d "$H" < "$REPO/ps8/hummingbird.patch"
  (cd "$H" && npm ci --silent && npm run build) > "$WORK/hummingbird.log" 2>&1 || { tail -30 "$WORK/hummingbird.log"; exit 1; }
  # Keep what a shop needs.
  find "$H" -mindepth 1 -maxdepth 1 ! -name assets ! -name config ! -name modules ! -name plugins ! -name templates \
    ! -name LICENSE.md ! -name preview.png -exec rm -rf {} +
fi

echo "==> Persian and the theme"
(cd "$SHOP" && php "$REPO/dev/patch-rtl.php")
git clone -q --depth 1 --filter=blob:none --sparse https://github.com/PrestaShop/TranslationFiles.git "$WORK/tf"
git -C "$WORK/tf" sparse-checkout set "$TARGET/fa-IR"
(cd "$WORK/tf/$TARGET" && zip -qr "$SHOP/translations/sf-fa-IR.zip" fa-IR)
touch "$SHOP/translations/fa.gzip" # tells the installer the pack is already there
cp -r "$WORK/theme" "$SHOP/themes/golbarg"

echo "==> Installer"
php "$REPO/installer/patch-installer.php" "$SHOP" "$NAME"
mkdir "$SHOP/golbarg-setup"
cp "$REPO/installer/finish.php" "$REPO/xampp/prepare.php" "$REPO/dev/demo-flowers.php" "$SHOP/golbarg-setup/"
echo "<?php return [$PHP_VERSIONS]; // oldest and newest PHP" > "$SHOP/golbarg-setup/php-versions.php"
cp -r "$REPO/dev/demo-flowers" "$SHOP/golbarg-setup/"
rm "$SHOP/golbarg-setup/demo-flowers/logo.html"
cp "$REPO/xampp/install-xampp.bat" "$SHOP/"
sed "s/@NAME@/$NAME/g; s/@PRESTASHOP@/$PS_VERSION/g" "$REPO/xampp/README-XAMPP.txt" > "$SHOP/README-XAMPP.txt"
ZIP=$REPO/dist/golbarg-$VERSION-prestashop$TARGET-xampp.zip
rm -f "$ZIP"
(cd "$WORK/package" && zip -qr "$ZIP" "$NAME")
ls -lh "$REPO/dist"
