<?php
/*
 * Tests für die Schnittstelle api.php. Aufruf: php server/test_api.php
 * Startet api.php mit eigener SQLite-Datenbank in Temp-Ordnern (php -S).
 * Prüft: Neuinstallation, Update einer bestehenden Datenbank, Abgleich,
 * alarm_status und die Sperre nach Fehlversuchen.
 */
declare(strict_types=1);

$ordner = []; $server = []; $port = 0;
register_shutdown_function(function () use (&$ordner, &$server) {
    foreach ($server as $s) proc_terminate($s);
    foreach ($ordner as $d) { array_map('unlink', array_filter(glob("$d/{,data/}*", GLOB_BRACE) ?: [], 'is_file')); @rmdir("$d/data"); @rmdir($d); }
});

/** Neuer Ordner mit api.php; $vorher bekommt die PDO-Verbindung zur Datenbank, bevor der Server startet. */
function starte(?callable $vorher = null): void {
    global $ordner, $server, $port;
    $d = sys_get_temp_dir() . '/asu-test-' . bin2hex(random_bytes(4));
    mkdir("$d/data", 0750, true); $ordner[] = $d;
    copy(__DIR__ . '/api.php', "$d/api.php");
    if ($vorher) $vorher(new PDO("sqlite:$d/data/atemschutz.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]));
    $port = 8700 + random_int(0, 500);
    $server[] = proc_open(['php', '-S', "127.0.0.1:$port", '-t', $d], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    for ($k = 0; $k < 50 && !@fsockopen('127.0.0.1', $port); $k++) usleep(100000);
}
function api(array $body, string $token = ''): array {
    global $port;
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true,
        'header' => "Content-Type: application/json\r\nX-ASU-Token: $token\r\n", 'content' => json_encode($body)]]);
    $txt = @file_get_contents("http://127.0.0.1:$port/api.php", false, $ctx);
    $j = json_decode((string)$txt, true) ?: [];
    $j['_status'] = (int)substr($http_response_header[0] ?? 'HTTP/1.1 0', 9, 3);
    return $j;
}
function pruefe(bool $ok, string $was): void { echo ($ok ? 'ok   ' : 'FEHL ') . $was . "\n"; if (!$ok) exit(1); }
function dok(string $c, string $i, array $d, int $ts): array { return ['c' => $c, 'i' => $i, 'd' => $d, 'f' => array_fill_keys(array_keys($d), $ts)]; }
function einsatz(string $i, array $d, int $ts): array { return dok('einsatz', $i, $d, $ts); }
function sync(string $tok, array $push = [], int $since = 0): array { return api(['action' => 'sync', 'since' => $since, 'push' => $push], $tok); }
function feld(array $antwort, string $c, string $i, string $f) {
    foreach ($antwort['docs'] ?? [] as $x) if ($x['c'] === $c && $x['i'] === $i) return $x['d'][$f] ?? null;
    return null;
}

/* ---------- Update: Datenbank im Stand vor der Fehlversuch-Sperre ---------- */
starte(function (PDO $db) {
    $db->exec('CREATE TABLE asu_docs (c TEXT NOT NULL, i TEXT NOT NULL, data TEXT NOT NULL, seq INTEGER NOT NULL, PRIMARY KEY (c, i))');
    $db->exec('CREATE TABLE asu_counter (id INTEGER PRIMARY KEY, v INTEGER NOT NULL)');
    $db->exec('INSERT INTO asu_counter (id, v) VALUES (1, 0)');
    $db->exec('CREATE TABLE asu_users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, name_lc TEXT NOT NULL UNIQUE, pass TEXT NOT NULL, role TEXT NOT NULL, created INTEGER NOT NULL, invite_hash VARCHAR(255) NULL, invite_expires BIGINT NULL, alarm INTEGER NOT NULL DEFAULT 0)');
    $db->exec('CREATE TABLE asu_tokens (token TEXT PRIMARY KEY, user_id INTEGER NOT NULL, created INTEGER NOT NULL, last_used INTEGER NOT NULL)');
    $db->prepare("INSERT INTO asu_users (name, name_lc, pass, role, created, alarm) VALUES ('Alt', 'alt', ?, 'admin', 0, 1)")->execute([password_hash('geheim123', PASSWORD_DEFAULT)]);
});
$alt = api(['action' => 'login', 'name' => 'Alt', 'password' => 'geheim123']);
pruefe($alt['_status'] === 200 && !empty($alt['token']), 'Update: Anmeldung mit bestehender Datenbank klappt');
pruefe(sync($alt['token'])['_status'] === 200, 'Update: Abgleich klappt');

/* ---------- Neuinstallation ---------- */
starte();
$admin = api(['action' => 'setup', 'name' => 'Admin', 'password' => 'geheim123']);
pruefe(!empty($admin['token']), 'Neu: Administrator angelegt');
$tok = $admin['token'];

/* ---------- Abgleich: je Feld gewinnt der neuere Zeitstempel ---------- */
sync($tok, [dok('person', 'p1', ['name' => 'Anna', 'status' => 'ok'], 100)]);
sync($tok, [dok('person', 'p1', ['status' => 'alt'], 50)]);
pruefe(feld(sync($tok), 'person', 'p1', 'status') === 'ok', 'Abgleich: älterer Wert überschreibt nicht');
sync($tok, [dok('person', 'p1', ['status' => 'gleich'], 100)]);
pruefe(feld(sync($tok), 'person', 'p1', 'status') === 'ok', 'Abgleich: gleich alter Wert überschreibt nicht');
sync($tok, [dok('person', 'p1', ['status' => 'neu'], 200)]);
$s = sync($tok);
pruefe(feld($s, 'person', 'p1', 'status') === 'neu' && feld($s, 'person', 'p1', 'name') === 'Anna', 'Abgleich: neuerer Wert gewinnt, andere Felder bleiben');
sync($tok, [dok('person', 'p1', ['name' => 'X'], 300), dok('kaputt', 'k1', ['a' => 1], 300)]);
$s = sync($tok);
pruefe(feld($s, 'person', 'p1', 'name') === 'X' && feld($s, 'kaputt', 'k1', 'a') === null, 'Abgleich: unbekannte Sammlung wird ignoriert');

$code = api(['action' => 'users_add', 'name' => 'Leser', 'role' => 'read'], $tok)['code'];
$leser = api(['action' => 'register', 'name' => 'Leser', 'code' => $code, 'password' => 'geheim123'])['token'];
pruefe(api(['action' => 'users_add', 'name' => 'leser', 'role' => 'read'], $tok)['_status'] === 409, 'Konten: doppelter Name (andere Schreibweise) gibt 409');
pruefe(api(['action' => 'setup', 'name' => 'Zweiter', 'password' => 'geheim123'])['_status'] === 403, 'Einrichtung: zweiter Administrator wird abgelehnt');
sync($leser, [dok('person', 'p1', ['status' => 'vom Leser'], 999)]);
pruefe(feld(sync($tok), 'person', 'p1', 'status') === 'neu', 'Abgleich: Nur-Lesen-Konto ändert nichts');

$viele = []; for ($k = 0; $k < 501; $k++) $viele[] = dok('log', "l$k", ['msg' => "Eintrag $k"], 1);
$seq0 = sync($tok)['seq'];
$s1 = sync($tok, $viele, $seq0);
$s2 = sync($tok, [], $s1['seq']);
pruefe($s1['more'] === true && count($s1['docs']) === 500 && $s2['more'] === false && count($s2['docs']) === 1, 'Abgleich: Blättern liefert alle 501 Einträge');

/* ---------- alarm_status ---------- */
pruefe(api(['action' => 'alarm_status'], $tok)['alarm'] === null, 'Alarm: ohne Einsatz kein Alarm');
sync($tok, [
    einsatz('alt', ['name' => 'Alt', 'alarmT' => 1000, 'alarmText' => 'A', 'closed' => true], 1),
    einsatz('offen', ['name' => 'Offen', 'alarmT' => 2000, 'alarmText' => 'B', 'alarmBy' => 'Admin', 'alarmEnde' => 0], 1),
    einsatz('weg', ['name' => 'Weg', 'alarmT' => 3000, 'alarmText' => 'C', 'del' => true], 1),
    einsatz('ruhig', ['name' => 'Ruhig', 'start' => 5], 1),
]);
$a = api(['action' => 'alarm_status'], $tok);
pruefe($a['empfang'] === true, 'Alarm: Administrator bekommt den Alarm');
pruefe(($a['alarm']['t'] ?? null) == 2000 && $a['alarm']['text'] === 'B' && $a['alarm']['by'] === 'Admin', 'Alarm: offener Alarm gefunden, abgeschlossene und gelöschte übersprungen');
sync($tok, [einsatz('ruhig', ['alarmT' => 4000, 'alarmText' => 'D'], 2)]);
pruefe((api(['action' => 'alarm_status'], $tok)['alarm']['t'] ?? null) == 4000, 'Alarm: bei zwei offenen gewinnt der neuere');
sync($tok, [einsatz('ruhig', ['alarmEnde' => 9], 3), einsatz('offen', ['alarmEnde' => 9], 3)]);
pruefe(api(['action' => 'alarm_status'], $tok)['alarm'] === null, 'Alarm: nach „Alarm beenden“ kein Alarm mehr');
sync($tok, [einsatz('offen', ['alarmT' => 5000, 'alarmEnde' => 0], 4)]);
$code = api(['action' => 'users_add', 'name' => 'Ohne Alarm', 'role' => 'user'], $tok)['code'];
$ohne = api(['action' => 'register', 'name' => 'Ohne Alarm', 'code' => $code, 'password' => 'geheim123'])['token'];
$a = api(['action' => 'alarm_status'], $ohne);
pruefe($a['empfang'] === false && $a['alarm'] === null, 'Alarm: Konto ohne Alarm-Haken bekommt keinen');
pruefe((api(['action' => 'alarm_status'])['error'] ?? '') === 'auth', 'Alarm: ohne Anmeldung abgelehnt');

/* ---------- Sperre nach Fehlversuchen ---------- */
for ($k = 0; $k < 5; $k++) $f = api(['action' => 'login', 'name' => 'Admin', 'password' => 'falsch!!']);
pruefe($f['_status'] === 401, 'Sperre: 5 Fehlversuche sind noch normale Fehler');
$f = api(['action' => 'login', 'name' => 'Admin', 'password' => 'geheim123']);
pruefe($f['_status'] === 429, 'Sperre: danach auch mit richtigem Passwort gesperrt');
pruefe(api(['action' => 'alarm_status'], $tok)['_status'] === 200, 'Sperre: angemeldete Geräte arbeiten weiter');
$ok = api(['action' => 'login', 'name' => 'Ohne Alarm', 'password' => 'geheim123']);
pruefe($ok['_status'] === 200, 'Sperre: andere Konten sind nicht betroffen');
for ($k = 0; $k < 4; $k++) api(['action' => 'login', 'name' => 'Ohne Alarm', 'password' => 'falsch!!']);
api(['action' => 'login', 'name' => 'Ohne Alarm', 'password' => 'geheim123']);
for ($k = 0; $k < 4; $k++) $f = api(['action' => 'login', 'name' => 'Ohne Alarm', 'password' => 'falsch!!']);
pruefe($f['_status'] === 401, 'Sperre: richtige Anmeldung setzt den Zähler zurück');
for ($k = 0; $k < 6; $k++) api(['action' => 'login', 'name' => 'Leser', 'password' => 'falsch!!']);
$liste = api(['action' => 'users_list'], $tok)['users'];
$leserId = array_values(array_filter($liste, fn($u) => $u['name'] === 'Leser'))[0]['id'];
$code = api(['action' => 'users_invite', 'id' => $leserId], $tok)['code'];
$r = api(['action' => 'register', 'name' => 'Leser', 'code' => $code, 'password' => 'geheim123']);
pruefe($r['_status'] === 200, 'Sperre: neuer Einladungscode hebt die Sperre auf');

echo "Alle Tests bestanden.\n";
