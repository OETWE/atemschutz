# Was ist neu

## Nächste Version

**Neu**
- Atemschutz-Leistungstest (ASLT): eigener Bereich mit Zeitnehmung für die 5 Stationen, auch für mehrere Personen gleichzeitig. Zeigt Restzeit, Erholung und Gesamtzeit (höchstens 14:30), dazu Luftverbrauch, Beurteilung und Wiederholung.
- „ASLT bis“ bei jedem Geräteträger, nach bestandenem Test automatisch ein Jahr. Erscheint bei den Fristen. Wer mehr als 3 Monate drüber ist, kann nicht eingeteilt werden.
- Beendete Einsätze und Übungen lassen sich löschen: unter Protokoll auswählen, dann „Einsatz löschen“ bzw. „Übung löschen“. Nur für Administratoren. Gilt für alle Geräte, den Server und die Statistik.

**Sicherheit im Einsatz**
- Kommt „Alarm an alle“ nicht beim Server an, steht groß „Alarm NICHT gesendet! Sofort über Funk weitergeben.“
- „Kein Kontakt“ bleibt auch nach Ablauf der Warnzeit sichtbar, „Keine Antwort“ lässt sich dann noch melden.
- Laufen zwei Einsätze gleichzeitig, bleibt jedes Gerät bei seinem und warnt vor dem anderen. Umschalten mit „Anzeigen“.
- Wird der Rettungstrupp eingesetzt, meldet die Tafel wieder „Kein Rettungstrupp gemeldet“.
- Der Warnton bleibt nach einem Neustart eingeschaltet. Ist er aus, während ein Trupp drin ist, steht ein Hinweis auf der Tafel.

**Behoben**
- Nach einem neu aufgesetzten Server mit gleicher Adresse holen die Geräte nach dem Anmelden wieder alle Daten.
- Statistik und Füllliste stimmen auch, wenn ein Einsatz mit laufendem Trupp beendet wurde.
- Neue Trupps bekommen nach dem Entfernen keinen doppelten Namen mehr.
- Ist der Speicher am Gerät voll (nur bei sehr alten Browsern ohne IndexedDB), werden die ältesten schon übertragenen Protokolle dort entfernt. Am Server und in der Datensicherung bleiben sie.
- Die Datenbank ist auch dann gesperrt, wenn `data/.htaccess` fehlt. Eingaben anderer Konten werden sicher angezeigt.

**Feedback beim Einsatzende**
- Beim Beenden eines Einsatzes gibt es ein freies Feld für Feedback. Es steht mit Uhrzeit und Namen im Protokoll.

**Datensicherung und Abgleich**
- Sicherung einspielen füllt jetzt auch einen neuen, leeren Server, wenn das Gerät die Daten schon hat.
- Große Datenmengen werden in Paketen übertragen.
- Wird ein Konto auf „Nur lesen“ gestellt, bleiben noch nicht übertragene Einträge als offen sichtbar.
- Auswertung öffnet auch nach Jahren an Einsätzen schnell.

**Sicherheit und Speicher**
- Eingeschleuster Code in Trupp- oder Einsatzdaten wird nicht mehr ausgeführt, sondern nur als Text angezeigt.
- Die App speichert jetzt in der Browser-Datenbank (IndexedDB) statt im localStorage. Damit ist nach einigen Jahren Einsätzen nicht mehr bei rund 5 MB Schluss. Vorhandene Daten werden beim ersten Start automatisch übernommen.
- „Gesehen“ am Sperrbildschirm steht jetzt auch im Protokoll.
- Anmeldung und Einsatzdaten landen nicht mehr in Android-Sicherungen.
- Installer für Raspberry Pi und CasaOS: kein veralteter „Zugangscode“ mehr, der Selbsttest meldet bei Erfolg wieder 200.
- Nach 5 falschen Passwörtern (oder Einladungscodes) ist das Konto 10 Minuten gesperrt. Schon angemeldete Geräte arbeiten weiter. Ein neuer Einladungscode vom Administrator hebt die Sperre sofort auf (setzt aber das Passwort zurück und meldet die Person auf allen Geräten ab).
- Webserver stabiler, wenn viele Geräte gleichzeitig abgleichen: kein gelegentlicher „Datenbankfehler“ mehr bei SQLite, und weniger Arbeit pro Anfrage.

**Webserver:** alle Dateien aktualisieren, auch `api.php` und `.htaccess`. Für den ASLT ist die neue `api.php` nötig.

## 1.2.0

**Tafel**
- Die Einsatzzeit zählt ab 0 hoch statt rückwärts. Bei 30 Minuten (einstellbar pro Trupp unter „Warnung nach Minuten“) ist ein roter Strich auf dem Balken.
- Ab dann wird die Karte rot und oben steht „Trupp … ist schon 30 min drinnen“. Der Trupp bleibt trotzdem im Einsatz.
- Großer roter Notfall-Knopf in der Mitte jeder Trupp-Karte.
- Bei der Druckabfrage wird nur noch der niedrigste Druck im Trupp eingetragen.
- „Zurück“ heißt jetzt „Innenangriff beendet“. Danach steht der Trupp in einer schmalen Zeile mit „Wieder entsenden“.
- Rettungstrupp: Steht er auf „bereit“, lässt er sich mit Leuten und Druck anlegen und direkt einsetzen.

- „Notfall beenden“ fragt den Restdruck ab und stellt den Trupp auf Reserve.
- Beim Vorbereiten und Wieder-Entsenden lassen sich Geräteträger mit × entfernen und austauschen.

**Funk**
- Funk-Vorlagen als Knöpfe im Funk-Fenster und im Protokoll. Eigene Vorlagen unter Einstellungen > Funk-Vorlagen.

**Sonstiges**
- Eigener Sirenenton für den Alarm.
- Die Server-Adresse bekommt `/api.php` automatisch ergänzt, wenn es fehlt.
- Der Übungs-Haken beim Einsatz ist wieder normal groß, mit klarerem Text.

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

**Schnellerer Abgleich**
- Während eines Einsatzes gleicht die App alle 3 Sekunden ab statt alle 10.

**App und Webserver passen immer zusammen**
- Der Webserver meldet seine Version, die App passt sich an.
- Neue App mit älterem Webserver funktioniert. Unter Einstellungen > Konto erscheint ein Hinweis, `api.php` zu aktualisieren.
- Ältere App mit neuem Webserver funktioniert ebenfalls.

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
