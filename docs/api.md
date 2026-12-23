# API du relais

Authentification : en-tête `Authorization: Bearer wc_…` (ou `X-Api-Key: wc_…`). Les jetons se créent dans l'espace de chaque compte ; seule leur empreinte SHA-256 est stockée.

## POST /api/v1/usage
Envoyé par les scripts (status line de Claude Code, relevés Claude et ChatGPT). Corps JSON (sous-ensemble du JSON que Claude Code passe à la status line) :

```json
{
  "provider": "claude",
  "profile": "Perso",
  "rate_limits": {
    "five_hour": { "used_percentage": 23.5, "resets_at": 1738425600 },
    "seven_day": { "used_percentage": 41.2, "resets_at": 1738857600 }
  },
  "context_window": { "total_input_tokens": 15500, "total_output_tokens": 1200 },
  "cost": { "total_cost_usd": 0.42 },
  "model": { "display_name": "Opus" },
  "version": "2.1.300"
}
```

`provider` : `claude` (par défaut) ou `chatgpt`. La liste est dans `server/src/Service/Provider.php`.

Au moins une des deux fenêtres est requise. `resets_at` est en secondes Unix. 10 profils au maximum par compte. Une ligne par IA et par profil, écrasée à chaque envoi : pas d'historique.

Réponses : `200 {"ok":true,"provider":"claude","profile":"Perso"}`, `401` jeton invalide, `413` corps trop gros, `422` données invalides (message dans `error`).

## GET /api/v1/usage?providers=all
Lu par l'application Android. Sans `providers=all`, seuls les profils Claude sont renvoyés : les premières versions de l'application ne distinguent pas les IA.

```json
{
  "server_time": 1797515518,
  "profiles": [
    {
      "provider": "claude",
      "provider_label": "Claude",
      "profile": "Perso",
      "five_hour": { "used_percentage": 73.5, "resets_at": 1797519116 },
      "seven_day": { "used_percentage": 41.2, "resets_at": 1797915516 },
      "session": { "cost_usd": 0.42, "context_tokens": 16700, "model": "Opus" },
      "client_version": "2.1.300",
      "received_at": 1797515516
    }
  ]
}
```
