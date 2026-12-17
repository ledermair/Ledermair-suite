#!/bin/sh
# Erzeugt ein installierbares ZIP: ./werkzeuge/zip-bauen.sh ledermair-suite-core
set -e
cd "$(dirname "$0")/.."
ORDNER="$1"
VERSION=$(grep -m1 "^ \* Version:" "$ORDNER/$ORDNER.php" | sed 's/.*Version: *//' | tr -d '[:space:]')
mkdir -p dist
rm -f "dist/$ORDNER-$VERSION.zip"
zip -rq "dist/$ORDNER-$VERSION.zip" "$ORDNER" -x "*.DS_Store" "*/.git*"
echo "dist/$ORDNER-$VERSION.zip"
