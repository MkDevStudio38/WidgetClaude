<?php

declare(strict_types=1);

use App\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$config = Config::load($root . '/.env');
ini_set('display_errors', $config->bool('APP_DEBUG') ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', $root . '/storage/logs/php-error.log');
date_default_timezone_set('UTC');

$request = Request::fromGlobals();

// Fichiers statiques quand on utilise le serveur intégré de PHP (php -S) en développement.
if (PHP_SAPI === 'cli-server' && $request->path !== '/' && is_file(__DIR__ . $request->path)) {
    return false;
}

// L'API n'ouvre pas de session PHP (pas de cookie pour le script ni pour l'application).
$session = str_starts_with($request->path, '/api/') ? new Session() : Session::start($request->isSecure());
$app = new App($config, Database::fromConfig($config), $session, App::createMailer($config, $root), $root);
$app->handle($request)->send();
