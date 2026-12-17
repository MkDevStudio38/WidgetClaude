<?php

declare(strict_types=1);

// Crée un compte administrateur, ou donne les droits d'administration à un compte existant.
// Usage : php bin/create-admin.php email@exemple.fr "Nom affiché"
// Le mot de passe est demandé au clavier (il n'apparaît pas dans l'historique du terminal).

use App\Core\Config;
use App\Core\Database;
use App\Repository\UserRepository;
use App\Service\AuthService;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

$email = AuthService::normalizeEmail((string) ($argv[1] ?? ''));
$name = trim((string) ($argv[2] ?? ''));
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Usage : php bin/create-admin.php email@exemple.fr \"Nom affiché\"\n");
    exit(1);
}

$users = new UserRepository(Database::fromConfig(Config::load(dirname(__DIR__) . '/.env')));
$existing = $users->findByEmail($email);

if ($existing !== null) {
    $users->setAdmin((int) $existing['id'], true);
    echo "Le compte {$email} est maintenant administrateur.\n";
    exit(0);
}

if ($name === '') {
    fwrite(STDERR, "Indique aussi le nom affiché pour créer un nouveau compte.\n");
    exit(1);
}

// Masque la saisie avec stty quand c'est possible. Certains hébergeurs (dont Hostinger) désactivent
// shell_exec : la saisie reste alors visible, mais le script fonctionne.
$canHide = PHP_OS_FAMILY !== 'Windows' && stream_isatty(STDIN) && function_exists('shell_exec');
if (!$canHide) {
    echo "(La saisie du mot de passe sera visible à l'écran.)\n";
}
$readSecret = static function (string $prompt) use ($canHide): string {
    echo $prompt;
    if ($canHide) {
        shell_exec('stty -echo');
    }
    $value = rtrim((string) fgets(STDIN), "\r\n");
    if ($canHide) {
        shell_exec('stty echo');
        echo "\n";
    }

    return $value;
};

$password = $readSecret('Mot de passe : ');
if (mb_strlen($password) < AuthService::MIN_PASSWORD_LENGTH) {
    fwrite(STDERR, 'Le mot de passe doit faire au moins ' . AuthService::MIN_PASSWORD_LENGTH . " caractères.\n");
    exit(1);
}
if ($readSecret('Confirme le mot de passe : ') !== $password) {
    fwrite(STDERR, "Les deux mots de passe ne correspondent pas.\n");
    exit(1);
}

$users->create($email, $name, password_hash($password, PASSWORD_DEFAULT), true);
echo "Compte administrateur créé pour {$email}.\n";
