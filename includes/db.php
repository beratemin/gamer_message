<?php

declare(strict_types=1);

function gm_config(): array
{
    static $cfg;
    if ($cfg === null) {
        $path = __DIR__ . '/config.php';
        if (!is_readable($path)) {
            throw new RuntimeException('Missing includes/config.php — copy includes/config.sample.php to includes/config.php and edit DB settings.');
        }
        $cfg = require $path;
    }
    return $cfg;
}

function gm_db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = gm_config()['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $c['host'],
        (int) $c['port'],
        $c['name'],
        $c['charset']
    );
    $pdo = new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    return $pdo;
}
