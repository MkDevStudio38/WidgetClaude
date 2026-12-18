<?php
/** @var callable $e */
/** @var callable $asset */
/** @var string $content */
/** @var string $title */
/** @var array<string, mixed>|null $currentUser */
/** @var \App\Core\Csrf $csrf */
/** @var \App\Core\Session $session */
$flashes = $session->pull('_flash', []);
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title><?= $e($title) ?> · Widget Claude</title>
    <link rel="icon" href="<?= $e(!empty($brandFavicon) ? '/media/favicon/' . $brandFavicon : $asset('/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('/assets/css/app.css')) ?>">
    <script src="<?= $e($asset('/assets/js/app.js')) ?>" defer></script>
</head>
<body>
<header class="topbar">
    <a class="brand" href="/">
        <img class="brand-logo" src="<?= $e(!empty($brandLogo) ? '/media/logo/' . $brandLogo : $asset('/favicon.svg')) ?>" alt="">
        Widget Claude
    </a>
    <?php if ($currentUser !== null): ?>
        <nav class="topbar-nav" aria-label="Navigation principale">
            <a href="/">Consommation</a>
            <a href="/#mise-en-place">Mise en place</a>
            <?php if ((int) $currentUser['is_admin'] === 1): ?><a href="/admin">Administration</a><?php endif; ?>
            <form method="post" action="/deconnexion" class="inline">
                <?= $csrf->field() ?>
                <button type="submit" class="link-button">Se déconnecter</button>
            </form>
        </nav>
    <?php else: ?>
        <nav class="topbar-nav" aria-label="Navigation principale"><a href="/connexion">Se connecter</a></nav>
    <?php endif; ?>
</header>
<main class="container">
    <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= $e($flash['type']) ?>" role="status"><?= $e($flash['message']) ?></div>
    <?php endforeach; ?>
    <?= $content ?>
</main>
</body>
</html>
