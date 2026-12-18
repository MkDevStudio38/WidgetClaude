#!/usr/bin/env bash
# Widget Claude : relevé programmé des seuils 5 h et 7 jours, sans session Claude Code ouverte.
# Fait un appel minuscule à Claude Code (Haiku, sans outils, instructions d'une phrase : environ 600 tokens),
# lit l'état des seuils que Claude Code reçoit avec la réponse (événement rate_limit_event du format
# stream-json) et l'envoie au relais, comme le fait la status line.
#
# Variables d'environnement :
#   WIDGET_URL               adresse du site, ex. https://widget.mkdevstudio.fr
#   WIDGET_TOKEN             jeton d'accès wc_… créé dans l'espace du site
#   WIDGET_PROFILE           profil (facultatif, « Principal » par défaut : le même que la status line)
#   CLAUDE_CODE_OAUTH_TOKEN  jeton longue durée de l'abonnement, créé avec « claude setup-token »
# Nécessite : claude (Claude Code), curl, jq. Utilisé par .github/workflows/releve-consommation.yml.
#
# Attention : si aucune fenêtre de 5 h n'est en cours, cet appel en ouvre une, comme tout message.

set -euo pipefail
: "${WIDGET_URL:?WIDGET_URL manquant}" "${WIDGET_TOKEN:?WIDGET_TOKEN manquant}"
for tool in claude curl jq; do
    command -v "$tool" >/dev/null 2>&1 || { echo "Outil manquant : $tool" >&2; exit 1; }
done

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$work"

# Dossier vide, aucun outil, instructions remplacées : l'appel le plus léger possible.
claude -p "ok" --model haiku --tools "" --system-prompt "Réponds seulement ok." \
    --strict-mcp-config --no-session-persistence --output-format stream-json --verbose < /dev/null > sortie.jsonl

if jq -e 'select(.type == "result") | .is_error == true' sortie.jsonl >/dev/null 2>&1; then
    echo "Claude Code a renvoyé une erreur :" >&2
    jq -r 'select(.type == "result") | .result' sortie.jsonl >&2
    exit 1
fi

# Dernier état des fenêtres. utilization est une fraction (0,27 = 27 %), resetsAt en secondes Unix.
payload=$(jq -sc --arg profile "${WIDGET_PROFILE:-Principal}" '
    [ .[] | select(.type == "rate_limit_event") | .rate_limit_info.unifiedWindows // empty ] | last // {}
    | { profile: $profile,
        rate_limits: (
          with_entries(select(.key == "five_hour" or .key == "seven_day")
                       | select(.value.utilization != null and .value.resetsAt != null)
                       | .value = { used_percentage: ((.value.utilization * 10000 | round) / 100),
                                    resets_at: (.value.resetsAt | floor) })) }
    | select(.rate_limits != {})' sortie.jsonl)

if [ -z "$payload" ]; then
    echo "Aucun état des seuils dans la réponse de Claude Code : rien n'est envoyé." >&2
    echo "Abonnement Pro, Max ou Ultra requis ; le format de Claude Code a peut-être changé." >&2
    exit 1
fi
echo "Relevé : $payload"

code=$(printf 'header = "Authorization: Bearer %s"\n' "$WIDGET_TOKEN" \
    | curl -s -o reponse.txt -w '%{http_code}' --max-time 20 -K - -H 'Content-Type: application/json' \
        --data-binary "$payload" "${WIDGET_URL%/}/api/v1/usage")
if [ "$code" != "200" ]; then
    echo "Le site a refusé l'envoi (code HTTP $code) : $(head -c 300 reponse.txt)" >&2
    exit 1
fi
echo "Envoyé au site."
