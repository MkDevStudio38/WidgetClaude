#!/usr/bin/env bash
# Widget Claude : relevé des seuils ChatGPT (Linux et macOS).
# Demande à Codex, connecté au compte ChatGPT, l'état des limites (codex app-server, méthode
# account/rateLimits/read) et envoie les pourcentages au site. Aucun message n'est envoyé à ChatGPT,
# et la connexion ChatGPT reste gérée par Codex : ce script ne lit jamais son jeton.
#
#   widget-claude-chatgpt.sh --configurer    adresse du site, jeton, profil, puis premier relevé
#   widget-claude-chatgpt.sh --planifier     un relevé toutes les 15 minutes (crontab)
#   widget-claude-chatgpt.sh --deplanifier   arrête les relevés
#   widget-claude-chatgpt.sh                 un relevé
# Nécessite : bash, curl, jq, codex (npm install -g @openai/codex, puis codex login).

set -u
CONFIG="${WIDGET_CHATGPT_CONFIG:-$HOME/.codex/widget-claude-chatgpt.conf}"
TIMEOUT=30            # secondes d'attente maximum de la réponse de Codex
MARK="# widget-claude-chatgpt"

read_conf() { [ -f "$CONFIG" ] && sed -n "s/^$1=//p" "$CONFIG" | head -n 1; }
fail() { echo "$1" >&2; exit 1; }

need_tools() {
    command -v curl >/dev/null 2>&1 || fail "curl est requis."
    command -v jq >/dev/null 2>&1 || fail "jq est requis (ex. sudo apt install jq, brew install jq)."
    command -v codex >/dev/null 2>&1 || fail "Codex est introuvable. Installe-le (npm install -g @openai/codex), puis lance : codex login"
}

configurer() {
    need_tools
    local url token profile
    read -r -p "Adresse du site Widget Claude (ex. https://widget.exemple.fr) : " url
    url="${url%/}"
    read -r -s -p "Jeton (wc_…) : " token; echo
    read -r -p "Nom du profil (ex. Perso, Pro) [Principal] : " profile
    profile="${profile:-Principal}"
    mkdir -p "$(dirname "$CONFIG")"
    # Le PATH est gardé : la tâche planifiée n'a pas celui du terminal et ne trouverait ni codex ni node.
    ( umask 077; printf 'URL=%s\nTOKEN=%s\nPROFILE=%s\nCHEMINS=%s\n' "$url" "$token" "$profile" "$PATH" > "$CONFIG" )
    chmod 600 "$CONFIG"
    echo "Configuration enregistrée dans $CONFIG. Premier relevé…"
}

# Les autres tâches de la crontab, lues en entier avant toute écriture pour ne jamais les perdre.
autres_taches() { crontab -l 2>/dev/null | grep -vF "$MARK"; }

deplanifier() {
    local autres
    autres=$(autres_taches)
    printf '%s' "${autres:+$autres$'\n'}" | crontab -
}

planifier() {
    [ -f "$CONFIG" ] || fail "Lance d'abord : $0 --configurer"
    command -v crontab >/dev/null 2>&1 || fail "crontab est introuvable sur cet ordinateur."
    local script autres
    autres=$(autres_taches)
    script="$(cd "$(dirname "$0")" && pwd)/$(basename "$0")"
    printf '%s%s\n' "${autres:+$autres$'\n'}" "*/15 * * * * \"$script\" >/dev/null 2>&1 $MARK" | crontab - \
        || fail "La tâche n'a pas pu être enregistrée."
    echo "Relevé programmé toutes les 15 minutes."
}

case "${1:-}" in
    --configurer) configurer ;;
    --planifier) planifier; exit 0 ;;
    --deplanifier) deplanifier; echo "Relevé programmé arrêté."; exit 0 ;;
    "") ;;
    *) fail "Option inconnue : $1" ;;
esac

URL=$(read_conf URL); TOKEN=$(read_conf TOKEN); PROFILE=$(read_conf PROFILE); CHEMINS=$(read_conf CHEMINS)
[ -n "$URL" ] && [ -n "$TOKEN" ] || fail "Lance d'abord : $0 --configurer"
[ -n "$CHEMINS" ] && PATH="$PATH:$CHEMINS"
need_tools

# 1. Question à Codex. L'entrée reste ouverte jusqu'à la réponse, sinon Codex s'arrête avant de répondre.
work=$(mktemp -d "${TMPDIR:-/tmp}/widget-claude.XXXXXX") || fail "Dossier temporaire impossible à créer."
codex_pid=""
cleanup() {
    exec 3>&- 2>/dev/null
    [ -n "$codex_pid" ] && kill "$codex_pid" 2>/dev/null
    rm -rf "$work"
}
trap cleanup EXIT
mkfifo "$work/entree"
codex app-server < "$work/entree" > "$work/sortie" 2>/dev/null &
codex_pid=$!
exec 3> "$work/entree"
printf '%s\n' \
    '{"id":1,"method":"initialize","params":{"clientInfo":{"name":"widget-claude","title":"Widget Claude","version":"1.0"}}}' \
    '{"method":"initialized"}' \
    '{"id":2,"method":"account/rateLimits/read"}' >&3

answer=""
end=$(($(date +%s) + TIMEOUT))
while [ -z "$answer" ] && [ "$(date +%s)" -lt "$end" ]; do
    # fromjson? : la dernière ligne peut être encore incomplète.
    answer=$(jq -Rc 'fromjson? | select(.id? == 2 and (has("result") or has("error")))' "$work/sortie" 2>/dev/null | head -n 1)
    [ -n "$answer" ] && break
    kill -0 "$codex_pid" 2>/dev/null || break
    sleep 0.3
done
[ -n "$answer" ] || fail "Codex n'a pas répondu. Vérifie qu'il est à jour (npm install -g @openai/codex)."
error=$(printf '%s' "$answer" | jq -r '.error.message // empty')
[ -z "$error" ] || fail "Codex a refusé la demande : $error. Connecte-toi avec ton compte ChatGPT : codex login"

# 2. Tri des fenêtres par durée (300 min = 5 h, 10080 min = 7 jours) : leur ordre change selon le forfait.
payload=$(printf '%s' "$answer" | jq -c --arg profile "${PROFILE:-Principal}" '
    (.result.rateLimitsByLimitId.codex // .result.rateLimits) as $limits
    | [ $limits.primary, $limits.secondary | select(. != null and .windowDurationMins != null) ] as $windows
    | def window($min; $max):
        [ $windows[] | select(.windowDurationMins >= $min and .windowDurationMins <= $max) ][0]
        | if . == null then null
          else { used_percentage: .usedPercent } + (if .resetsAt == null then {} else { resets_at: .resetsAt } end) end;
    { provider: "chatgpt", profile: $profile,
      rate_limits: ({ five_hour: window(240; 360), seven_day: window(9000; 11000) } | with_entries(select(.value != null))) }
    | select(.rate_limits != {})')
[ -n "$payload" ] || fail "Codex ne donne aucune fenêtre de 5 heures ou de 7 jours pour ce compte."
echo "Relevé : $payload"

# 3. Envoi. Le jeton passe par l'entrée standard de curl, pas par la ligne de commande visible dans ps.
code=$(printf 'header = "Authorization: Bearer %s"\n' "$TOKEN" \
    | curl -s -o "$work/reponse" -w '%{http_code}' --max-time 20 -K - -H 'Content-Type: application/json' \
        --data-binary "$payload" "$URL/api/v1/usage")
[ "$code" = "200" ] || fail "Le site a refusé l'envoi (code HTTP $code) : $(head -c 300 "$work/reponse" 2>/dev/null)"
echo "Envoyé au site."
