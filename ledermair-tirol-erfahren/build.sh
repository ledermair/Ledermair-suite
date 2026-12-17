#!/bin/sh
# Baut die Plugin-Assets: assets/app.js (aus src/js/*.js) und assets/app.css (src/app.css, auf #lte-app begrenzt)
set -e
cd "$(dirname "$0")"
cat src/js/*.js > assets/app.js && echo "assets/app.js erstellt ($(wc -c < assets/app.js) Bytes)"
python3 tools/scope_css.py src/app.css assets/app.css
