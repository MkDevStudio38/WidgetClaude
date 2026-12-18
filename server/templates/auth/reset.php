<?php
/** @var callable $e */
/** @var \App\Core\Csrf $csrf */
/** @var string $token */
/** @var array<string, string> $errors */
?>
<section class="card narrow">
    <h1>Nouveau mot de passe</h1>

    <form method="post" action="/reinitialiser" novalidate>
        <?= $csrf->field() ?>
        <input type="hidden" name="token" value="<?= $e($token) ?>">

        <label for="password">Nouveau mot de passe</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="10"
               aria-describedby="password-hint">
        <p class="hint" id="password-hint">Au moins 10 caractères.</p>
        <?php if (isset($errors['password'])): ?><p class="field-error"><?= $e($errors['password']) ?></p><?php endif; ?>

        <label for="password_confirmation">Confirmer le mot de passe</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        <?php if (isset($errors['password_confirmation'])): ?><p class="field-error"><?= $e($errors['password_confirmation']) ?></p><?php endif; ?>

        <button type="submit" class="button">Changer le mot de passe</button>
    </form>
</section>
