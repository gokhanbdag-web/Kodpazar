#!/bin/sh
set -eu
root=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
umask 077
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT HUP INT TERM
base=https://github.com/Shopify/product-taxonomy/releases/download/v2026-08
for name in categories attributes; do
    curl --fail --location --proto '=https' --proto-redir '=https' --retry 2 --connect-timeout 20 --max-time 300 --max-filesize 134217728 "$base/$name.tr.json.gz" --output "$tmp/$name.tr.json.gz"
done
php -d memory_limit=1536M "$root/bin/global-catalog-import.php" --apply "$tmp/categories.tr.json.gz" "$tmp/attributes.tr.json.gz"
