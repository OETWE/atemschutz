# Was ist neu

## 1.1.9

**Alarm an alle**
- Neuer roter Knopf „Alarm an alle“ auf der Tafel während eines Einsatzes.
- Grund antippen (Person verletzt, Atemschutznotfall, Alle Trupps zurück, Gefahr: Einsturz oder Durchzündung) und bei Bedarf ergänzen.
- Auf allen freigeschalteten Geräten blinkt der Bildschirm rot, mit Sirene und Vibration, bis dort „Gesehen“ getippt wird.
- „Alarm beenden“ beendet den Alarm auf allen Geräten. Auslösen, Gesehen und Beenden stehen mit Uhrzeit und Namen im Protokoll.
- Unter Einstellungen > Benutzer legt der Administrator mit dem Haken „Alarm“ fest, wer den Alarm bekommt und auslösen darf. Administratoren haben ihn automatisch.

**Alarm bei gesperrtem Bildschirm (Android, ohne Google)**
- Unter Einstellungen > „Alarm bei gesperrtem Bildschirm“ die Alarm-Bereitschaft einschalten.
- Das Gerät fragt dann alle 5 Sekunden den eigenen Webserver ab, auch wenn die App geschlossen oder der Bildschirm gesperrt ist.
- Bei einem Alarm: roter Vollbild-Alarm über dem Sperrbildschirm, Sirene über den Wecker-Ton (auch bei lautlos) und Vibration, bis „Gesehen“ getippt wird.
- Startet nach dem Neustart des Geräts automatisch wieder. Mit „Probealarm“ lässt es sich testen.
- Braucht etwas mehr Akku. Oben in der Leiste steht „Alarm-Bereitschaft“.

**Feedback beim Einsatzende**
- Beim Beenden eines Einsatzes gibt es ein freies Feld für Feedback. Es steht mit Uhrzeit und Namen im Protokoll.

**Mehrere Einsätze gleichzeitig**
- Sind zwei Einsätze offen, steht das jetzt als rote Warnung auf der Tafel, mit „Anzeigen“ zum Umschalten. Das Gerät bleibt bei dem Einsatz, den es begonnen oder gewählt hat. Vorher verschwanden die Trupps des älteren Einsatzes von der Tafel.
- Ein Alarm kommt auf allen Geräten an, egal welchen Einsatz sie gerade anzeigen.

**Datensicherung und Abgleich**
- Sicherung einspielen füllt jetzt auch einen neuen, leeren Server, wenn das Gerät die Daten schon hat.
- Große Datenmengen werden in Paketen übertragen.
- Wird ein Konto auf „Nur lesen“ gestellt, bleiben noch nicht übertragene Einträge als offen sichtbar.
- Auswertung öffnet auch nach Jahren an Einsätzen schnell.

**Schnellerer Abgleich**
- Während eines Einsatzes gleicht die App alle 3 Sekunden ab statt alle 10.

**App und Webserver passen immer zusammen**
- Der Webserver meldet seine Version, die App passt sich an.
- Neue App mit älterem Webserver funktioniert. Unter Einstellungen > Konto erscheint ein Hinweis, `api.php` zu aktualisieren.
- Ältere App mit neuem Webserver funktioniert ebenfalls.

**Sicherheit und Speicher**
- Eingeschleuster Code in Trupp- oder Einsatzdaten wird nicht mehr ausgeführt, sondern nur als Text angezeigt.
- Die App speichert jetzt in der Browser-Datenbank (IndexedDB) statt im localStorage. Damit ist nach einigen Jahren Einsätzen nicht mehr bei rund 5 MB Schluss. Vorhandene Daten werden beim ersten Start automatisch übernommen.
- „Gesehen“ am Sperrbildschirm steht jetzt auch im Protokoll.
- Anmeldung und Einsatzdaten landen nicht mehr in Android-Sicherungen.
- Installer für Raspberry Pi und CasaOS: kein veralteter „Zugangscode“ mehr, der Selbsttest meldet bei Erfolg wieder 200.
- Nach 5 falschen Passwörtern (oder Einladungscodes) ist das Konto 10 Minuten gesperrt. Schon angemeldete Geräte arbeiten weiter. Ein neuer Einladungscode vom Administrator hebt die Sperre sofort auf (setzt aber das Passwort zurück und meldet die Person auf allen Geräten ab).
- Webserver stabiler, wenn viele Geräte gleichzeitig abgleichen: kein gelegentlicher „Datenbankfehler“ mehr bei SQLite, und weniger Arbeit pro Anfrage.

**Webserver:** `index.html` und `api.php` aktualisieren.

## 1.1.8
- Neuer Bereich „Auswertung“: Fristen, Füllliste je Einsatz, Jahresstatistik je Geräteträger mit Export.
- Übungsmodus: Einsätze als Übung markieren, sie werden getrennt gezählt.
- Fristen für Untersuchung und Atemschutzübung, Hinweis 30 Tage vor Ablauf.
- Datensicherung: alle Daten als Datei herunterladen und wieder einspielen.

## 1.1.6
- Status je Geräteträger: einsatzbereit, verletzt, Untersuchung fehlt. Gesperrte Geräteträger können nicht eingeteilt werden.

## 1.1.5
- Eigenes Logo als App-Symbol, im Browser und in der App.

## 1.1.4
- Rollen: Nur lesen, Atemschutzüberwachung, Administrator.

## 1.1.3
- Registrierung mit Einladungscode, Passwort legt jede Person selbst fest.
