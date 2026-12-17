<?php
/** @var callable $e */
/** @var callable $asset */
/** @var \App\Core\Csrf $csrf */
/** @var list<array<string, mixed>> $invitations */
/** @var list<array<string, mixed>> $users */
/** @var list<array<string, mixed>> $pages */
/** @var string|null $newLink */
/** @var array<string, string> $errors */
/** @var string|null $logo */
/** @var string|null $favicon */
/** @var int $adminId */
$fieldError = static fn (string $field): string => isset($errors[$field])
    ? '<p class="field-error">' . htmlspecialchars($errors[$field], ENT_QUOTES, 'UTF-8') . '</p>' : '';
?>
<h1>Administration</h1>
<nav class="subnav" aria-label="Sections de l'administration">
    <a href="#invitations">Invitations</a><a href="#comptes">Comptes</a><a href="#pages">Pages</a><a href="#apparence">Logo et favicon</a>
</nav>

<section class="card" id="invitations">
    <h2>Invitations</h2>
    <p class="muted">Le site est ouvert uniquement sur invitation. Un lien est valable <?= \App\Controller\AdminController::INVITATION_VALID_DAYS ?> jours et ne sert qu'une fois.</p>

    <?php if ($newLink !== null): ?>
        <div class="alert alert-success">
            <label for="new-link">Lien d'invitation à transmettre</label>
            <div class="copy-row">
                <input id="new-link" type="text" readonly value="<?= $e($newLink) ?>">
                <button type="button" class="button button-secondary" data-copy="#new-link">Copier</button>
            </div>
        </div>
    <?php endif; ?>

    <form method="post" action="/admin/invitations" novalidate>
        <?= $csrf->field() ?>
        <label for="invitation-email">Email de la personne invitée</label>
        <input id="invitation-email" name="email" type="email" aria-describedby="invitation-email-hint">
        <p class="hint" id="invitation-email-hint">Facultatif. Si tu le remplis, l'invitation est réservée à cette adresse.</p>
        <?= $fieldError('invitation_email') ?>
        <label class="checkbox"><input type="checkbox" name="send_email" value="1" checked> Envoyer l'invitation par email</label>
        <button type="submit" class="button">Créer une invitation</button>
    </form>

    <?php if ($invitations !== []): ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Créée le</th><th>Pour</th><th>État</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                <?php foreach ($invitations as $invitation): ?>
                    <tr>
                        <td><?= $e(substr((string) $invitation['created_at'], 0, 16)) ?> UTC</td>
                        <td><?= $e($invitation['email'] ?? 'Lien libre') ?></td>
                        <td>
                            <?php if ($invitation['used_at'] !== null): ?>Acceptée par <?= $e($invitation['used_by_email'] ?? 'un compte supprimé') ?>
                            <?php elseif ((int) $invitation['expired'] === 1): ?>Expirée
                            <?php else: ?>En attente (jusqu'au <?= $e(substr((string) $invitation['expires_at'], 0, 10)) ?>)<?php endif; ?>
                        </td>
                        <td>
                            <?php if ($invitation['used_at'] === null): ?>
                                <form method="post" action="/admin/invitations/<?= (int) $invitation['id'] ?>/supprimer" class="inline">
                                    <?= $csrf->field() ?>
                                    <button type="submit" class="link-button danger">Supprimer</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card" id="comptes">
    <h2>Comptes</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Nom</th><th>Email</th><th>Rôle</th><th>Créé le</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= $e($u['display_name']) ?></td>
                    <td><?= $e($u['email']) ?></td>
                    <td><?= (int) $u['is_admin'] === 1 ? 'Administrateur' : 'Membre' ?></td>
                    <td><?= $e(substr((string) $u['created_at'], 0, 10)) ?></td>
                    <td>
                        <?php if ((int) $u['id'] !== $adminId): ?>
                            <details class="danger-zone">
                                <summary>Supprimer</summary>
                                <form method="post" action="/admin/comptes/<?= (int) $u['id'] ?>/supprimer">
                                    <?= $csrf->field() ?>
                                    <label for="confirm-<?= (int) $u['id'] ?>">Recopie <strong><?= $e($u['email']) ?></strong> pour supprimer ce compte, ses jetons et ses données</label>
                                    <input id="confirm-<?= (int) $u['id'] ?>" name="confirm_email" type="text" autocomplete="off">
                                    <?= $fieldError('delete_' . (int) $u['id']) ?>
                                    <button type="submit" class="button button-danger">Supprimer le compte de <?= $e($u['display_name']) ?></button>
                                </form>
                            </details>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card" id="pages">
    <h2>Pages</h2>
    <p class="muted">Texte simple : une ligne vide sépare deux paragraphes, les adresses http(s) deviennent des liens.</p>
    <?php foreach ($pages as $page): ?>
        <?php $slug = (string) $page['slug']; ?>
        <form method="post" action="/admin/pages/<?= $e($slug) ?>" id="page-<?= $e($slug) ?>" class="page-form" novalidate>
            <?= $csrf->field() ?>
            <h3><?= $slug === 'accueil' ? "Page d'accueil (visiteurs)" : 'Mise en place (espace des membres)' ?></h3>
            <label for="title-<?= $e($slug) ?>">Titre</label>
            <input id="title-<?= $e($slug) ?>" name="title" type="text" maxlength="120" value="<?= $e($page['title']) ?>">
            <?= $fieldError('page_title_' . $slug) ?>
            <label for="body-<?= $e($slug) ?>">Texte</label>
            <textarea id="body-<?= $e($slug) ?>" name="body" rows="7"><?= $e($page['body']) ?></textarea>
            <?= $fieldError('page_body_' . $slug) ?>
            <button type="submit" class="button">Enregistrer la page</button>
        </form>
    <?php endforeach; ?>
</section>

<section class="card" id="apparence">
    <h2>Logo et favicon</h2>
    <div class="brand-forms">
        <?php foreach ([
            'logo' => ['Logo', $logo, 'Affiché à gauche de « Widget Claude ». PNG, JPG ou WEBP, 1 Mo au maximum, de préférence carré.', 'image/png,image/jpeg,image/webp'],
            'favicon' => ['Favicon', $favicon, "L'icône de l'onglet du navigateur. PNG ou ICO, 512 Ko au maximum, carré.", 'image/png,image/x-icon,image/vnd.microsoft.icon,.ico'],
        ] as $kind => [$label, $current, $hint, $accept]): ?>
            <form method="post" action="/admin/<?= $kind ?>" enctype="multipart/form-data" class="brand-form">
                <?= $csrf->field() ?>
                <h3><?= $label ?></h3>
                <div class="brand-preview">
                    <img src="<?= $e($current !== null ? '/media/' . $kind . '/' . $current : $asset('/favicon.svg')) ?>" alt="<?= $label ?> actuel">
                    <span class="hint"><?= $current !== null ? 'Image envoyée' : 'Par défaut' ?></span>
                </div>
                <label for="<?= $kind ?>">Choisir une image</label>
                <input id="<?= $kind ?>" name="<?= $kind ?>" type="file" accept="<?= $accept ?>" aria-describedby="<?= $kind ?>-hint">
                <p class="hint" id="<?= $kind ?>-hint"><?= $e($hint) ?></p>
                <?= $fieldError($kind) ?>
                <div class="form-actions">
                    <button type="submit" class="button">Envoyer</button>
                    <?php if ($current !== null): ?>
                        <button type="submit" class="button button-secondary" name="action" value="defaut">Remettre par défaut</button>
                    <?php endif; ?>
                </div>
            </form>
        <?php endforeach; ?>
    </div>
</section>
