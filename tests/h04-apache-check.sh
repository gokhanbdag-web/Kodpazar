#!/usr/bin/env bash
# Exercise the shipped .htaccess through Apache itself. Runtime remains the same
# exact-head loopback PHP server as the matrix; this is not a production deploy.
set -euo pipefail
cert=$1
key=$2
root=$(pwd -P)
if ! command -v apache2 >/dev/null; then
  test -s /etc/apt/sources.list.d/ubuntu.sources
  options=(-o Dir::Etc::sourcelist=/etc/apt/sources.list.d/ubuntu.sources -o Dir::Etc::sourceparts=- -o Acquire::Retries=3)
  sudo apt-get "${options[@]}" -o APT::Update::Error-Mode=any update
  sudo apt-get "${options[@]}" install -y --no-install-recommends apache2-bin media-types
fi
tmp=$(mktemp -d)
mkdir -p "$tmp/logs"
trap 'if test -n "${httpd:-}"; then kill "$httpd" 2>/dev/null || true; fi; cat "$tmp/error.log" 2>/dev/null || true; rm -rf "$tmp"' EXIT
modules=/usr/lib/apache2/modules
cat > "$tmp/httpd.conf" <<EOF
ServerRoot "$tmp"
ServerName localhost
DefaultRuntimeDir "$tmp"
PidFile "$tmp/httpd.pid"
ErrorLog "$tmp/error.log"
Listen 127.0.0.1:8144
Listen 127.0.0.1:8145
LoadModule mpm_event_module $modules/mod_mpm_event.so
LoadModule authz_core_module $modules/mod_authz_core.so
LoadModule rewrite_module $modules/mod_rewrite.so
LoadModule dir_module $modules/mod_dir.so
LoadModule mime_module $modules/mod_mime.so
LoadModule proxy_module $modules/mod_proxy.so
LoadModule proxy_http_module $modules/mod_proxy_http.so
LoadModule ssl_module $modules/mod_ssl.so
LoadModule socache_shmcb_module $modules/mod_socache_shmcb.so
LoadModule setenvif_module $modules/mod_setenvif.so
TypesConfig /etc/mime.types
DocumentRoot "$root"
<Directory "$root">
    Options FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
ProxyRequests Off
ProxyPreserveHost On
<VirtualHost 127.0.0.1:8144>
    RewriteEngine On
    RewriteCond %{THE_REQUEST} "^[A-Z]+[ ]+(/[^? ]*)(?:[?][^ ]*)?[ ]+HTTP/"
    RewriteRule ^/index[.]php$ http://127.0.0.1:8141%1 [P,L,NE]
</VirtualHost>
<VirtualHost 127.0.0.1:8145>
    SSLEngine On
    SSLProtocol -all +TLSv1.2 +TLSv1.3
    SSLCertificateFile "$cert"
    SSLCertificateKeyFile "$key"
    RewriteEngine On
    RewriteCond %{THE_REQUEST} "^[A-Z]+[ ]+(/[^? ]*)(?:[?][^ ]*)?[ ]+HTTP/"
    RewriteRule ^/index[.]php$ http://127.0.0.1:8142%1 [P,L,NE]
</VirtualHost>
EOF
apache2 -t -f "$tmp/httpd.conf"
apache2 -DFOREGROUND -f "$tmp/httpd.conf" &
httpd=$!
for i in $(seq 1 20); do
  if curl --silent --fail http://127.0.0.1:8144/ >/dev/null && curl --silent --fail --cacert "$cert" https://127.0.0.1:8145/ >/dev/null; then break; fi
  sleep 1
done
for origin in http://127.0.0.1:8144 https://127.0.0.1:8145; do
  for route in / /login '/panel/?r=dashboard' '/index.php?r=login' '/panel/index.php?r=dashboard'; do
    curl --fail --silent --show-error --cacert "$cert" "$origin$route" > "$tmp/body"
    grep -qi '<html' "$tmp/body"
    if grep -q '^<?php' "$tmp/body"; then echo 'Unexpected PHP source' >&2; exit 1; fi
  done
  curl --fail --silent --show-error --cacert "$cert" "$origin/assets/app.css" > "$tmp/style"
  cmp assets/app.css "$tmp/style"
  # A 403 (not the PHP test router's 404) demonstrates Apache's own deny rule.
  for path in /.git/config /.github/workflows/ci.yml /app/bootstrap.php /db/core.sql /db/migrations/3.91.0-core.sql /db/migrations/3.92.0-core.sql /db/migrations/3.93.0-core.sql /db/migrations/3.94.0-core.sql /db/migrations/3.95.0-core.sql /tests/h05-target-db.php /app/Domain/HubStockProjection.php /app/Domain/HubCatalogExport.php /app/Modules/HubCatalogSnapshot.php /app/Domain/HubCatalogBulk.php /app/Views/hub_catalog_admin.php /tests/h04-browser-fixture.php /README.md /VERSION /openapi-hub-management.json /vendor/autoload.php /storage/config.json; do
    status=$(curl --silent --show-error --cacert "$cert" -o /dev/null -w '%{http_code}' "$origin$path")
    test "$status" = 403
    echo "PASS shipped .htaccess HTTP deny $origin$path ($status)"
  done
done
echo "PASS actual Apache rewrite/deny with root application HTTP and verified TLS"
