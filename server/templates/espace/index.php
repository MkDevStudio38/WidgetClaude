<?php
/** @var callable $e */
/** @var \App\Core\Csrf $csrf */
/** @var list<array<string, mixed>> $profiles */
/** @var list<array<string, mixed>> $tokens */
/** @var array{name: string, value: string}|null $newToken */
/** @var array<string, string> $errors */
/** @var array{title: string, body: string}|null $guide */
/** @var string $appUrl */
/** @var array{version: string, date: ?string, signed: bool, size: int}|null $apk */
/** @var list<array<string, mixed>> $releves */
/** @var array{repo?: string, workflow?: string} $releveOld */
$paris = new \DateTimeZone('Europe/Paris');
$when = static function (?int $epoch) use ($paris): string {
    if ($epoch === null) {
        return '—';
    }
    $date = (new \DateTimeImmutable('@' . $epoch))->setTimezone($paris);
    $today = (new \DateTimeImmutable('now', $paris))->format('Y-m-d');
    $days = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.'];

    return $date->format('Y-m-d') === $today ? 'à ' . $date->format('H:i') : $days[(int) $date->format('w')] . ' ' . $date->format('d/m à H:i');
};
$ago = static function (?int $epoch): string {
    if ($epoch === null) {
        return 'jamais';
    }
    $minutes = intdiv(max(0, time() - $epoch), 60);

    return match (true) {
        $minutes < 1 => "à l'instant",
        $minutes < 60 => "il y a $minutes min",
        $minutes < 1440 => 'il y a ' . intdiv($minutes, 60) . ' h',
        default => 'il y a ' . intdiv($minutes, 1440) . ' j',
    };
};
$level = static fn (?float $pct): string => $pct === null ? 'none' : ($pct >= 90 ? 'high' : ($pct >= 70 ? 'mid' : 'low'));
$fieldError = static fn (string $field): string => isset($errors[$field])
    ? '<p class="field-error">' . htmlspecialchars($errors[$field], ENT_QUOTES, 'UTF-8') . '</p>' : '';
?>
<h1>Ma consommation</h1>

<?php if ($profiles === []): ?>
    <section class="card">
        <h2>Aucune donnée pour l'instant</h2>
        <p>Les chiffres arrivent dès que le script d'une de tes IA est installé (Claude ou ChatGPT) et a fait son premier envoi. Suis la <a href="#mise-en-place">mise en place</a>.</p>
    </section>
<?php else: ?>
    <div class="profiles">
        <?php foreach ($profiles as $p): ?>
            <section class="card profile-card">
                <div class="profile-head">
                    <h2><?= $e($p['provider_label']) ?> · <?= $e($p['profile']) ?></h2>
                    <span class="muted">Mis à jour <?= $e($ago($p['received_at'])) ?></span>
                </div>
                <?php foreach (['five_hour' => 'Fenêtre de 5 heures', 'seven_day' => 'Semaine (7 jours)'] as $key => $label): ?>
                    <?php $pct = $p[$key]['used_percentage']; ?>
                    <?php if ($pct === null) { continue; } // Certains forfaits n'ont qu'une des deux fenêtres. ?>
                    <div class="gauge gauge-<?= $level($pct) ?>">
                        <div class="gauge-label">
                            <span><?= $label ?></span>
                            <strong><?= $e(rtrim(rtrim(number_format($pct, 1, ',', ''), '0'), ',')) ?> %</strong>
                        </div>
                        <div class="gauge-track" role="meter" aria-label="<?= $label ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $e($pct) ?>">
                            <div class="gauge-fill" style="width: <?= $e(min(100, $pct)) ?>%"></div>
                        </div>
                        <p class="hint">Remise à zéro <?= $e($when($p[$key]['resets_at'])) ?></p>
                    </div>
                <?php endforeach; ?>
                <?php if ($p['session']['context_tokens'] !== null || $p['session']['cost_usd'] !== null): ?>
                    <p class="hint">
                        Dernière session Claude Code<?= $p['session']['model'] !== null ? ' (' . $e($p['session']['model']) . ')' : '' ?> :
                        <?= $p['session']['context_tokens'] !== null ? $e(number_format($p['session']['context_tokens'], 0, ',', ' ')) . ' tokens en contexte' : '' ?>
                        <?= $p['session']['cost_usd'] !== null ? ' · coût estimé ' . $e(number_format($p['session']['cost_usd'], 2, ',', ' ')) . ' $' : '' ?>
                    </p>
                <?php endif; ?>
                <form method="post" action="/profils/supprimer" class="inline">
                    <?= $csrf->field() ?>
                    <input type="hidden" name="provider" value="<?= $e($p['provider']) ?>">
                    <input type="hidden" name="profile" value="<?= $e($p['profile']) ?>">
                    <button type="submit" class="link-button danger">Supprimer ce profil</button>
                </form>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="card" id="jetons">
    <h2>Jetons d'accès</h2>
    <p class="muted">Un jeton par appareil : un pour chaque ordinateur qui envoie les chiffres, un pour le téléphone. Supprimer un jeton coupe l'accès de cet appareil.</p>

    <?php if ($newToken !== null): ?>
        <div class="alert alert-success">
            <label for="new-token">Jeton « <?= $e($newToken['name']) ?> » : copie-le maintenant, il ne sera plus affiché</label>
            <div class="copy-row">
                <input id="new-token" type="text" readonly value="<?= $e($newToken['value']) ?>">
                <button type="button" class="button button-secondary" data-copy="#new-token">Copier</button>
            </div>
        </div>
    <?php endif; ?>

    <form method="post" action="/jetons" class="row-form" novalidate>
        <?= $csrf->field() ?>
        <div>
            <label for="token-name">Nom de l'appareil</label>
            <input id="token-name" name="name" type="text" maxlength="60" placeholder="ex. PC bureau" required>
            <?= $fieldError('token_name') ?>
        </div>
        <button type="submit" class="button">Créer un jeton</button>
    </form>

    <?php if ($tokens !== []): ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Appareil</th><th>Jeton</th><th>Dernière utilisation</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                <?php foreach ($tokens as $t): ?>
                    <tr>
                        <td><?= $e($t['name']) ?></td>
                        <td><code>wc_<?= $e($t['token_hint']) ?></code></td>
                        <td><?= $e($ago($t['last_used_at'] !== null ? (int) strtotime($t['last_used_at'] . ' UTC') : null)) ?></td>
                        <td>
                            <form method="post" action="/jetons/<?= (int) $t['id'] ?>/supprimer" class="inline">
                                <?= $csrf->field() ?>
                                <button type="submit" class="link-button danger">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card" id="mise-en-place">
    <h2><?= $e($guide['title'] ?? 'Mise en place') ?></h2>
    <?php if ($guide !== null) { $text = $guide['body']; require dirname(__DIR__) . '/pages/text.php'; } ?>

    <h3>1. Claude, sur l'ordinateur où tourne Claude Code</h3>
    <p>Crée un jeton ci-dessus (par exemple « PC bureau »), puis installe le script.</p>
    <details open>
        <summary>Linux, macOS ou Git Bash sous Windows</summary>
        <p class="hint">Nécessite <code>curl</code> et <code>jq</code>.</p>
        <pre><code>curl -fsSL <?= $e($appUrl) ?>/scripts/widget-claude-statusline.sh -o ~/.claude/widget-claude-statusline.sh
chmod +x ~/.claude/widget-claude-statusline.sh
~/.claude/widget-claude-statusline.sh --configurer</code></pre>
        <p>Le script demande l'adresse du site (<code><?= $e($appUrl) ?></code>), le jeton et un nom de profil (par exemple « Perso » ou « Pro » si tu as plusieurs abonnements). Ajoute ensuite dans <code>~/.claude/settings.json</code> :</p>
        <pre><code>"statusLine": { "type": "command", "command": "~/.claude/widget-claude-statusline.sh" }</code></pre>
    </details>
    <details>
        <summary>Windows (PowerShell)</summary>
        <pre><code>Invoke-WebRequest <?= $e($appUrl) ?>/scripts/widget-claude-statusline.ps1 -OutFile "$HOME\.claude\widget-claude-statusline.ps1"
powershell -NoProfile -ExecutionPolicy Bypass -File "$HOME\.claude\widget-claude-statusline.ps1" -Configurer</code></pre>
        <p>Puis dans <code>%USERPROFILE%\.claude\settings.json</code> (remplace <code>TON_NOM</code>) :</p>
        <pre><code>"statusLine": { "type": "command", "command": "powershell -NoProfile -ExecutionPolicy Bypass -File C:/Users/TON_NOM/.claude/widget-claude-statusline.ps1" }</code></pre>
    </details>
    <p class="hint">Si tu as déjà une status line, le script l'appelle quand même : indique sa commande à la question « status line existante ».</p>

    <h3>2. Sur le téléphone</h3>
    <?php if ($apk !== null): ?>
        <p><a class="button" href="/application/widget-claude.apk" download>Télécharger l'application</a></p>
        <p class="hint"><?= $apk['version'] !== '' ? 'Version ' . $e($apk['version']) . ' · ' : '' ?><?= $e(number_format($apk['size'] / 1048576, 1, ',', ' ')) ?> Mo<?php if ($apk['date'] !== null): ?> · compilée le <?= $e((new \DateTimeImmutable($apk['date']))->setTimezone($paris)->format('d/m/Y à H:i')) ?><?php endif; ?></p>
        <p class="hint">Ouvre cette page sur le téléphone pour télécharger directement. Android demande d'autoriser l'installation depuis le navigateur la première fois.<?php if (!$apk['signed']): ?> Version de test : pour installer une nouvelle version, désinstalle d'abord l'ancienne.<?php endif; ?></p>
    <?php else: ?>
        <p class="hint">L'application sera proposée ici au prochain déploiement du site.</p>
    <?php endif; ?>
    <p>Crée un second jeton (par exemple « Téléphone »), installe l'application Widget Claude, saisis l'adresse <code><?= $e($appUrl) ?></code> et ce jeton, puis ajoute le widget sur l'écran d'accueil (appui long sur l'écran, Widgets, Widget Claude).</p>

    <h3 id="releve">3. Relevé programmé de Claude (facultatif)</h3>
    <p>Les chiffres de Claude ne changent que pendant une session Claude Code. Si tu utilises surtout Claude sur le web, sur mobile ou dans l'application de bureau, un relevé automatique peut les mettre à jour toutes les 30 minutes, même quand ton ordinateur est éteint. Le site lance le relevé dans ton propre dépôt GitHub, qui fait un appel minuscule à Claude (environ 600 tokens Haiku). Il te faut un compte GitHub (gratuit).</p>
    <ol class="steps">
        <li>Sur ton ordinateur, dans un terminal : <code>claude setup-token</code>. Copie le jeton affiché, valable un an.</li>
        <li>Ci-dessus, crée un jeton « GitHub ».</li>
        <li>Sur GitHub, crée un dépôt <strong>privé</strong> (bouton <em>New repository</em>), par exemple <code>widget-claude-releve</code>.</li>
        <li>Dans ce dépôt, <em>Settings → Secrets and variables → Actions → New repository secret</em> : <code>CLAUDE_CODE_OAUTH_TOKEN</code> (jeton de l'étape 1), puis <code>WIDGET_TOKEN</code> (jeton de l'étape 2).</li>
        <li><em>Add file → Create new file</em>, nom <code>.github/workflows/releve.yml</code>, colle le modèle ci-dessous et valide (<em>Commit changes</em>).</li>
        <li>Crée un <a href="https://github.com/settings/personal-access-tokens/new" target="_blank" rel="noopener">jeton GitHub à accès précis</a> : <em>Repository access → Only select repositories</em> avec ce seul dépôt, puis <em>Permissions → Actions : Read and write</em>. Ce jeton permet seulement de lancer le relevé.</li>
        <li>Enregistre le dépôt et ce jeton dans le formulaire ci-dessous, puis clique sur <em>Lancer maintenant</em> pour un premier essai. Recharge la page deux minutes plus tard : ta carte est à jour.</li>
    </ol>
    <label for="releve-workflow">Modèle <code>.github/workflows/releve.yml</code></label>
    <?php $releveWorkflow = str_replace('URL_DU_SITE', $appUrl, <<<'YAML'
name: Relevé Widget Claude

# Lancé toutes les 30 minutes par le site Widget Claude (ou à la main : Actions → Run workflow).
on:
  workflow_dispatch:

jobs:
  releve:
    runs-on: ubuntu-latest
    timeout-minutes: 5
    steps:
      - uses: actions/setup-node@v4
        with:
          node-version: "22"
      - run: npm install -g @anthropic-ai/claude-code --no-fund --no-audit --loglevel=error
      - run: curl -fsSL URL_DU_SITE/scripts/widget-claude-releve.sh -o releve.sh && bash releve.sh
        env:
          CLAUDE_CODE_OAUTH_TOKEN: ${{ secrets.CLAUDE_CODE_OAUTH_TOKEN }}
          WIDGET_TOKEN: ${{ secrets.WIDGET_TOKEN }}
          WIDGET_URL: URL_DU_SITE
          WIDGET_PROFILE: ${{ vars.WIDGET_PROFILE }}
YAML); ?>
    <textarea id="releve-workflow" class="code-field" rows="21" readonly spellcheck="false"><?= $e($releveWorkflow) ?></textarea>
    <button type="button" class="button button-secondary" data-copy="#releve-workflow">Copier</button>
    <p class="hint">Dans un dépôt privé, GitHub offre 2 000 minutes d'exécution par mois ; ce relevé en utilise environ 1 500. Si aucune fenêtre de 5 h n'est en cours, un relevé en ouvre une, comme n'importe quel message. Ton jeton d'abonnement Claude reste dans ton GitHub et n'est jamais envoyé à ce site ; le jeton GitHub est gardé chiffré. Si ta status line utilise un autre profil que « Principal », ajoute la variable <code>WIDGET_PROFILE</code> avec ce nom.</p>

    <h3>Mes relevés Claude</h3>
    <?php if ($releves !== []): ?>
        <ul class="releve-list">
            <?php foreach ($releves as $rl): ?>
                <?php $failed = $rl['last_status'] !== null && $rl['last_run_at'] !== $rl['last_ok_at']; ?>
                <li>
                    <div class="releve-head">
                        <strong><?= $e($rl['repo']) ?></strong>
                        <span class="hint"><?= $e($rl['workflow']) ?> · branche <?= $e($rl['ref']) ?> · jeton <code><?= $e($rl['token_hint']) ?></code></span>
                    </div>
                    <p class="hint">Dernier lancement : <?= $e($ago($rl['last_run_at'] !== null ? (int) strtotime($rl['last_run_at'] . ' UTC') : null)) ?></p>
                    <?php if ($rl['last_status'] !== null): ?><p class="<?= $failed ? 'field-error' : 'hint' ?>"><?= $e($rl['last_status']) ?></p><?php endif; ?>
                    <div class="releve-actions">
                        <form method="post" action="/releves/<?= (int) $rl['id'] ?>/lancer" class="inline">
                            <?= $csrf->field() ?>
                            <button type="submit" class="button button-secondary">Lancer maintenant</button>
                        </form>
                        <form method="post" action="/releves/<?= (int) $rl['id'] ?>/supprimer" class="inline">
                            <?= $csrf->field() ?>
                            <button type="submit" class="link-button danger">Supprimer</button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="hint">Aucun relevé enregistré pour l'instant.</p>
    <?php endif; ?>

    <form method="post" action="/releves" class="narrow-form" novalidate>
        <?= $csrf->field() ?>
        <label for="releve-repo">Dépôt GitHub</label>
        <input id="releve-repo" name="repo" type="text" maxlength="140" placeholder="ex. ton-compte/widget-claude-releve" value="<?= $e($releveOld['repo'] ?? '') ?>" required autocomplete="off" spellcheck="false">
        <?= $fieldError('releve_repo') ?>
        <label for="releve-workflow-file">Fichier du workflow</label>
        <input id="releve-workflow-file" name="workflow" type="text" maxlength="100" value="<?= $e($releveOld['workflow'] ?? 'releve.yml') ?>" required autocomplete="off" spellcheck="false">
        <?= $fieldError('releve_workflow') ?>
        <label for="releve-token">Jeton GitHub</label>
        <input id="releve-token" name="github_token" type="password" placeholder="github_pat_…" required autocomplete="off" spellcheck="false" aria-describedby="releve-token-hint">
        <p class="hint" id="releve-token-hint">Pour changer le jeton d'un relevé existant, enregistre de nouveau le même dépôt.</p>
        <?= $fieldError('releve_token') ?>
        <button type="submit" class="button">Enregistrer le relevé</button>
    </form>
</section>

<section class="card" id="chatgpt">
    <h2>Suivre ChatGPT</h2>
    <p>Les pourcentages viennent de <a href="https://github.com/openai/codex" target="_blank" rel="noopener">Codex</a>, l'outil en ligne de commande d'OpenAI, connecté à ton compte ChatGPT. Sur Plus, Pro et Business, Codex et ChatGPT partagent la même allocation ; les réponses texte du mode Instant n'y comptent pas. Le relevé ne pose aucune question à ChatGPT.</p>
    <ol class="steps">
        <li>Sur ton ordinateur, installe Codex (il faut <a href="https://nodejs.org" target="_blank" rel="noopener">Node.js</a>) : <code>npm install -g @openai/codex</code>, puis connecte-toi avec ton compte ChatGPT : <code>codex login</code>.</li>
        <li>Crée un <a href="#jetons">jeton</a>, par exemple « PC ChatGPT ».</li>
        <li>Installe le script. Il demande l'adresse du site (<code><?= $e($appUrl) ?></code>), le jeton et un nom de profil, puis fait un premier relevé.</li>
    </ol>
    <details open>
        <summary>Windows (PowerShell)</summary>
        <pre><code>New-Item -ItemType Directory -Force "$HOME\.codex" | Out-Null
Invoke-WebRequest <?= $e($appUrl) ?>/scripts/widget-claude-chatgpt.ps1 -OutFile "$HOME\.codex\widget-claude-chatgpt.ps1"
powershell -NoProfile -ExecutionPolicy Bypass -File "$HOME\.codex\widget-claude-chatgpt.ps1" -Configurer</code></pre>
        <p>Si le premier relevé a réussi, programme-le toutes les 15 minutes :</p>
        <pre><code>powershell -NoProfile -ExecutionPolicy Bypass -File "$HOME\.codex\widget-claude-chatgpt.ps1" -Planifier</code></pre>
        <p class="hint">Pour arrêter : la même commande avec <code>-Deplanifier</code>.</p>
    </details>
    <details>
        <summary>Linux ou macOS</summary>
        <p class="hint">Nécessite <code>curl</code> et <code>jq</code>.</p>
        <pre><code>mkdir -p ~/.codex
curl -fsSL <?= $e($appUrl) ?>/scripts/widget-claude-chatgpt.sh -o ~/.codex/widget-claude-chatgpt.sh
chmod +x ~/.codex/widget-claude-chatgpt.sh
~/.codex/widget-claude-chatgpt.sh --configurer</code></pre>
        <p>Si le premier relevé a réussi, programme-le toutes les 15 minutes :</p>
        <pre><code>~/.codex/widget-claude-chatgpt.sh --planifier</code></pre>
        <p class="hint">Pour arrêter : la même commande avec <code>--deplanifier</code>.</p>
    </details>
    <p class="hint">Les chiffres de ChatGPT ne changent que lorsque cet ordinateur est allumé. Ta connexion ChatGPT reste sur l'ordinateur : seuls les pourcentages et les heures de remise à zéro sont envoyés au site.</p>
</section>

<section class="card narrow-form" id="mot-de-passe">
    <h2>Changer mon mot de passe</h2>
    <form method="post" action="/mot-de-passe" novalidate>
        <?= $csrf->field() ?>
        <label for="current_password">Mot de passe actuel</label>
        <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
        <?= $fieldError('current_password') ?>
        <label for="password">Nouveau mot de passe</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="10" aria-describedby="password-hint">
        <p class="hint" id="password-hint">Au moins 10 caractères.</p>
        <?= $fieldError('password') ?>
        <label for="password_confirmation">Confirmer le nouveau mot de passe</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        <?= $fieldError('password_confirmation') ?>
        <button type="submit" class="button">Changer le mot de passe</button>
    </form>
</section>
