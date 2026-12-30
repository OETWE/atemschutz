#!/usr/bin/env bash
# Atemschutzüberwachung – Installation auf Raspberry Pi (Raspberry Pi OS / Debian)
# Aufruf: sudo bash atemschutz-install.sh
# Installiert Apache + PHP + SQLite, legt die App unter /var/www/html/atemschutz ab
# Erneut ausführen = Update, die Daten bleiben.
set -euo pipefail

ZIEL="${ZIEL:-/var/www/html/atemschutz}"
if [ "$(id -u)" -ne 0 ]; then echo "Bitte mit sudo starten: sudo bash $0"; exit 1; fi

if [ "${SKIP_APT:-0}" != "1" ]; then
  echo "== Pakete installieren (Apache, PHP, SQLite) =="
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -q
  apt-get install -y -q apache2 libapache2-mod-php php-sqlite3 php-mbstring
  # .htaccess im App-Ordner erlauben (schützt config.php und die Datenbank)
  cat > /etc/apache2/conf-available/atemschutz.conf <<CONF
<Directory ${ZIEL}>
    AllowOverride All
</Directory>
CONF
  a2enconf -q atemschutz
  systemctl enable --now apache2 >/dev/null
fi

echo "== App-Dateien nach $ZIEL kopieren =="
mkdir -p "$ZIEL/data"
TMP="$(mktemp -d)"
sed -n '/^__ARCHIV__$/,$p' "$0" | tail -n +2 | base64 -d | tar xz -C "$TMP"
cp -r "$TMP"/. "$ZIEL"/
rm -rf "$TMP"

if [ ! -f "$ZIEL/config.php" ]; then
  cat > "$ZIEL/config.php" <<CFG
<?php
return [
    'db' => 'sqlite',
    'sqlite_pfad' => __DIR__ . '/data/atemschutz.sqlite',
];
CFG
  NEU=1
else
  NEU=0
fi

WEBUSER="${WEBUSER:-www-data}"
chown -R root:root "$ZIEL"
chown -R "$WEBUSER":"$WEBUSER" "$ZIEL/data"
chmod 750 "$ZIEL/data"
chown root:"$WEBUSER" "$ZIEL/config.php"; chmod 640 "$ZIEL/config.php"

[ "${SKIP_APT:-0}" != "1" ] && systemctl reload apache2

IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
echo
echo "================ Fertig ================"
[ "$NEU" = 1 ] && echo "Installiert." || echo "Aktualisiert (Daten unverändert)."
echo "Webversion:      http://${IP:-<IP>}/atemschutz/"
echo "In der App beim Anmelden als Adresse eintragen:"
echo "  Adresse:       http://${IP:-<IP>}/atemschutz/api.php"
[ "$NEU" = 1 ] && echo "Zuerst die Webversion im Browser öffnen und den ersten Administrator anlegen."
echo "========================================"
exit 0
__ARCHIV__
