<?php
/** @var callable $e */
/** @var \App\Core\Csrf $csrf */
/** @var array<string, string> $old */
/** @var string|null $error */
?>
<section class="card narrow">
    <h1>Connexion</h1>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error" role="alert"><?= $e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="/connexion" novalidate>
        <?= $csrf->field() ?>
        <label for="email">Email</label>
        <input id="email" name="email" type="email" autocomplete="email" required value="<?= $e($old['email'] ?? '') ?>">

        <label for="password">Mot de passe</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>

        <label class="checkbox">
            <input type="checkbox" name="remember" value="1" <?= ($old['remember'] ?? '1') === '1' ? 'checked' : '' ?>>
            Rester connecté sur cet appareil (<?= \App\Service\AuthService::REMEMBER_DAYS ?> jours)
        </label>

        <button type="submit" class="button">Se connecter</button>
    </form>

    <p class="muted"><a href="/mot-de-passe-oublie">Mot de passe oublié ?</a></p>
</section>
