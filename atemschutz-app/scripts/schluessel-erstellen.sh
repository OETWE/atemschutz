#!/usr/bin/env bash
# Erstellt den Signierschlüssel für die Releases. NUR EINMAL ausführen und die Datei gut aufheben:
# Geht der Schlüssel verloren, können installierte Apps keine Updates mehr bekommen.
set -euo pipefail
command -v keytool >/dev/null || { echo "keytool fehlt (gehört zu Java/JDK)."; exit 1; }
DATEI="${1:-atemschutz-release.jks}"
[ -e "$DATEI" ] && { echo "$DATEI gibt es schon. Nicht überschreiben!"; exit 1; }
PW="$(head -c 24 /dev/urandom | base64 | tr -d '/+=' | cut -c1-24)"
keytool -genkeypair -v -keystore "$DATEI" -alias atemschutz -keyalg RSA -keysize 4096 -validity 36500 \
  -storepass "$PW" -keypass "$PW" -dname "CN=Atemschutzueberwachung, O=Feuerwehr, C=AT" >/dev/null 2>&1
base64 -w0 "$DATEI" > "$DATEI.base64.txt"
cat <<TXT

Schlüssel erstellt: $DATEI  (sicher aufheben, z. B. im Passwort-Manager oder auf einem Stick)

Auf GitHub unter Settings > Secrets and variables > Actions > New repository secret anlegen:

  KEYSTORE_BASE64    Inhalt der Datei $DATEI.base64.txt
  KEYSTORE_PASSWORD  $PW
  KEY_PASSWORD       $PW
  KEY_ALIAS          atemschutz

Danach $DATEI.base64.txt löschen.
TXT
