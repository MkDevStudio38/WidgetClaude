<?php
/** @var callable $e */
/** @var array{title: string, body: string} $page */
?>
<section class="card narrow hero">
    <h1><?= $e($page['title']) ?></h1>
    <?php $text = $page['body']; require __DIR__ . '/text.php'; ?>
    <p><a class="button" href="/connexion">Se connecter</a></p>
</section>
