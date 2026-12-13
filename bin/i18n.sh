#!/bin/sh
# Rebuild translation files. First run updates the .pot and .po; translate the new entries, then run it again.
set -e
cd "$(dirname "$0")/.."
D=isudev-shop-stats
wp i18n make-pot . languages/$D.pot --domain=$D --exclude=vendor,node_modules,build
wp i18n update-po languages/$D.pot languages/$D-pl_PL.po
msgfmt --statistics -o /dev/null languages/$D-pl_PL.po
wp i18n make-mo languages
# WordPress looks up script translations by the built file, not by the sources.
rm -f languages/*.json
MAP=$(for f in src/*.js; do printf '"%s":"build/index.js",' "$f"; done)
printf '{%s}' "${MAP%,}" > languages/map.tmp.json
wp i18n make-json languages --no-purge --use-map=languages/map.tmp.json
rm languages/map.tmp.json
