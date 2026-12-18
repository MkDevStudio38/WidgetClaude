<?php

declare(strict_types=1);

// Usage : php bin/migrate.php

use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$config = Config::load($root . '/.env');
$migrator = new Migrator(Database::fromConfig($config), $root . '/migrations');

$applied = $migrator->migrate();
echo $applied === []
    ? "Base à jour, aucune migration à appliquer.\n"
    : 'Migrations appliquées : ' . implode(', ', $applied) . "\n";
