<?php
/*
 * Kopiere diese Datei nach config.php und trage deine Werte ein.
 * config.php wird nie öffentlich ausgeliefert (siehe .htaccess).
 */
return [
    // Gleicher Code wird in der App unter Einstellungen > Server eingetragen.
    // Mindestens 8 Zeichen, besser 20 oder mehr.
    'zugangscode' => 'HIER-EINEN-LANGEN-CODE-EINTRAGEN',

    // 'sqlite' braucht keine Einrichtung, die Datei liegt in data/.
    // 'mysql' für Webspace mit MySQL/MariaDB-Datenbank.
    'db' => 'sqlite',

    'sqlite_pfad' => __DIR__ . '/data/atemschutz.sqlite',

    'mysql_dsn'  => 'mysql:host=localhost;dbname=atemschutz;charset=utf8mb4',
    'mysql_user' => 'benutzer',
    'mysql_pass' => 'passwort',
];
