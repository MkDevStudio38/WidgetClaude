<?php
/** @var \App\Core\Csrf $csrf */
?>
<section class="card narrow">
    <h1>Mot de passe oublié</h1>
    <p>Indique l'email de ton compte. Tu recevras un lien pour choisir un nouveau mot de passe.</p>

    <form method="post" action="/mot-de-passe-oublie" novalidate>
        <?= $csrf->field() ?>
        <label for="email">Email</label>
        <input id="email" name="email" type="email" autocomplete="email" required>

        <button type="submit" class="button">Envoyer le lien</button>
    </form>

    <p class="muted"><a href="/connexion">Retour à la connexion</a></p>
</section>
