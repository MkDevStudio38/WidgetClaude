# Installation et déploiement

Trois morceaux : le **relais PHP** sur Hostinger, le **script de status line** sur chaque ordinateur qui utilise Claude Code, et l'**application Android** avec son widget.

## 1. Préparer GitHub

### Dépôt
1. Branche par défaut : `main`. Les modifications arrivent par pull request.
2. **Settings → Actions → General** : laisser les actions activées ; dans *Workflow permissions*, choisir *Read and write permissions* (pour publier l'APK dans une release).
3. **Settings → Environments** : créer l'environnement `production` (utilisé par le déploiement du relais).

### Secrets et variables du relais (environnement `production`)
**Settings → Environments → production**.

| Type | Nom | Valeur |
|---|---|---|
| Secret | `SSH_HOST` | Adresse SSH Hostinger (hPanel → Avancé → Accès SSH) |
| Secret | `SSH_PORT` | Port SSH, en général `65002` |
| Secret | `SSH_USER` | Utilisateur SSH (`u123456789`) |
| Secret | `SSH_PRIVATE_KEY` | Clé privée d'une paire dédiée au déploiement (voir plus bas) |
| Secret | `SSH_KNOWN_HOSTS` | Facultatif mais conseillé : empreinte du serveur (voir plus bas) |
| Secret | `DB_HOST` | `localhost` en général |
| Secret | `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Base MySQL créée dans hPanel |
| Secret | `SMTP_USER`, `SMTP_PASSWORD` | Boîte mail Hostinger qui envoie les invitations |
| Variable | `APP_URL` | Adresse du site, ex. `https://widget.mkdevstudio.fr` (sans `/` final) |
| Variable | `DEPLOY_PATH` | Dossier du site sur le serveur, ex. `domains/widget.mkdevstudio.fr/public_html` |
| Variable | `PHP_BIN` | Facultatif : PHP 8.2+ en ligne de commande, ex. `/opt/alt/php83/usr/bin/php` (par défaut `php`) |
| Variable | `MAIL_FROM` | Facultatif : expéditeur des emails (par défaut `SMTP_USER`) |
| Variable | `DEPLOY_ON_PUSH` | Facultatif : `true` pour déployer à chaque fusion sur `main` |

Clé SSH de déploiement, en se connectant en SSH à Hostinger :

1. `ssh-keygen -t ed25519 -f ~/.ssh/widget-claude-deploy -N ""` (si ed25519 est refusé : `-t rsa -b 4096`).
2. `cat ~/.ssh/widget-claude-deploy.pub >> ~/.ssh/authorized_keys` pour autoriser la clé (inutile de passer par le formulaire de hPanel, qui n'accepte que la clé publique sur une seule ligne).
3. `cat ~/.ssh/widget-claude-deploy` : copier tout le texte, de `-----BEGIN` à `-----END …-----` compris, dans le secret `SSH_PRIVATE_KEY`.
4. `rm ~/.ssh/widget-claude-deploy` : la clé privée n'a rien à faire sur le serveur.

Empreinte du serveur (`SSH_KNOWN_HOSTS`) : depuis ton ordinateur, `ssh-keyscan -p 65002 ADRESSE_DU_SERVEUR` et coller toutes les lignes affichées. Sans ce secret, le workflow essaie de la lire lui-même (trois essais) puis l'accepte à la première connexion.

### Secrets de signature Android (facultatifs, niveau dépôt)
**Settings → Secrets and variables → Actions**. Sans eux, le workflow produit un APK de debug : chaque nouvelle version oblige à désinstaller l'ancienne. Avec eux, les mises à jour s'installent par-dessus. Aucun compte Play Store n'est nécessaire.

| Secret | Valeur |
|---|---|
| `ANDROID_KEYSTORE_BASE64` | `base64 -w0 widget-claude.jks` |
| `ANDROID_KEYSTORE_PASSWORD` | Mot de passe du keystore |
| `ANDROID_KEY_ALIAS` | Alias de la clé |
| `ANDROID_KEY_PASSWORD` | Mot de passe de la clé |

Créer le keystore : `keytool -genkeypair -v -keystore widget-claude.jks -keyalg RSA -keysize 4096 -validity 10000 -alias widget-claude`. Garder ce fichier en lieu sûr : il faut la même clé pour chaque mise à jour de l'application.

## 2. Hostinger (une seule fois)
1. Créer le sous-domaine (ex. `widget.mkdevstudio.fr`) et activer le SSL.
2. PHP 8.2 ou plus récent pour ce site, extensions `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `curl`.
3. Créer la base MySQL et son utilisateur.
4. Le dossier `DEPLOY_PATH` doit être réservé au relais : le déploiement remplace son contenu (sauf `.env` et `storage/`).
5. Lancer le workflow **Relais PHP (déploiement Hostinger)** (onglet Actions → Run workflow). Il envoie les fichiers, écrit le `.env` et applique les migrations.
6. Créer le premier administrateur en SSH, dans `DEPLOY_PATH` : `php bin/create-admin.php ton@email.fr "Ton nom"` (le mot de passe est demandé).
7. `php bin/check.php` doit afficher « Tout est prêt ».
8. Relevés programmés : dans hPanel, **Avancé → Tâches Cron**, ajouter une tâche toutes les 30 minutes (minutes `11,41`, le reste `*`) avec la commande `/opt/alt/php83/usr/bin/php DEPLOY_PATH/bin/lancer-releves.php` (remplacer `DEPLOY_PATH` par le chemin réel, et le chemin de PHP par la valeur de `PHP_BIN`). Elle lance le relevé GitHub de chaque compte qui en a enregistré un (section 5).

Le fichier `.htaccess` à la racine renvoie tout vers `public/` : `.env`, `src/` et `vendor/` ne sont jamais servis.

## 3. Ordinateur (Claude Code)
Dans l'espace du site : créer un jeton « PC », puis suivre la section *Mise en place* (le script et la ligne à ajouter dans `~/.claude/settings.json`). Le script :
- affiche une ligne courte (modèle, 5 h, 7 j), ou ta status line existante ;
- envoie les pourcentages au relais en arrière-plan, au plus une fois par minute quand ils changent, et au moins toutes les 15 minutes pendant que Claude Code tourne.

Plusieurs abonnements : un profil par compte Claude (« Perso », « Pro »…), choisi à la configuration du script sur chaque ordinateur.

### ChatGPT
Dans l'espace du site, suivre la section **Suivre ChatGPT** : installer Codex, `codex login` avec le compte ChatGPT, puis le script `widget-claude-chatgpt` (`.ps1` ou `.sh`).
- La configuration fait un premier relevé et affiche les chiffres envoyés. `-Planifier` (Windows) ou `--planifier` (Linux, macOS) le répète toutes les 15 minutes, `-Deplanifier` ou `--deplanifier` l'arrête.
- Aucun message n'est envoyé à ChatGPT et le script ne lit pas la connexion ChatGPT : c'est Codex qui répond.
- Certains forfaits n'ont pas de fenêtre de 5 heures : seule la semaine s'affiche alors.
- Rien à ajouter sur GitHub : ni secret, ni variable. La base est mise à jour par la migration `003_plusieurs_ia` au déploiement.

## 4. Téléphone
1. Télécharger l'APK : sur le téléphone, se connecter au site puis bouton **Télécharger l'application** (section « 2. Sur le téléphone »). Chaque déploiement y dépose la dernière version compilée. Autre possibilité : onglet Actions → dernier run de **Application Android** → artefact `widget-claude-apk`.
2. L'installer (autoriser l'installation depuis cette source).
3. Dans l'application : adresse du site et jeton « Téléphone », puis l'une des quatre tailles de widget (1×1, 2×1, 1×2, 2×2).
4. À l'ajout, un écran de réglages s'ouvre : style (texte, barres, jauge simple, jauge double ; selon la taille), seuil affiché, disposition des anneaux de la jauge double (automatique, côte à côte ou imbriqués), IA (dès qu'il y en a plusieurs), profil et fond (sombre, clair, transparent ou couleurs du fond d'écran). Pour les changer ensuite : appui long sur le widget (Android 12 et plus) ou bouton *Régler* dans l'application. Un « ⚠ » signale des chiffres vieux de plus d'une heure.

Le widget se met à jour toutes les 15 minutes (minimum Android) et avec son bouton d'actualisation.

### Alertes de seuil
Dans l'application, carte **Alertes** : activer l'interrupteur, puis autoriser les notifications quand Android le demande. Deux seuils se règlent pour la fenêtre de 5 heures et deux pour la semaine (70 % et 90 % au départ, de 10 à 95 %). Mettre les deux curseurs au même endroit donne une seule alerte.

- Chaque seuil n'envoie qu'une notification par fenêtre. Si les deux sont franchis d'un coup, seul le plus haut est signalé. La notification disparaît à la remise à zéro.
- L'alerte dépend du dernier chiffre connu : jusqu'à 45 minutes de retard avec le relevé programmé (30 minutes, plus 15 minutes côté téléphone), parfois davantage si Android met l'application en veille.
- Pour essayer : descendre le premier seuil sous la consommation actuelle, puis toucher **Actualiser**.

## 5. Relevé programmé (facultatif)
Sans session Claude Code ouverte, les chiffres ne bougent pas, même si tu utilises Claude sur le web, sur mobile ou dans l'application de bureau. Le relevé programmé comble ce vide : toutes les 30 minutes, la tâche cron Hostinger (section 2, étape 8) lance un workflow GitHub qui fait un appel minuscule à Claude Code (environ 600 tokens Haiku), lit les seuils de l'abonnement et les envoie au site.

Le planning `schedule` de GitHub Actions n'est pas utilisé : il ne s'est jamais déclenché sur ce dépôt (seuls les lancements manuels passaient). Le site lance donc lui-même chaque workflow par l'API GitHub (`workflow_dispatch`), avec un jeton GitHub limité au dépôt concerné, gardé chiffré en base (AES-256-GCM, clé dans `storage/app/cle-secrets.key` sur le serveur, créée au premier usage). Si ce fichier est perdu, chaque compte doit simplement enregistrer de nouveau son jeton.

### Pour ton propre relevé (ce dépôt)
1. Sur ton ordinateur : `claude setup-token`, puis copier le jeton affiché (valable un an).
2. Sur le site : créer un jeton « GitHub » dans ton espace.
3. **Settings → Secrets and variables → Actions** du dépôt :

| Type | Nom | Valeur |
|---|---|---|
| Secret | `CLAUDE_CODE_OAUTH_TOKEN` | Jeton de l'étape 1 |
| Secret | `WIDGET_TOKEN` | Jeton de l'étape 2 (`wc_…`) |
| Variable | `WIDGET_URL` | Adresse du site, ex. `https://widget.mkdevstudio.fr` |
| Variable | `WIDGET_PROFILE` | Facultatif : profil à mettre à jour (par défaut `Principal`, le même que la status line) |
| Variable | `RELEVE_ACTIF` | `true` pour activer le relevé |

4. Créer un [jeton GitHub à accès précis](https://github.com/settings/personal-access-tokens/new) : *Repository access → Only select repositories* avec ce dépôt seul, *Permissions → Actions : Read and write*.
5. Dans ton espace du site, « Mes relevés » : dépôt `MkDevStudio38/WidgetClaude`, fichier `releve-consommation.yml`, et le jeton de l'étape 4. Le site vérifie l'accès avant d'enregistrer.
6. **Lancer maintenant** pour un premier essai.

### Pour un invité
Le workflow de ce dépôt tourne avec ton abonnement, il ne sert qu'à toi. Chaque invité suit le pas à pas « 3. Relevé programmé » de son espace : un dépôt GitHub privé à lui, deux secrets, un fichier `.github/workflows/releve.yml` à copier (l'adresse du site y est déjà remplie), un jeton GitHub limité à ce dépôt, puis le formulaire « Mes relevés ». Son jeton d'abonnement Claude reste dans son GitHub ; le site ne garde que le jeton GitHub, qui ne peut que lancer le relevé.

À savoir :
- Un même relevé n'est pas relancé moins de 25 minutes après le précédent, même si la tâche cron tourne plus souvent.
- Les lancements par l'API ne sont pas concernés par la mise en pause des workflows programmés après 60 jours sans commit.
- Le jeton GitHub expire à la date choisie à sa création : l'espace affiche alors « Jeton GitHub refusé », il suffit d'en enregistrer un nouveau pour le même dépôt.
- Si aucune fenêtre de 5 h n'est en cours, le relevé en ouvre une, comme n'importe quel message.
- Le format lu (`rate_limit_event` de Claude Code) n'est pas documenté : s'il change, le relevé échoue avec un message clair et la status line continue de fonctionner.
