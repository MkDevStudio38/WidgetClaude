<?php

declare(strict_types=1);

// Lance les relevés programmés de tous les comptes (workflow_dispatch sur le dépôt GitHub de chacun).
// À appeler par une tâche cron Hostinger toutes les 30 minutes, par exemple :
//   11,41 * * * * /opt/alt/php83/usr/bin/php /chemin/du/site/bin/lancer-releves.php
// Un même relevé n'est pas relancé moins de 25 minutes après le précédent.

use App\Core\Config;
use App\Core\Database;
use App\Repository\GithubReleveRepository;
use App\Service\GithubDispatcher;
use App\Service\ReleveLauncher;
use App\Service\SecretBox;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$config = Config::load($root . '/.env');
$launcher = new ReleveLauncher(
    new GithubReleveRepository(Database::fromConfig($config)),
    new SecretBox((string) $config->get('SECRET_KEY_FILE', $root . '/storage/app/cle-secrets.key')),
    new GithubDispatcher(),
);
$result = $launcher->launchDue();
echo gmdate('Y-m-d H:i:s') . " UTC : {$result['launched']} relevé(s) lancé(s), {$result['failed']} en échec.\n";
