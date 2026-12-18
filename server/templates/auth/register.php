<?php
/** @var callable $e */
/** @var \App\Core\Csrf $csrf */
/** @var array<string, string> $errors */
/** @var array<string, string> $old */
/** @var string $invitation */
/** @var string|null $lockedEmail */
$fieldError = static fn (string $field): string => isset($errors[$field])
    ? '<p class="field-error" id="' . $field . '-error">' . htmlspecialchars($errors[$field], ENT_QUOTES, 'UTF-8') . '</p>'
    : '';
?>
<section class="card narrow">
    <h1>Créer un compte</h1>

    <form method="post" action="/inscription" novalidate>
        <?= $csrf->field() ?>
        <input type="hidden" name="invitation" value="<?= $e($invitation) ?>">

        <label for="display_name">Nom affiché</label>
        <input id="display_name" name="display_name" type="text" autocomplete="name" required maxlength="100"
               value="<?= $e($old['display_name'] ?? '') ?>">
        <?= $fieldError('display_name') ?>

        <label for="email">Email</label>
        <input id="email" name="email" type="email" autocomplete="email" required
               value="<?= $e($lockedEmail ?? ($old['email'] ?? '')) ?>" <?= $lockedEmail !== null ? 'readonly' : '' ?>>
        <?= $fieldError('email') ?>

        <label for="password">Mot de passe</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="10"
               aria-describedby="password-hint">
        <p class="hint" id="password-hint">Au moins 10 caractères.</p>
        <?= $fieldError('password') ?>

        <label for="password_confirmation">Confirmer le mot de passe</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        <?= $fieldError('password_confirmation') ?>

        <button type="submit" class="button">Créer mon compte</button>
    </form>

    <p class="muted">Déjà un compte ? <a href="/connexion">Se connecter</a></p>
</section>
