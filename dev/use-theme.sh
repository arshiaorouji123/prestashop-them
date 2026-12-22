#!/usr/bin/env bash
# Links golbarg/ into the local shop, activates it and loads flower shop sample content.
# start.sh must be running. The link means edits in golbarg/ show up on refresh.
set -euo pipefail
HERE=$(cd "$(dirname "$0")" && pwd)
R=${PS_ENV:-$HOME/ps-env}
ln -sfn "$HERE/../golbarg" "$R/shop/themes/golbarg"
cd "$R/shop"
# Enabling it twice fails inside PrestaShop once a home page module has been disabled.
ACTIVE=$("$R/bin/php" -r 'error_reporting(0); require "config/config.inc.php"; echo Context::getContext()->shop->theme_name;')
[[ $ACTIVE == golbarg ]] || "$R/bin/php" bin/console prestashop:theme:enable golbarg
[[ ${1:-} == --no-demo ]] || SHOP_DIR="$R/shop" "$R/bin/php" "$HERE/demo-flowers.php"
rm -rf themes/*/assets/cache/*.{css,js} var/cache/*/smarty
