<?php

declare(strict_types=1);

// Vérifie que le serveur est prêt : PHP, extensions, .env, base de données, migrations, administrateur, emails.
// Usage : php bin/check.php   (code de sortie 1 si un point bloquant échoue)

use App\Core\Config;
use App\Core\Database;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
$failures = 0;
$report = static function (bool $ok, string $label, string $help = '', bool $blocking = true) use (&$failures): void {
    echo ($ok ? '  OK   ' : ($blocking ? '  ÉCHEC ' : '  ATTENTION ')) . $label . ($ok || $help === '' ? '' : "\n         → " . $help) . "\n";
    if (!$ok && $blocking) {
        $failures++;
    }
};

echo "Widget Claude : vérification de l'installation\n\n";

$report(PHP_VERSION_ID >= 80200, 'PHP ' . PHP_VERSION, 'Choisir PHP 8.2 ou plus récent dans hPanel.');
foreach (['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'curl'] as $extension) {
    $report(extension_loaded($extension), "Extension $extension", "Activer l'extension $extension dans hPanel (Avancé → Configuration PHP).");
}
$report(is_file($root . '/vendor/autoload.php'), 'Dépendances Composer', 'Lancer : composer install --no-dev');
if (!is_file($root . '/vendor/autoload.php')) {
    exit(1);
}
require $root . '/vendor/autoload.php';

$report(is_file($root . '/.env'), 'Fichier .env', 'Copier .env.example en .env et le remplir (ou relancer le déploiement GitHub).');
$config = Config::load($root . '/.env');
$report(str_starts_with((string) $config->get('APP_URL', ''), 'https://'), 'APP_URL en https (' . $config->get('APP_URL', '?') . ')', 'Renseigner APP_URL avec l\'adresse https du site.');
$report(!$config->bool('APP_DEBUG'), 'APP_DEBUG désactivé', 'Mettre APP_DEBUG=false en production.');
$report(is_writable($root . '/storage/logs'), 'Dossier storage/logs accessible en écriture', 'chmod 755 storage/logs');
$report(is_writable($root . '/storage/uploads'), 'Dossier storage/uploads accessible en écriture (logo, favicon)', 'chmod 755 storage/uploads');
$report(is_writable($root . '/storage/app'), 'Dossier storage/app accessible en écriture (APK, clé de chiffrement)', 'mkdir -p storage/app && chmod 755 storage/app');
$report(is_file($root . '/storage/app/widget-claude.apk'), 'APK de l\'application déposé (storage/app)', 'Il est déposé par le déploiement GitHub Actions.', false);

try {
    $db = Database::fromConfig($config);
    $report(true, 'Connexion à la base ' . $config->get('DB_NAME'));
    $applied = array_column($db->fetchAll('SELECT name FROM schema_migrations'), 'name');
    $files = array_map(static fn (string $f): string => basename($f, '.sql'), glob($root . '/migrations/*.sql') ?: []);
    $missing = array_diff($files, $applied);
    $report($missing === [], 'Migrations à jour', 'Lancer : php bin/migrate.php (manquantes : ' . implode(', ', $missing) . ')');
    $admins = (int) ($db->fetchOne('SELECT COUNT(*) AS n FROM users WHERE is_admin = 1')['n'] ?? 0);
    $report($admins > 0, 'Au moins un administrateur', 'Lancer : php bin/create-admin.php email@exemple.fr "Nom"');
} catch (\PDOException $e) {
    $report(false, 'Connexion à la base', $e->getMessage());
}

$driver = (string) $config->get('MAIL_DRIVER', 'log');
$report($driver === 'smtp', "Envoi des emails par SMTP (actuellement : $driver)", 'Mettre MAIL_DRIVER=smtp et les paramètres SMTP Hostinger.', false);

echo "\n" . ($failures === 0 ? "Tout est prêt.\n" : "$failures point(s) bloquant(s) à corriger.\n");
exit($failures === 0 ? 0 : 1);
