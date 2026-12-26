<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/frozen-clock.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// A fresh test database from migrations for every PHPUnit run.
// DAMA DoctrineTestBundle isolates the tests from each other (transaction rollback).
$console = escapeshellarg(dirname(__DIR__).'/bin/console');
foreach ([
    'doctrine:schema:drop --full-database --force',
    'doctrine:migrations:migrate --no-interaction --allow-no-migration',
] as $command) {
    passthru(sprintf('php %s %s --env=test --quiet', $console, $command), $exitCode);
    if (0 !== $exitCode) {
        throw new RuntimeException(sprintf('Could not prepare the test database: "%s".', $command));
    }
}
