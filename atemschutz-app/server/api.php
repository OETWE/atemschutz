<?php
/*
 * Atemschutzüberwachung – Schnittstelle mit Benutzerkonten
 *
 * POST JSON { "action": "...", ... }, angemeldet über Kopfzeile X-ASU-Token.
 * Aktionen: status, setup, login, register, logout, users_list, users_add, users_invite, users_del, users_pw, sync
 * sync: { since, push: [ {c, i, d, f} ] } – jedes Feld trägt einen Zeitstempel,
 * der neuere gewinnt. Antwort: alle Dokumente, die sich seit "since" geändert haben.
 */

declare(strict_types=1);

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-ASU-Token');
header('Access-Control-Max-Age: 86400');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

// Version der Schnittstelle. Erhöhen, wenn neue Aktionen oder Felder dazukommen.
// Die App vergleicht sie mit ihrer eigenen und passt sich an ältere Server an.
// 1 = Konten, 2 = Rollen und Einladungscodes, 3 = Alarm-Freigabe je Konto,
// 4 = alarm_status für den Alarm im Hintergrund, 5 = Sammlung aslt
const ASU_API = 5;

function antwort(int $code, array $daten): void {
    http_response_code($code);
    $daten['api'] = ASU_API;
    echo json_encode($daten, JSON_UNESCAPED_UNICODE);
    exit;
}
function fehler(int $code, string $fehler): void { antwort($code, ['ok' => false, 'error' => $fehler]); }

$configDatei = __DIR__ . '/config.php';
$config = is_file($configDatei) ? require $configDatei : [];
if (!is_array($config)) $config = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') fehler(405, 'Nur POST');

$roh = file_get_contents('php://input');
if (strlen($roh) > 8 * 1024 * 1024) fehler(413, 'Anfrage zu groß');
$req = json_decode($roh, true);
if (!is_array($req)) fehler(400, 'Ungültiges JSON');
$action = (string)($req['action'] ?? 'sync');

try {
    $mysql = ($config['db'] ?? 'sqlite') === 'mysql';
    if ($mysql) {
        $pdo = new PDO($config['mysql_dsn'], $config['mysql_user'], $config['mysql_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } else {
        $pfad = $config['sqlite_pfad'] ?? (__DIR__ . '/data/atemschutz.sqlite');
        if (!is_dir(dirname($pfad))) mkdir(dirname($pfad), 0750, true);
        $pdo = new PDO('sqlite:' . $pfad, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }

    // Tabellen anlegen und nachrüsten, aber nur, wenn die neueste Spalte noch fehlt:
    // sonst liefe das bei jeder Anfrage (im Einsatz mehrmals pro Sekunde je Gerät).
    // Neue Spalten immer HINTEN an $spalten anhängen.
    $spalten = ['invite_hash VARCHAR(255) NULL', 'invite_expires BIGINT NULL', 'alarm INTEGER NOT NULL DEFAULT 0',
        'fails INTEGER NOT NULL DEFAULT 0', 'fail_t BIGINT NOT NULL DEFAULT 0'];
    try {
        $pdo->query('SELECT ' . strtok(end($spalten), ' ') . ' FROM asu_users LIMIT 0');
    } catch (Throwable $e) {
        if ($mysql) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS asu_docs (c VARCHAR(20) NOT NULL, i VARCHAR(100) NOT NULL, data MEDIUMTEXT NOT NULL, seq BIGINT NOT NULL, PRIMARY KEY (c, i), KEY seq_idx (seq)) DEFAULT CHARSET=utf8mb4');
            $pdo->exec('CREATE TABLE IF NOT EXISTS asu_counter (id TINYINT PRIMARY KEY, v BIGINT NOT NULL)');
            $pdo->exec('INSERT IGNORE INTO asu_counter (id, v) VALUES (1, 0)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS asu_users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(60) NOT NULL, name_lc VARCHAR(60) NOT NULL UNIQUE, pass VARCHAR(255) NOT NULL, role VARCHAR(10) NOT NULL, created BIGINT NOT NULL) DEFAULT CHARSET=utf8mb4');
            $pdo->exec('CREATE TABLE IF NOT EXISTS asu_tokens (token CHAR(64) PRIMARY KEY, user_id INT NOT NULL, created BIGINT NOT NULL, last_used BIGINT NOT NULL) DEFAULT CHARSET=utf8mb4');
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS asu_docs (c TEXT NOT NULL, i TEXT NOT NULL, data TEXT NOT NULL, seq INTEGER NOT NULL, PRIMARY KEY (c, i))');
            $pdo->exec('CREATE INDEX IF NOT EXISTS seq_idx ON asu_docs (seq)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS asu_counter (id INTEGER PRIMARY KEY, v INTEGER NOT NULL)');
            $pdo->exec('INSERT OR IGNORE INTO asu_counter (id, v) VALUES (1, 0)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS asu_users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, name_lc TEXT NOT NULL UNIQUE, pass TEXT NOT NULL, role TEXT NOT NULL, created INTEGER NOT NULL)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS asu_tokens (token TEXT PRIMARY KEY, user_id INTEGER NOT NULL, created INTEGER NOT NULL, last_used INTEGER NOT NULL)');
        }
        foreach ($spalten as $spalte) {
            try {
                $pdo->exec('ALTER TABLE asu_users ADD COLUMN ' . $spalte);
                // Neu nachgerüstet: Administratoren bekommen den Alarm von Anfang an
                if (strpos($spalte, 'alarm ') === 0) $pdo->exec("UPDATE asu_users SET alarm = 1 WHERE role = 'admin'");
            } catch (Throwable $e) { /* gibt es schon */ }
        }
    }

    $jetzt = time();
    $anzahlUser = (int)$pdo->query('SELECT COUNT(*) FROM asu_users')->fetchColumn();

    $ich = null;
    $tokenRoh = (string)($_SERVER['HTTP_X_ASU_TOKEN'] ?? '');
    if ($tokenRoh !== '') {
        $st = $pdo->prepare('SELECT u.id, u.name, u.role, u.alarm FROM asu_tokens t JOIN asu_users u ON u.id = t.user_id WHERE t.token = ?');
        $st->execute([hash('sha256', $tokenRoh)]);
        $ich = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        // SQLite: offene Abfrage hält die Lese-Sperre; schreibt diese Anfrage danach, blockieren sich
        // parallele Anfragen gegenseitig („database is locked“). Darum nach dem Lesen immer schließen.
        $st->closeCursor();
        if ($ich) {
            $ich['id'] = (int)$ich['id'];
            $pdo->prepare('UPDATE asu_tokens SET last_used = ? WHERE token = ?')->execute([$jetzt, hash('sha256', $tokenRoh)]);
        }
    }

    $neuesToken = function (int $userId) use ($pdo, $jetzt): string {
        $t = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO asu_tokens (token, user_id, created, last_used) VALUES (?, ?, ?, ?)')->execute([hash('sha256', $t), $userId, $jetzt, $jetzt]);
        return $t;
    };
    $pruefeName = function ($n): string {
        $n = trim((string)$n);
        if (mb_strlen($n) < 2 || mb_strlen($n) > 40) fehler(400, 'Der Name muss 2 bis 40 Zeichen haben.');
        return $n;
    };
    $pruefePw = function ($p): string {
        $p = (string)$p;
        if (mb_strlen($p) < 8) fehler(400, 'Das Passwort muss mindestens 8 Zeichen haben.');
        if (strlen($p) > 200) fehler(400, 'Das Passwort ist zu lang.');
        return $p;
    };
    $neuerCode = function (): string {
        $z = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $c = '';
        for ($k = 0; $k < 8; $k++) $c .= $z[random_int(0, strlen($z) - 1)];
        return substr($c, 0, 4) . '-' . substr($c, 4);
    };
    // Fehlversuche: zuerst hochzählen (atomar, auch bei vielen parallelen Anfragen), dann erst
    // Passwort oder Code prüfen. Mehr als 5 Versuche in 10 Minuten: gesperrt bis das Fenster abläuft.
    // fails zuerst setzen: MySQL wertet SET von links nach rechts aus und sieht dabei schon neue Werte.
    $versuch = function (int $id) use ($pdo, $jetzt): void {
        $pdo->prepare('UPDATE asu_users SET fails = CASE WHEN fail_t < ? THEN 1 ELSE fails + 1 END, fail_t = CASE WHEN fail_t < ? THEN ? ELSE fail_t END WHERE id = ?')
            ->execute([$jetzt - 600, $jetzt - 600, $jetzt, $id]);
        $st = $pdo->prepare('SELECT fails FROM asu_users WHERE id = ?'); $st->execute([$id]);
        if ((int)$st->fetchColumn() > 5) fehler(429, 'Zu viele Fehlversuche. Bitte in 10 Minuten noch einmal probieren.');
    };
    $codeNorm = function ($c): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$c)); };
    $nurAdmin = function () use (&$ich) { if (!$ich) fehler(401, 'auth'); if ($ich['role'] !== 'admin') fehler(403, 'Nur für Administratoren.'); };
    // Rollen: read = nur lesen, user = Atemschutzüberwachung, admin = Administrator
    $pruefeRolle = function ($r): string { $r = (string)$r; if (!in_array($r, ['read', 'user', 'admin'], true)) fehler(400, 'Unbekannte Rolle.'); return $r; };
    // alarm = bekommt den „Alarm an alle“ auf seinem Gerät
    $benutzer = function (array $u): array { return ['id' => (int)$u['id'], 'name' => $u['name'], 'role' => $u['role'], 'alarm' => !empty($u['alarm'])]; };

    switch ($action) {
        case 'status':
            antwort(200, ['ok' => true, 'hasUsers' => $anzahlUser > 0, 'user' => $ich ? $benutzer($ich) : null]);

        case 'setup':
            if ($anzahlUser > 0) fehler(403, 'Es gibt schon Konten. Bitte anmelden.');
            $name = $pruefeName($req['name'] ?? ''); $pw = $pruefePw($req['password'] ?? '');
            // Prüfung und Anlage in einem Schritt: zwei gleichzeitige Einrichtungen legen nie zwei Administratoren an.
            // „FROM (SELECT 1 …)“, weil MySQL 5.7 kein WHERE ohne FROM kennt.
            $n = $pdo->prepare('INSERT INTO asu_users (name, name_lc, pass, role, created, alarm) SELECT ?, ?, ?, ?, ?, 1 FROM (SELECT 1 AS x) AS eine WHERE NOT EXISTS (SELECT 1 FROM asu_users)');
            $n->execute([$name, mb_strtolower($name), password_hash($pw, PASSWORD_DEFAULT), 'admin', $jetzt]);
            if ($n->rowCount() === 0) fehler(403, 'Es gibt schon Konten. Bitte anmelden.');
            $id = (int)$pdo->lastInsertId();
            antwort(200, ['ok' => true, 'token' => $neuesToken($id), 'user' => ['id' => $id, 'name' => $name, 'role' => 'admin', 'alarm' => true]]);

        case 'login':
            $st = $pdo->prepare('SELECT * FROM asu_users WHERE name_lc = ?');
            $st->execute([mb_strtolower(trim((string)($req['name'] ?? '')))]);
            $u = $st->fetch(PDO::FETCH_ASSOC); $st->closeCursor();
            if ($u && $u['pass'] === '' && !empty($u['invite_hash'])) fehler(401, 'invite');
            if ($u && $u['pass'] !== '') $versuch((int)$u['id']);
            if (!$u || $u['pass'] === '' || !password_verify((string)($req['password'] ?? ''), $u['pass'])) { fehler(401, 'login'); }
            $pdo->prepare('UPDATE asu_users SET fails = 0 WHERE id = ?')->execute([(int)$u['id']]);
            antwort(200, ['ok' => true, 'token' => $neuesToken((int)$u['id']), 'user' => $benutzer($u)]);

        case 'register':
            $st = $pdo->prepare('SELECT * FROM asu_users WHERE name_lc = ?');
            $st->execute([mb_strtolower(trim((string)($req['name'] ?? '')))]);
            $u = $st->fetch(PDO::FETCH_ASSOC); $st->closeCursor();
            $code = $codeNorm($req['code'] ?? '');
            if ($u && !empty($u['invite_hash'])) $versuch((int)$u['id']);
            if (!$u || empty($u['invite_hash']) || !password_verify($code, $u['invite_hash'])) { fehler(401, 'Name oder Einladungscode falsch.'); }
            if ((int)$u['invite_expires'] < $jetzt) fehler(401, 'Der Einladungscode ist abgelaufen. Bitte beim Administrator einen neuen holen.');
            $pw = $pruefePw($req['password'] ?? '');
            $pdo->prepare('UPDATE asu_users SET pass = ?, invite_hash = NULL, invite_expires = NULL, fails = 0 WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), (int)$u['id']]);
            antwort(200, ['ok' => true, 'token' => $neuesToken((int)$u['id']), 'user' => $benutzer($u)]);

        case 'logout':
            if ($tokenRoh !== '') $pdo->prepare('DELETE FROM asu_tokens WHERE token = ?')->execute([hash('sha256', $tokenRoh)]);
            antwort(200, ['ok' => true]);

        case 'users_list':
            $nurAdmin();
            $liste = $pdo->query('SELECT id, name, role, alarm, pass, invite_hash FROM asu_users ORDER BY name_lc')->fetchAll(PDO::FETCH_ASSOC);
            antwort(200, ['ok' => true, 'users' => array_map(function ($u) use ($benutzer) {
                return $benutzer($u) + ['pending' => $u['pass'] === '' && !empty($u['invite_hash'])];
            }, $liste)]);

        case 'users_add':
            $nurAdmin();
            $name = $pruefeName($req['name'] ?? '');
            $rolle = $pruefeRolle($req['role'] ?? 'user');
            $st = $pdo->prepare('SELECT COUNT(*) FROM asu_users WHERE name_lc = ?'); $st->execute([mb_strtolower($name)]);
            $n = (int)$st->fetchColumn(); $st->closeCursor();
            if ($n > 0) fehler(409, 'Diesen Namen gibt es schon.');
            $code = $neuerCode();
            try {
                $pdo->prepare('INSERT INTO asu_users (name, name_lc, pass, role, created, invite_hash, invite_expires) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$name, mb_strtolower($name), '', $rolle, $jetzt, password_hash($codeNorm($code), PASSWORD_DEFAULT), $jetzt + 7 * 86400]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') fehler(409, 'Diesen Namen gibt es schon.'); // doppelter Name (UNIQUE)
                throw $e;
            }
            antwort(200, ['ok' => true, 'code' => $code]);

        case 'users_invite':
            // Neuer Einladungscode: altes Passwort ungültig, alle Geräte abgemeldet
            $nurAdmin();
            $id = (int)($req['id'] ?? 0);
            if ($id === $ich['id']) fehler(400, 'Das eigene Passwort bitte unter Konto ändern.');
            $code = $neuerCode();
            $pdo->prepare("UPDATE asu_users SET pass = '', invite_hash = ?, invite_expires = ?, fails = 0 WHERE id = ?")->execute([password_hash($codeNorm($code), PASSWORD_DEFAULT), $jetzt + 7 * 86400, $id]);
            $pdo->prepare('DELETE FROM asu_tokens WHERE user_id = ?')->execute([$id]);
            antwort(200, ['ok' => true, 'code' => $code]);

        case 'users_role':
            $nurAdmin();
            $id = (int)($req['id'] ?? 0);
            if ($id === $ich['id']) fehler(400, 'Die eigene Rolle kann nicht geändert werden.');
            $pdo->prepare('UPDATE asu_users SET role = ? WHERE id = ?')->execute([$pruefeRolle($req['role'] ?? ''), $id]);
            antwort(200, ['ok' => true]);

        case 'alarm_status':
            // Leichte Abfrage für den Hintergrunddienst der Android-App: gibt es einen offenen Alarm?
            if (!$ich) fehler(401, 'auth');
            $empfang = !empty($ich['alarm']);
            $alarm = null;
            if ($empfang) {
                foreach ($pdo->query("SELECT data FROM asu_docs WHERE c = 'einsatz' AND data LIKE '%\"alarmT\"%'") as $z) {
                    $d = (json_decode($z['data'], true) ?: [])['d'] ?? [];
                    if (!empty($d['del']) || !empty($d['closed']) || empty($d['alarmT']) || !empty($d['alarmEnde'])) continue;
                    if ($alarm && $alarm['t'] >= (float)$d['alarmT']) continue;
                    $alarm = ['t' => (float)$d['alarmT'], 'text' => (string)($d['alarmText'] ?? 'Alarm'), 'by' => (string)($d['alarmBy'] ?? '')];
                }
            }
            antwort(200, ['ok' => true, 'empfang' => $empfang, 'alarm' => $alarm]);

        case 'users_alarm':
            $nurAdmin();
            $pdo->prepare('UPDATE asu_users SET alarm = ? WHERE id = ?')->execute([!empty($req['alarm']) ? 1 : 0, (int)($req['id'] ?? 0)]);
            antwort(200, ['ok' => true]);

        case 'users_del':
            $nurAdmin();
            $id = (int)($req['id'] ?? 0);
            if ($id === $ich['id']) fehler(400, 'Das eigene Konto kann nicht gelöscht werden.');
            $pdo->prepare('DELETE FROM asu_tokens WHERE user_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM asu_users WHERE id = ?')->execute([$id]);
            antwort(200, ['ok' => true]);

        case 'users_pw':
            if (!$ich) fehler(401, 'auth');
            $id = $ich['id'];
            $pw = $pruefePw($req['password'] ?? '');
            $pdo->prepare('UPDATE asu_users SET pass = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
            // Andere Anmeldungen dieses Kontos beenden, die aktuelle bleibt
            $pdo->prepare('DELETE FROM asu_tokens WHERE user_id = ? AND token <> ?')->execute([$id, hash('sha256', $tokenRoh)]);
            antwort(200, ['ok' => true]);

        case 'sync':
            if (!$ich) fehler(401, 'auth');
            break;

        default:
            fehler(400, 'Unbekannte Aktion');
    }

    /* ---------- Abgleich ---------- */
    $since = max(0, (int)($req['since'] ?? 0));
    $push = is_array($req['push'] ?? null) ? $req['push'] : [];
    if ($ich['role'] === 'read') $push = []; // Nur-Lesen-Konten dürfen nichts ändern
    $erlaubt = ['einsatz', 'trupp', 'report', 'log', 'person', 'config', 'aslt'];

    if ($push) {
        if ($mysql) $pdo->beginTransaction(); else $pdo->exec('BEGIN IMMEDIATE');
        $lesen = $pdo->prepare('SELECT data FROM asu_docs WHERE c = ? AND i = ?' . ($mysql ? ' FOR UPDATE' : ''));
        $schreiben = $pdo->prepare($mysql
            ? 'INSERT INTO asu_docs (c, i, data, seq) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE data = VALUES(data), seq = VALUES(seq)'
            : 'INSERT INTO asu_docs (c, i, data, seq) VALUES (?, ?, ?, ?) ON CONFLICT (c, i) DO UPDATE SET data = excluded.data, seq = excluded.seq');
        foreach ($push as $doc) {
            $c = $doc['c'] ?? ''; $i = $doc['i'] ?? '';
            if (!in_array($c, $erlaubt, true) || !is_string($i) || $i === '' || strlen($i) > 100) continue;
            if (!is_array($doc['d'] ?? null) || !is_array($doc['f'] ?? null)) continue;
            $lesen->execute([$c, $i]);
            $alt = $lesen->fetchColumn();
            $aktuell = $alt ? json_decode($alt, true) : ['d' => [], 'f' => []];
            $geaendert = false;
            foreach ($doc['f'] as $feld => $ts) {
                if (!is_string($feld) || !is_numeric($ts)) continue;
                if (!isset($aktuell['f'][$feld]) || $ts > $aktuell['f'][$feld]) {
                    $aktuell['d'][$feld] = $doc['d'][$feld] ?? null;
                    $aktuell['f'][$feld] = $ts;
                    $geaendert = true;
                }
            }
            if (!$geaendert) continue;
            $pdo->exec('UPDATE asu_counter SET v = v + 1 WHERE id = 1');
            $seq = (int)$pdo->query('SELECT v FROM asu_counter WHERE id = 1')->fetchColumn();
            $schreiben->execute([$c, $i, json_encode($aktuell, JSON_UNESCAPED_UNICODE), $seq]);
        }
        if ($mysql) $pdo->commit(); else $pdo->exec('COMMIT');
    }

    $limit = 500;
    $abfrage = $pdo->prepare('SELECT c, i, data, seq FROM asu_docs WHERE seq > ? ORDER BY seq LIMIT ' . ($limit + 1));
    $abfrage->execute([$since]);
    $zeilen = $abfrage->fetchAll(PDO::FETCH_ASSOC);
    $mehr = count($zeilen) > $limit;
    if ($mehr) array_pop($zeilen);
    $docs = []; $neueSeq = $since;
    foreach ($zeilen as $z) {
        $data = json_decode($z['data'], true);
        $docs[] = ['c' => $z['c'], 'i' => $z['i'], 'd' => (object)$data['d'], 'f' => (object)$data['f']];
        $neueSeq = (int)$z['seq'];
    }
    antwort(200, ['ok' => true, 'docs' => $docs, 'seq' => $neueSeq, 'more' => $mehr, 'user' => $benutzer($ich)]);
} catch (Throwable $e) {
    if (isset($pdo)) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        elseif (empty($mysql)) { try { $pdo->exec('ROLLBACK'); } catch (Throwable $x) {} }
    }
    error_log('ASU: ' . $e->getMessage());
    fehler(500, 'Datenbankfehler');
}
