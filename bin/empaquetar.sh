#!/usr/bin/env bash
# Genera lion-systems-bank-transfers-for-spei.zip listo para subir a wordpress.org (sin pruebas ni entorno local).
set -euo pipefail
cd "$(dirname "$0")/.."
SLUG=lion-systems-bank-transfers-for-spei
TMP=$(mktemp -d)
rsync -a --exclude-from=.distignore ./ "$TMP/$SLUG/"
rm -f "$SLUG.zip"
(cd "$TMP" && zip -qr - "$SLUG") > "$SLUG.zip"
rm -rf "$TMP"
echo "Listo: $(pwd)/$SLUG.zip"
