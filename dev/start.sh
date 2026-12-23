#!/usr/bin/env bash
# Starts MySQL and PrestaShop in the foreground. Ctrl+C stops both.
set -euo pipefail
HERE=$(cd "$(dirname "$0")" && pwd)
source "$HERE/env.sh"
[[ -e $R/installed ]] || { echo "Run dev/setup.sh first."; exit 1; }
DB_PORT=$(sed -n 's/^port=//p' "$R/my.cnf")

# PrestaShop redirects to the domain stored in its database; follow the current host.
if [[ -n ${SHOP_DOMAIN:-} ]]; then SSL=${SHOP_SSL:-0}
elif [[ -n ${E2B_SANDBOX_ID:-} ]]; then SHOP_DOMAIN=$PORT-$E2B_SANDBOX_ID.e2b.app; SSL=1
else SHOP_DOMAIN=localhost:$PORT; SSL=0; fi

"$R/bin/mysqld" > "$R/tmp/mysql.log" 2>&1 & MYSQL=$!
trap 'kill $(jobs -p) 2>/dev/null || true; wait' EXIT
trap 'exit 0' INT TERM
for _ in {1..60}; do (exec 3<>"/dev/tcp/127.0.0.1/$DB_PORT") 2>/dev/null && break; sleep 1; done
kill -0 $MYSQL 2>/dev/null || { tail "$R/tmp/mysql.log"; exit 1; }

"$R/bin/php" -r '
[, $port, $password, $domain, $ssl] = $argv;
$db = new PDO("mysql:host=127.0.0.1;port=$port;dbname=prestashop", "root", trim($password));
$db->prepare("UPDATE ps_shop_url SET domain = ?, domain_ssl = ?")->execute([$domain, $domain]);
$set = $db->prepare("UPDATE ps_configuration SET value = ? WHERE name = ?");
// The preview is an iframe on another site, so cookies need SameSite=None (HTTPS only).
foreach (["PS_SHOP_DOMAIN" => $domain, "PS_SHOP_DOMAIN_SSL" => $domain, "PS_SSL_ENABLED" => $ssl,
    "PS_SSL_ENABLED_EVERYWHERE" => $ssl, // PrestaShop 8 only
    "PS_COOKIE_SAMESITE" => $ssl ? "None" : "Lax"] as $name => $value) { $set->execute([$value, $name]); }
' "$DB_PORT" "$(<"$R/db-password.txt")" "$SHOP_DOMAIN" "$SSL"

[[ $SSL == 1 ]] && SCHEME=https || SCHEME=http
echo "Shop:  $SCHEME://$SHOP_DOMAIN/"
echo "Admin: $SCHEME://$SHOP_DOMAIN/admin-dev/  (admin@example.com, password in $R/admin-password.txt)"
PHP_CLI_SERVER_WORKERS=6 "$R/bin/php" -S "0.0.0.0:$PORT" -t "$R/shop" "$HERE/router.php" &
wait -n
