#!/usr/bin/env bash
# Builds the two downloads of a release into dist/:
#   golbarg-<version>-xampp.zip  PrestaShop + Persian + the theme, with an installer for XAMPP
#   golbarg-<version>-theme.zip  the theme alone, for an existing PrestaShop 9.2 shop
# Runs in GitHub Actions (see .github/workflows/release.yml). Needs PHP 8.1+, Composer, Node, git, zip.
set -euo pipefail
PS_VERSION=9.2.2
REPO=$(cd "$(dirname "$0")/.." && pwd)
VERSION=$(sed -n 's/^version: *//p' "$REPO/golbarg/config/theme.yml")
WORK=$(mktemp -d)
rm -rf "$REPO/dist"; mkdir -p "$REPO/dist"

echo "==> Theme $VERSION"
mkdir "$WORK/theme"
cp -r "$REPO/golbarg/." "$WORK/theme/"
rm -rf "$WORK/theme/assets/cache"
(cd "$WORK/theme" && zip -qr "$REPO/dist/golbarg-$VERSION-theme.zip" .)

echo "==> PrestaShop $PS_VERSION, built with its own release tool"
git -c advice.detachedHead=false clone -q --depth 1 --branch "$PS_VERSION" https://github.com/PrestaShop/PrestaShop.git "$WORK/src"
mkdir -p "$WORK/src/var/logs"
php "$WORK/src/tools/build/CreateRelease.php" --version="$PS_VERSION" --no-installer --distribution=open_source --destination-dir="$WORK/release" \
  || { tail -40 "$WORK"/src/var/logs/*.log; exit 1; }
mkdir -p "$WORK/package/golbarg"
SHOP=$WORK/package/golbarg
unzip -q "$WORK/release/prestashop_$PS_VERSION.zip" -d "$SHOP"

echo "==> Persian and the theme"
(cd "$SHOP" && php "$REPO/dev/patch-rtl.php")
git clone -q --depth 1 --filter=blob:none --sparse https://github.com/PrestaShop/TranslationFiles.git "$WORK/tf"
git -C "$WORK/tf" sparse-checkout set 9/fa-IR
(cd "$WORK/tf/9" && zip -qr "$SHOP/translations/sf-fa-IR.zip" fa-IR)
touch "$SHOP/translations/fa.gzip" # tells the installer the pack is already there
cp -r "$WORK/theme" "$SHOP/themes/golbarg"

echo "==> XAMPP installer"
mkdir "$SHOP/golbarg-setup"
cp "$REPO/xampp/setup.php" "$REPO/dev/demo-flowers.php" "$SHOP/golbarg-setup/"
cp -r "$REPO/dev/demo-flowers" "$SHOP/golbarg-setup/"
rm "$SHOP/golbarg-setup/demo-flowers/logo.html"
cp "$REPO/xampp/install-xampp.bat" "$REPO/xampp/README-XAMPP.txt" "$SHOP/"
(cd "$WORK/package" && zip -qr "$REPO/dist/golbarg-$VERSION-xampp.zip" golbarg)

rm -rf "$WORK"
ls -lh "$REPO/dist"
