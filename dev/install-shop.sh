#!/usr/bin/env bash
# (Re)creates the shop database with demo data. WIPES the existing shop. MySQL must be running.
# Persian/RTL by default; English: SHOP_LANG=en SHOP_COUNTRY=ie dev/install-shop.sh
set -euo pipefail
HERE=$(cd "$(dirname "$0")" && pwd)
R=${PS_ENV:-$HOME/ps-env}
PORT=${PORT:-8080}
SHOP_LANG=${SHOP_LANG:-fa}
SHOP_COUNTRY=${SHOP_COUNTRY:-ir}
SHOP_TIMEZONE=${SHOP_TIMEZONE:-Asia/Tehran}
SHOP_NAME=${SHOP_NAME:-فروشگاه من}
DB_PORT=$(sed -n 's/^port=//p' "$R/my.cnf")
cd "$R/shop"

# Debug mode makes the installer abort when the (blocked) exchange-rate server is unreachable.
sed -i "s/define('_PS_MODE_DEV_', true)/define('_PS_MODE_DEV_', false)/" config/defines.inc.php

"$R/bin/php" "$HERE/patch-rtl.php"

# Language packs normally come from a blocked server. English is bundled with PrestaShop, Persian
# comes from PrestaShop's official translation repository. An empty <iso>.gzip skips the download.
if [[ ! -e translations/sf-en-US.zip ]]; then
  rm -rf "$R/tmp/pack"; mkdir -p "$R/tmp/pack/en-US"
  for f in translations/default/*.xlf; do
    sed 's/target-language="en"/target-language="en-US"/' "$f" > "$R/tmp/pack/en-US/$(basename "$f" .xlf).en-US.xlf"
  done
  (cd "$R/tmp/pack" && zip -qr "$R/shop/translations/sf-en-US.zip" en-US)
fi
if [[ ! -e translations/sf-fa-IR.zip ]]; then
  rm -rf "$R/tmp/tf"
  git clone -q --depth 1 --filter=blob:none --sparse https://github.com/PrestaShop/TranslationFiles.git "$R/tmp/tf"
  git -C "$R/tmp/tf" sparse-checkout set 9/fa-IR
  (cd "$R/tmp/tf/9" && zip -qr "$R/shop/translations/sf-fa-IR.zip" fa-IR)
  rm -rf "$R/tmp/tf"
fi
touch translations/en.gzip translations/fa.gzip

rm -rf var/cache/* app/config/parameters.php app/config/parameters.yml "$R/tmp/cookie-jars"
PATH=$R/bin:$PATH php install-dev/index_cli.php --language="$SHOP_LANG" --country="$SHOP_COUNTRY" \
  --timezone="$SHOP_TIMEZONE" --domain="localhost:$PORT" --db_server="127.0.0.1:$DB_PORT" --db_user=root \
  --db_password="$(<"$R/db-password.txt")" --db_name=prestashop --db_create=1 --name="$SHOP_NAME" \
  --firstname=Shop --lastname=Admin --email=admin@example.com \
  --password="$(<"$R/admin-password.txt")" --rewrite=1 --fixtures=1 | tee "$R/tmp/install.log"
grep -q 'Installation successful' "$R/tmp/install.log"
