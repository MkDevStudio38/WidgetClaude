#!/usr/bin/env bash
# Widget Claude : script de status line pour Claude Code.
# Claude Code lui passe en JSON (entrée standard) l'état de la session, dont les seuils 5 h et 7 jours
# (rate_limits, abonnements Pro, Max et Ultra). Le script affiche une ligne courte, ou celle de ta status line
# existante, et envoie les pourcentages au relais Widget Claude, en arrière-plan, sans jamais bloquer Claude Code.
#
# Installation : ~/.claude/widget-claude-statusline.sh --configurer
# Puis dans ~/.claude/settings.json :
#   "statusLine": { "type": "command", "command": "~/.claude/widget-claude-statusline.sh" }
# Nécessite : bash, curl, jq.

set -u
CONFIG="${WIDGET_CLAUDE_CONFIG:-$HOME/.claude/widget-claude.conf}"
STATE="${CONFIG%.conf}.state"
MIN_INTERVAL=60       # secondes minimum entre deux envois quand les chiffres changent
HEARTBEAT=900         # un envoi au moins toutes les 15 min pendant qu'on utilise Claude Code

read_conf() { [ -f "$CONFIG" ] && sed -n "s/^$1=//p" "$CONFIG" | head -n 1; }

configurer() {
    command -v jq >/dev/null 2>&1 || { echo "jq est requis (ex. sudo apt install jq, brew install jq)."; exit 1; }
    command -v curl >/dev/null 2>&1 || { echo "curl est requis."; exit 1; }
    local url token profile wrapped
    read -r -p "Adresse du site Widget Claude (ex. https://widget.exemple.fr) : " url
    url="${url%/}"
    read -r -s -p "Jeton (wc_…) : " token; echo
    read -r -p "Nom du profil (ex. Perso, Pro) [Principal] : " profile
    profile="${profile:-Principal}"
    read -r -p "Commande de ta status line existante, à afficher à la place de la ligne par défaut (vide si aucune) : " wrapped
    mkdir -p "$(dirname "$CONFIG")"
    umask 077
    printf 'URL=%s\nTOKEN=%s\nPROFILE=%s\nWRAPPED_COMMAND=%s\n' "$url" "$token" "$profile" "$wrapped" > "$CONFIG"
    chmod 600 "$CONFIG"
    local code
    code=$(printf 'header = "Authorization: Bearer %s"\n' "$token" | curl -s -o /dev/null -w '%{http_code}' -K - --max-time 10 "$url/api/v1/usage")
    if [ "$code" = "200" ]; then
        echo "Connexion réussie. Configuration enregistrée dans $CONFIG."
    else
        echo "Configuration enregistrée dans $CONFIG, mais le test de connexion a échoué (code HTTP $code). Vérifie l'adresse et le jeton."
    fi
    exit 0
}

[ "${1:-}" = "--configurer" ] && configurer

input=$(cat)
URL=$(read_conf URL); TOKEN=$(read_conf TOKEN); PROFILE=$(read_conf PROFILE); WRAPPED=$(read_conf WRAPPED_COMMAND)

# 1. Affichage
if [ -n "$WRAPPED" ]; then
    printf '%s' "$input" | bash -c "$WRAPPED"
elif command -v jq >/dev/null 2>&1; then
    printf '%s' "$input" | jq -r '
        [ (.model.display_name // empty),
          (if .rate_limits.five_hour.used_percentage != null then "5h \(.rate_limits.five_hour.used_percentage | floor) %" else empty end),
          (if .rate_limits.seven_day.used_percentage != null then "7j \(.rate_limits.seven_day.used_percentage | floor) %" else empty end)
        ] | join(" · ")' 2>/dev/null
else
    echo "Widget Claude : installe jq"
fi

# 2. Envoi au relais (seulement si configuré et si Claude Code fournit les seuils)
[ -n "$URL" ] && [ -n "$TOKEN" ] && command -v jq >/dev/null 2>&1 && command -v curl >/dev/null 2>&1 || exit 0
payload=$(printf '%s' "$input" | jq -c --arg profile "${PROFILE:-Principal}" '
    select(.rate_limits.five_hour != null or .rate_limits.seven_day != null)
    | { profile: $profile,
        rate_limits: { five_hour: (.rate_limits.five_hour // null | if . then {used_percentage, resets_at} else null end),
                       seven_day: (.rate_limits.seven_day // null | if . then {used_percentage, resets_at} else null end) },
        context_window: { total_input_tokens: .context_window.total_input_tokens, total_output_tokens: .context_window.total_output_tokens },
        cost: { total_cost_usd: .cost.total_cost_usd },
        model: { display_name: .model.display_name },
        version: .version }
    | .rate_limits |= with_entries(select(.value != null))' 2>/dev/null)
[ -n "$payload" ] || exit 0

key=$(printf '%s' "$payload" | jq -r '[.rate_limits.five_hour.used_percentage, .rate_limits.seven_day.used_percentage, .rate_limits.five_hour.resets_at] | map(tostring) | join("|")')
now=$(date +%s)
last_key=""; last_time=0
if [ -f "$STATE" ]; then
    last_key=$(sed -n 1p "$STATE"); last_time=$(sed -n 2p "$STATE"); last_time=${last_time:-0}
fi
elapsed=$((now - last_time))
if { [ "$key" != "$last_key" ] && [ "$elapsed" -ge "$MIN_INTERVAL" ]; } || [ "$elapsed" -ge "$HEARTBEAT" ]; then
    printf '%s\n%s\n' "$key" "$now" > "$STATE"
    tmp=$(mktemp "${TMPDIR:-/tmp}/widget-claude.XXXXXX") || exit 0
    printf '%s' "$payload" > "$tmp"
    # En arrière-plan : Claude Code annule le script s'il dure, l'envoi ne doit pas le ralentir.
    # Le jeton passe par l'entrée standard de curl (-K -), pas par la ligne de commande visible dans ps.
    ( printf 'header = "Authorization: Bearer %s"\n' "$TOKEN" \
        | curl -s -o /dev/null --max-time 10 -K - -H 'Content-Type: application/json' --data-binary "@$tmp" "$URL/api/v1/usage"
      rm -f "$tmp" ) >/dev/null 2>&1 &
    disown 2>/dev/null || true
fi
exit 0
