<?php
declare(strict_types=1);

use App\Core\Env;

require dirname(__DIR__) . '/vendor/autoload.php';

Env::load(dirname(__DIR__) . '/.env');
date_default_timezone_set('Europe/Paris');

// Les tests utilisent toujours une base dédiée, jamais la base de développement.
$testDatabase = Env::get('DB_TEST_NAME') ?? Env::require('DB_NAME') . '_test';
if (!str_ends_with($testDatabase, '_test')) {
    fwrite(STDERR, "Refus : la base de test doit se terminer par _test ($testDatabase).\n");
    exit(1);
}
putenv("DB_NAME=$testDatabase");
