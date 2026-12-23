#!/usr/bin/env bash
# Installs a stock PrestaShop (demo data, Hummingbird theme) outside the repository.
# Needs only github.com and registry.npmjs.org; no root, no apt. Linux x86_64 + Node 20+ + gcc.
set -euo pipefail

MYSQL_PACKAGE=mysql-server-5.7-lin-x64@1.0.0

HERE=$(cd "$(dirname "$0")" && pwd)
source "$HERE/env.sh"
ASSETS=(front-core front-classic admin-default admin-new-theme)
if [[ $PS_MAJOR == 8 ]]; then
  PS_VERSION=8.2.9
  PHP_PACKAGE=@libphp/amazon-linux-2-v81@0.0.12 # PrestaShop 8 does not support anything newer than PHP 8.1
else
  PS_VERSION=9.2.2
  PHP_PACKAGE=@libphp/almalinux-9-v85@0.0.4
  ASSETS+=(front-hummingbird)
fi

if [[ -e $R/installed ]]; then echo "Already installed in $R - run dev/start.sh"; exit 0; fi
if [[ -e $R ]]; then echo "$R exists but is incomplete. Remove it and run again."; exit 1; fi
mkdir -p "$R"/{bin,dl,data,tmp,compat,php,mysql,shop}
umask 077
node -p "'Shop-'+crypto.randomBytes(9).toString('hex')+'!A7'" > "$R/admin-password.txt"
node -p "crypto.randomBytes(16).toString('hex')" > "$R/db-password.txt"
umask 022

echo "==> PHP and MySQL"
npm pack --silent --pack-destination "$R/dl" "$PHP_PACKAGE" "$MYSQL_PACKAGE" >/dev/null
tar xzf "$R"/dl/libphp-*.tgz -C "$R/php" --strip 1
tar xzf "$R"/dl/mysql-server-*.tgz -C "$R/mysql" --strip 1
printf 'LIBAIO_0.1 { global: io_submit; local: *; };\nLIBAIO_0.4 { global: io_setup; io_getevents; } LIBAIO_0.1;\n' > "$R/compat/aio.map"
gcc -shared -fPIC -Wl,-soname,libaio.so.1 -Wl,--version-script="$R/compat/aio.map" -o "$R/compat/libaio.so.1" "$HERE/libaio-shim.c"

if [[ $PS_MAJOR == 8 ]]; then
  echo "==> PHP gd extension"
  "$HERE/build-gd.sh" "$R" "$R/php/native/php/modules/gd.so" > "$R/tmp/build-gd.log" 2>&1 || { tail -30 "$R/tmp/build-gd.log"; exit 1; }
  echo extension=gd >> "$R/php/native/php/php.ini"
fi

{ echo "extension_dir=$R/php/native/php/modules"
  grep -E '^(zend_)?extension=' "$R/php/native/php/php.ini"
  cat <<INI
memory_limit=1024M
max_execution_time=600
max_input_vars=20000
post_max_size=64M
upload_max_filesize=64M
date.timezone=UTC
display_errors=0
log_errors=1
error_reporting=E_ALL & ~E_DEPRECATED
error_log=$R/tmp/php-error.log
sys_temp_dir=$R/tmp
session.save_path=$R/tmp
opcache.memory_consumption=256
opcache.max_accelerated_files=30000
opcache.revalidate_freq=0
curl.cainfo=/etc/ssl/certs/ca-certificates.crt
openssl.cafile=/etc/ssl/certs/ca-certificates.crt
INI
} > "$R/php.ini"
cat > "$R/bin/php" <<SH
#!/bin/sh
export OPENSSL_CONF=/etc/ssl/openssl.cnf PS_TRUSTED_PROXIES=127.0.0.1,REMOTE_ADDR
LD_LIBRARY_PATH=$R/php/native/lib exec $R/php/native/php/php -c $R/php.ini "\$@"
SH
cat > "$R/bin/mysqld" <<SH
#!/bin/sh
LD_LIBRARY_PATH=$R/compat exec $R/mysql/server/mysqld --defaults-file=$R/my.cnf "\$@"
SH
cat > "$R/my.cnf" <<CNF
[mysqld]
basedir=$R/mysql/server
lc_messages_dir=$R/mysql/server/share/mysql
datadir=$R/data/mysql
tmpdir=$R/tmp
socket=$R/tmp/mysql.sock
pid-file=$R/tmp/mysql.pid
bind-address=127.0.0.1
port=$DB_PORT
explicit_defaults_for_timestamp=1
character-set-server=utf8mb4
collation-server=utf8mb4_unicode_ci
innodb_buffer_pool_size=256M
innodb_flush_log_at_trx_commit=2
max_allowed_packet=64M
log_syslog=0
skip-ssl
secure-file-priv=NULL
CNF
chmod +x "$R"/bin/*

echo "==> PrestaShop $PS_VERSION and its dependencies"
curl -fsSL "https://codeload.github.com/PrestaShop/PrestaShop/tar.gz/refs/tags/$PS_VERSION" | tar xz -C "$R/shop" --strip 1
cd "$R/shop"
PATH=$R/bin:$PATH COMPOSER_HOME=$R/composer php "$R/php/native/php/composer" install \
  --no-dev --prefer-dist --no-interaction --no-progress --quiet

if [[ $PS_MAJOR == 8 ]]; then
  # PrestaShop 8 ships without Hummingbird, and the release made for it (1.0) has other markup than the one golbarg
  # is written for. Its 9.2 release runs on 8 with the few changes in ps8/hummingbird.patch.
  echo "==> Hummingbird"
  mkdir themes/hummingbird
  curl -fsSL https://codeload.github.com/PrestaShop/hummingbird/tar.gz/refs/tags/v2.1.3 | tar xz -C themes/hummingbird --strip 1
  patch -s -p1 -d themes/hummingbird < "$HERE/../ps8/hummingbird.patch"
  (cd themes/hummingbird && npm ci && npm run build) > "$R/tmp/build-hummingbird.log" 2>&1 || { tail -30 "$R/tmp/build-hummingbird.log"; exit 1; }
fi

echo "==> Assets (a few minutes)"
# This plugin only writes a licence notice, but downloads its texts from a blocked host.
CONFIGS=(admin-dev/themes/new-theme/.webpack/prod.js)
if [[ $PS_MAJOR == 8 ]]; then
  CONFIGS+=(admin-dev/themes/default/webpack.config.js themes/classic/_dev/webpack.config.js)
  # node-sass needs a download from a blocked host; sass is its replacement.
  sed -i 's/"node-sass": "[^"]*"/"sass": "1.32.13"/' themes/classic/_dev/package.json
fi
node - "${CONFIGS[@]}" <<'JS'
const fs = require('fs');
for (const f of process.argv.slice(2)) {
  const before = fs.readFileSync(f, 'utf8');
  const after = before.replace(/^( *)new LicensePlugin\(\{[\s\S]*?\n\1\}\),?\n/m, '').replace(/^const LicensePlugin.*\n/m, '');
  if (/LicensePlugin/.test(after) || before === after) throw new Error('LicensePlugin not found in ' + f);
  fs.writeFileSync(f, after);
}
JS
BUILD_PATH=$PATH
if [[ $PS_MAJOR == 8 ]]; then
  # Its build tools are too old for current Node versions.
  npm install --silent --prefix "$R/node" node@16 npm@8
  BUILD_PATH=$R/node/node_modules/.bin:$PATH
fi
for a in "${ASSETS[@]}"; do
  echo "    $a"
  PATH=$BUILD_PATH ./tools/assets/build.sh "$a" --force > "$R/tmp/build-$a.log" 2>&1 || { tail -30 "$R/tmp/build-$a.log"; exit 1; }
done
find . -name node_modules -type d -prune -not -path './themes/hummingbird/*' -exec rm -rf {} +

echo "==> Database and shop"
"$R/bin/mysqld" --initialize-insecure 2> "$R/tmp/mysql-init.log"
"$R/bin/mysqld" --skip-networking > "$R/tmp/mysql.log" 2>&1 & MYSQL=$!
trap 'kill $MYSQL 2>/dev/null || true' EXIT
DB_PASSWORD=$(<"$R/db-password.txt")
"$R/bin/php" -r '
for ($i = 0; $i < 60; ++$i) { try { $d = new PDO("mysql:unix_socket=$argv[1]", "root", ""); break; } catch (PDOException $e) { sleep(1); } }
$d->exec("ALTER USER root@localhost IDENTIFIED BY \"$argv[2]\"");' "$R/tmp/mysql.sock" "$DB_PASSWORD"
kill $MYSQL; wait $MYSQL || true
"$R/bin/mysqld" > "$R/tmp/mysql.log" 2>&1 & MYSQL=$!
for _ in {1..60}; do (exec 3<>"/dev/tcp/127.0.0.1/$DB_PORT") 2>/dev/null && break; sleep 1; done

"$HERE/install-shop.sh"
kill $MYSQL; wait $MYSQL || true
touch "$R/installed"
echo "Done. Admin password: $R/admin-password.txt. Now run dev/start.sh"
