#!/usr/bin/env bash
# Atemschutzüberwachung – Installation auf CasaOS (Docker)
# Aufruf: sudo bash atemschutz-casaos.sh
# Legt die App unter /DATA/AppData/atemschutz ab und startet sie als Docker-Container
# (php:8.3-apache) auf einem freien Port ab 8090. CasaOS auf Port 80 bleibt unberührt.
# Erneut ausführen = Update, die Daten bleiben.
set -euo pipefail
BASIS="${BASIS:-/DATA/AppData/atemschutz}"
ZIEL="$BASIS/html"
NAME=atemschutz
if [ "$(id -u)" -ne 0 ]; then echo "Bitte mit sudo starten: sudo bash $0"; exit 1; fi
command -v docker >/dev/null || { echo "Docker fehlt."; exit 1; }

echo "== App-Dateien nach $ZIEL =="
mkdir -p "$ZIEL/data"
TMP="$(mktemp -d)"
sed -n '/^__ARCHIV__$/,$p' "$0" | tail -n +2 | base64 -d | tar xz -C "$TMP"
cp -r "$TMP"/. "$ZIEL"/
rm -rf "$TMP"

if [ ! -f "$ZIEL/config.php" ]; then
  printf "<?php\nreturn [\n    'db' => 'sqlite',\n    'sqlite_pfad' => __DIR__ . '/data/atemschutz.sqlite',\n];\n" > "$ZIEL/config.php"
  NEU=1
else
  NEU=0
fi
chown -R root:root "$ZIEL"
chown -R 33:33 "$ZIEL/data"; chmod 750 "$ZIEL/data"
chown root:33 "$ZIEL/config.php"; chmod 640 "$ZIEL/config.php"

if docker inspect "$NAME" >/dev/null 2>&1; then
  PORT="$(docker inspect -f '{{(index (index .HostConfig.PortBindings "80/tcp") 0).HostPort}}' "$NAME")"
  docker rm -f "$NAME" >/dev/null
else
  PORT="${PORT:-8090}"
  while ss -ltnH 2>/dev/null | awk '{print $4}' | grep -qE "[:.]${PORT}\$"; do PORT=$((PORT+1)); done
fi

echo "== Container starten (Port $PORT) =="
docker pull -q php:8.3-apache >/dev/null
docker run -d --name "$NAME" --restart unless-stopped -p "$PORT:80" \
  -v "$ZIEL:/var/www/html" php:8.3-apache >/dev/null
sleep 3
STATUS="$(curl -s -o /dev/null -w '%{http_code}' -X POST -H "Content-Type: application/json" -d '{"action":"status"}' "http://127.0.0.1:$PORT/api.php" || true)"

IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
echo
echo "================ Fertig ================"
[ "$NEU" = 1 ] && echo "Installiert." || echo "Aktualisiert (Daten unverändert)."
echo "Selbsttest Schnittstelle: HTTP $STATUS (200 = OK)"
echo "Webversion:      http://${IP}:${PORT}/"
echo "In der App beim Anmelden als Adresse eintragen:"
echo "  Adresse:       http://${IP}:${PORT}/api.php"
[ "$NEU" = 1 ] && echo "Zuerst die Webversion im Browser öffnen und den ersten Administrator anlegen."
echo "========================================"
exit 0
__ARCHIV__
