<?php

ini_set('error_reporting', E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

// Infection numbers the processes it runs side by side. Every test wipes the database, so each of
// them gets one of its own, next to the one that is configured.
(static function (): void {
    $token = getenv('TEST_TOKEN');

    if ($token === false || $token === '') {
        return;
    }

    $base     = getenv('DB_DATABASE');
    $database = "{$base}_$token";
    $server   = new PDO(
        sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), $base),
        getenv('DB_USERNAME'),
        getenv('DB_PASSWORD')
    );

    $existing = $server->prepare('select 1 from pg_database where datname = ?');
    $existing->execute([$database]);

    if ($existing->fetchColumn() === false) {
        $server->exec(sprintf('create database "%s"', str_replace('"', '""', $database)));
    }

    putenv("DB_DATABASE=$database");
    $_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = $database;
})();
