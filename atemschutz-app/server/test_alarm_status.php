<?php
/*
 * Test für die Aktion alarm_status. Aufruf: php server/test_alarm_status.php
 * Startet api.php mit eigener SQLite-Datenbank in einem Temp-Ordner (php -S).
 */
declare(strict_types=1);

$dir = sys_get_temp_dir() . '/asu-test-' . bin2hex(random_bytes(4));
mkdir($dir);
copy(__DIR__ . '/api.php', "$dir/api.php");
$port = 8700 + random_int(0, 200);
$srv = proc_open(['php', '-S', "127.0.0.1:$port", '-t', $dir], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($srv, $dir) { proc_terminate($srv); array_map('unlink', array_filter(glob("$dir/{,data/}*", GLOB_BRACE) ?: [], 'is_file')); @rmdir("$dir/data"); @rmdir($dir); });

function api(array $body, string $token = ''): array {
    global $port;
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true,
        'header' => "Content-Type: application/json\r\nX-ASU-Token: $token\r\n", 'content' => json_encode($body)]]);
    $txt = @file_get_contents("http://127.0.0.1:$port/api.php", false, $ctx);
    return json_decode((string)$txt, true) ?: [];
}
function pruefe(bool $ok, string $was): void { echo ($ok ? 'ok   ' : 'FEHL ') . $was . "\n"; if (!$ok) exit(1); }
function einsatz(string $i, array $d, int $ts): array { return ['c' => 'einsatz', 'i' => $i, 'd' => $d, 'f' => array_fill_keys(array_keys($d), $ts)]; }

for ($k = 0; $k < 50 && !@fsockopen('127.0.0.1', $port); $k++) usleep(100000);

$admin = api(['action' => 'setup', 'name' => 'Admin', 'password' => 'geheim123']);
pruefe(!empty($admin['token']), 'Administrator angelegt');
$tok = $admin['token'];

pruefe(api(['action' => 'alarm_status'], $tok)['alarm'] === null, 'ohne Einsatz kein Alarm');

api(['action' => 'sync', 'since' => 0, 'push' => [
    einsatz('alt', ['name' => 'Alt', 'alarmT' => 1000, 'alarmText' => 'A', 'closed' => true], 1),
    einsatz('offen', ['name' => 'Offen', 'alarmT' => 2000, 'alarmText' => 'B', 'alarmBy' => 'Admin', 'alarmEnde' => 0], 1),
    einsatz('weg', ['name' => 'Weg', 'alarmT' => 3000, 'alarmText' => 'C', 'del' => true], 1),
    einsatz('ruhig', ['name' => 'Ruhig', 'start' => 5], 1),
]], $tok);
$a = api(['action' => 'alarm_status'], $tok);
pruefe($a['empfang'] === true, 'Administrator bekommt den Alarm');
pruefe(($a['alarm']['t'] ?? null) == 2000 && $a['alarm']['text'] === 'B' && $a['alarm']['by'] === 'Admin', 'offener Alarm gefunden, abgeschlossene und gelöschte Einsätze übersprungen');

api(['action' => 'sync', 'since' => 0, 'push' => [einsatz('ruhig', ['alarmT' => 4000, 'alarmText' => 'D'], 2)]], $tok);
pruefe((api(['action' => 'alarm_status'], $tok)['alarm']['t'] ?? null) == 4000, 'bei zwei offenen Alarmen gewinnt der neuere');

api(['action' => 'sync', 'since' => 0, 'push' => [einsatz('ruhig', ['alarmEnde' => 9], 3), einsatz('offen', ['alarmEnde' => 9], 3)]], $tok);
pruefe(api(['action' => 'alarm_status'], $tok)['alarm'] === null, 'nach „Alarm beenden“ kein Alarm mehr');

api(['action' => 'sync', 'since' => 0, 'push' => [einsatz('offen', ['alarmT' => 5000, 'alarmEnde' => 0], 4)]], $tok);
$code = api(['action' => 'users_add', 'name' => 'Ohne Alarm', 'role' => 'user'], $tok)['code'];
$ohne = api(['action' => 'register', 'name' => 'Ohne Alarm', 'code' => $code, 'password' => 'geheim123'])['token'];
$a = api(['action' => 'alarm_status'], $ohne);
pruefe($a['empfang'] === false && $a['alarm'] === null, 'Konto ohne Alarm-Haken bekommt keinen Alarm');

pruefe((api(['action' => 'alarm_status'])['error'] ?? '') === 'auth', 'ohne Anmeldung abgelehnt');
echo "Alle Tests bestanden.\n";
