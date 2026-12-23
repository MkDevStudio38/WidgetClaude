# Widget Claude

Application Android avec un widget d'écran d'accueil qui affiche la consommation de tes IA (Claude, ChatGPT) : seuil de la fenêtre de 5 heures, seuil hebdomadaire et heures de remise à zéro, pour un ou plusieurs abonnements.

## D'où viennent les chiffres
### Claude
Il n'existe pas d'API officielle qui donne les seuils d'un abonnement Claude. La seule source officielle est le JSON que **Claude Code** passe à sa [status line](https://code.claude.com/docs/en/statusline) (`rate_limits.five_hour` et `rate_limits.seven_day`, abonnements Pro, Max et Ultra).

```
Claude Code (ordinateur) ──status line──▶ relais PHP (Hostinger) ◀──lecture── application Android + widget
```

Limite : les chiffres sont mis à jour quand Claude Code répond. L'usage fait sur claude.ai ou l'application mobile Claude apparaît à la réponse suivante de Claude Code.

### ChatGPT
[Codex](https://github.com/openai/codex), connecté au compte ChatGPT, donne l'état des limites sans envoyer de message (`codex app-server`, méthode `account/rateLimits/read`). Un script le demande toutes les 15 minutes et envoie les pourcentages au relais. Sur Plus, Pro et Business, Codex et ChatGPT [partagent la même allocation](https://learn.chatgpt.com/docs/pricing). Limite : l'ordinateur doit être allumé.

### Gemini
Pas suivi : aucun accès autorisé aux chiffres de l'application Gemini n'a été trouvé (décembre 2026).

### Ajouter une IA
Une ligne dans `server/src/Service/Provider.php` et un script qui envoie ses chiffres à l'API. L'application Android reçoit le nom de l'IA par l'API.

## Contenu
| Dossier | Rôle |
|---|---|
| `server/` | Relais PHP 8.2 / MySQL : API, espace personnel (jetons, consommation), administration (invitations, comptes, pages, logo, favicon). Inscription uniquement sur invitation. |
| `server/public/scripts/` | Scripts pour Claude Code (status line, relevé) et pour ChatGPT (Bash et PowerShell). |
| `android/` | Application Kotlin (Jetpack Compose) et widget Jetpack Glance. |
| `docs/` | [Installation et déploiement](docs/installation.md), [API](docs/api.md). |

## Développement local
Relais : `cd server && composer install && cp .env.example .env` (adapter), `php bin/migrate.php`, `php bin/create-admin.php email "Nom"`, puis `php -S localhost:8000 -t public public/index.php`. Tests : `vendor/bin/phpunit` (avec `TEST_DB_HOST` pour les tests d'intégration).

Android : `cd android && ./gradlew assembleDebug testDebugUnitTest` (JDK 17 ou plus récent, SDK Android avec la plateforme 37.2).
