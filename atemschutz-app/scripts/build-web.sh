#!/usr/bin/env sh
# Baut den Ordner webserver/ zum Hochladen auf den Webspace:
# App (www/) + Sync-Schnittstelle (server/)
set -e
cd "$(dirname "$0")/.."
mkdir -p webserver/data webserver/fonts
cp www/index.html webserver/
cp www/fonts/* webserver/fonts/
cp www/capacitor.js www/manifest.json www/sirene.wav webserver/
mkdir -p webserver/icons && cp www/icons/* webserver/icons/
cp server/api.php server/config.sample.php server/.htaccess webserver/
cp server/data/.htaccess webserver/data/
echo "Fertig: webserver/ hochladen, config.sample.php nach config.php kopieren und anpassen."
