# Atemschutzüberwachung

App für das Einsatztablet. Läuft ohne Netz und gleicht alles mit dem Webserver ab, sobald wieder Verbindung besteht. Auf dem Webserver läuft dieselbe App mit allen Funktionen.

## Aufbau

| Ordner | Inhalt |
|---|---|
| `www/` | Die App (eine HTML-Datei, Schrift, Capacitor-Brücke) |
| `server/` | Sync-Schnittstelle `api.php` und Beispielkonfiguration |
| `webserver/` | Fertig zum Hochladen: App + Schnittstelle (erzeugt mit `npm run web`) |
| `android/` | Android-Projekt, daraus entsteht das APK |
| `.github/workflows/release.yml` | Baut bei jeder neuen Version APK und Webserver-Paket und legt sie als GitHub-Release ab |

## 1. Webserver einrichten

Voraussetzung: Webspace mit PHP 8 und PDO (SQLite oder MySQL). Gratis-Hoster wie InfinityFree blockieren Anfragen von Apps mit einer Browser-Prüfung, dort funktioniert der Abgleich vom Tablet aus nicht.

1. Inhalt von `webserver/` in einen Ordner hochladen, z. B. `https://deine-domain.at/atemschutz/`.
2. `config.sample.php` nach `config.php` kopieren.
3. In `config.php` die Datenbank wählen:
   - `sqlite`: nichts weiter tun. Der Ordner `data/` muss für PHP beschreibbar sein.
   - `mysql`: Datenbank beim Hoster anlegen, Zugangsdaten eintragen. Die Tabellen legt die Schnittstelle selbst an.
4. `https://deine-domain.at/atemschutz/` im Browser öffnen und den ersten Administrator anlegen.

Im Internet unbedingt HTTPS verwenden, sonst gehen Passwörter im Klartext übers Netz.

## 2. Releases auf GitHub (Updates über Obtainium)

Jede neue Version wird auf GitHub als Release veröffentlicht: das APK und das Webserver-Paket. Die Tablets holen sich Updates mit der App Obtainium.

### Einmalig einrichten

1. **Repository anlegen:** Auf github.com ein neues Repository anlegen, z. B. `atemschutz`, Sichtbarkeit **Private**. Dann sehen nur du und von dir eingeladene Personen Code und Releases.
2. **Projekt hochladen:** Den Projektordner ins Repository hochladen (ohne `node_modules/` und `webserver/`), z. B. mit `git push` oder per Drag-and-drop im Browser.
3. **Signierschlüssel erstellen** (am eigenen PC, braucht Java):
   ```
   bash scripts/schluessel-erstellen.sh
   ```
   Die Datei `atemschutz-release.jks` gut aufheben. Ohne sie gibt es nie wieder Updates für bereits installierte Apps.
4. **Secrets eintragen:** Unter **Settings > Secrets and variables > Actions** die vier Werte eintragen, die das Skript ausgibt: `KEYSTORE_BASE64`, `KEYSTORE_PASSWORD`, `KEY_PASSWORD`, `KEY_ALIAS`.

### Neue Version veröffentlichen

1. Änderungen ins Repository hochladen.
2. **Actions > Neue Version veröffentlichen > Run workflow**, Versionsnummer eintragen (z. B. `1.0.1`, immer höher als die letzte), optional „Was ist neu?“.
3. Nach etwa 5 Minuten liegt unter **Releases** die Version mit `atemschutz-1.0.1.apk` und `atemschutz-webserver-1.0.1.zip`.

Alternativ startet ein Git-Tag wie `v1.0.1` dasselbe.

### Lese-Token für die Tablets (einmalig)

Weil das Repository privat ist, braucht Obtainium einen Schlüssel, der nur lesen darf:

1. github.com > Profilbild > **Settings > Developer settings > Personal access tokens > Fine-grained tokens > Generate new token**.
2. Name: `Obtainium Atemschutz`. Ablaufdatum: **No expiration** oder so lang wie möglich.
3. **Repository access: Only select repositories** und nur `atemschutz` auswählen.
4. **Permissions > Repository permissions > Contents: Read-only**. Sonst nichts.
5. **Generate token** und den Token kopieren. Er wird nur einmal angezeigt.

Mit diesem Token kann man nur dieses eine Repository lesen, nicht ändern. Wird ein Tablet verloren, den Token auf GitHub löschen und einen neuen erstellen.

### Tablets einrichten mit Obtainium

1. Obtainium installieren (von github.com/ImranR98/Obtainium oder F-Droid).
2. In Obtainium **Einstellungen > GitHub** den Token als **Personal Access Token** eintragen.
3. **App hinzufügen**, Adresse des Repositorys eintragen, z. B. `https://github.com/DEINNAME/atemschutz`, und hinzufügen.
4. Obtainium installiert die neueste Version und meldet künftig Updates.

Falls Obtainium das Repository nicht findet: Token im Format `githubname:token` eintragen.

Die Versionsnummer der installierten App steht in der App unter Einstellungen ganz unten.

### Ohne GitHub: APK am PC bauen

1. Node.js 20 und Android Studio installieren.
2. Im Projektordner: `npm install` und dann `npx cap sync android`.
3. `npx cap open android` öffnet das Projekt in Android Studio.
4. Menü **Build > Build App Bundle(s) / APK(s) > Build APK(s)**.

Ein so gebautes APK ist anders signiert als die Releases. Wer es installiert hat, muss es vor dem Umstieg auf Obtainium deinstallieren.

## 3. Auf dem Tablet installieren

1. Über Obtainium installieren (siehe oben) oder das APK aus den Releases herunterladen und öffnen.
2. Installation aus unbekannten Quellen erlauben, wenn Android fragt.
3. App öffnen, Adresse der Schnittstelle (z. B. `http://10.0.0.253:8090/api.php`) eintragen und anmelden.


## So funktioniert der Abgleich

- Jede Änderung wird sofort auf dem Gerät gespeichert. Ohne Netz zeigt die App oben „Offline · n offen“.
- Mit Netz gleicht die App alle 10 Sekunden ab, nach jeder Änderung sofort, und wenn das Netz zurückkommt.
- Mehrere Geräte können gleichzeitig am selben Einsatz arbeiten. Jedes Feld trägt einen Zeitstempel. Bei gleichzeitigen Änderungen am selben Feld gewinnt die spätere. Protokolleinträge und Druckmeldungen gehen nie verloren, weil jede ein eigener Eintrag ist.
- Die Uhren der Geräte sollten stimmen (automatische Uhrzeit am Tablet einschalten).

## Benutzerkonten

Beim ersten Aufruf legt man den ersten Administrator an. Danach meldet sich jedes Gerät mit Name und Passwort an und bleibt angemeldet, auch ohne Netz. Administratoren legen unter Einstellungen > Benutzer weitere Konten an, setzen Passwörter zurück oder löschen Konten. Jeder Protokolleintrag speichert, wer ihn gemacht hat.

## Daten und Datenschutz

Gespeichert werden Namen der Geräteträger, Drücke, Zeiten und Funksprüche. Klärt mit dem Kommando, wer ein Konto bekommt. Wird ein Tablet verloren, das Passwort des dort angemeldeten Kontos zurücksetzen oder das Konto löschen, dann ist das Tablet abgemeldet.

## Nach Änderungen an der App

```
npm run web        # webserver/ neu erzeugen und hochladen
npx cap sync android   # danach APK neu bauen
```

## Versionen von App und Webserver

App und Webserver müssen nicht gleichzeitig aktualisiert werden.

- Der Webserver meldet bei jeder Antwort seine Schnittstellen-Version (`ASU_API` in `api.php`), die App kennt ihre eigene (`API_APP` in `index.html`).
- **Neue App, alter Webserver:** Einsätze, Abgleich und Konten funktionieren. Funktionen, die der Server noch nicht kennt, schaltet die App ab oder ersetzt sie, z. B. bekommen dann alle Konten außer „Nur lesen“ den Alarm. Unter Einstellungen > Konto steht ein Hinweis, `api.php` zu aktualisieren.
- **Alte App, neuer Webserver:** funktioniert. Neue Felder ignoriert die alte App, und sie überschreibt sie beim Abgleich nicht.
- Bei Änderungen an der Schnittstelle: nur Aktionen und Felder **hinzufügen**, nie bestehende umbenennen oder entfernen, und `ASU_API` sowie `API_APP` um eins erhöhen.

## Webseite automatisch aktualisieren

Bei jeder neuen Version (Actions > „Neue Version veröffentlichen“) lädt GitHub die Webseite per FTP auf den Webspace hoch, sobald diese Secrets eingetragen sind (Settings > Secrets and variables > Actions):

| Secret | Inhalt |
|---|---|
| `FTP_SERVER` | FTP-Adresse des Hosters, z. B. `ftp.meinhoster.at` |
| `FTP_USER` | FTP-Benutzername |
| `FTP_PASSWORD` | FTP-Passwort |
| `FTP_DIR` | Ordner der App auf dem Webspace, z. B. `/as` |
| `FTP_PROTOKOLL` | optional: `sftp`, wenn der Hoster nur SFTP anbietet (sonst FTP, verschlüsselt wenn möglich) |

`config.php` und der Ordner `data/` werden nie überschrieben oder gelöscht. Ohne Secrets wird nichts hochgeladen.
