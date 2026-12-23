<#
Widget Claude : relevé des seuils ChatGPT sous Windows (PowerShell 5.1 ou 7).
Demande à Codex, connecté au compte ChatGPT, l'état des limites (codex app-server, méthode
account/rateLimits/read) et envoie les pourcentages au site. Aucun message n'est envoyé à ChatGPT,
et la connexion ChatGPT reste gérée par Codex : ce script ne lit jamais son jeton.

  -Configurer    adresse du site, jeton, profil, puis premier relevé
  -Planifier     un relevé toutes les 15 minutes (Planificateur de tâches)
  -Deplanifier   arrête les relevés
  sans option    un relevé
Nécessite Codex : npm install -g @openai/codex, puis codex login.
#>
param(
    [switch]$Configurer,
    [switch]$Planifier,
    [switch]$Deplanifier
)

$ErrorActionPreference = 'Stop'
$ConfigPath = if ($env:WIDGET_CHATGPT_CONFIG) { $env:WIDGET_CHATGPT_CONFIG } else { Join-Path $HOME '.codex\widget-claude-chatgpt.json' }
$TaskName = 'Widget Claude - ChatGPT'
$TimeoutSeconds = 30

function Stop-WithMessage([string]$message) {
    [Console]::Error.WriteLine($message)
    exit 1
}

function ConvertTo-PlainText($secure) {
    return (New-Object System.Net.NetworkCredential('', $secure)).Password
}

if ($Deplanifier) {
    Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false -ErrorAction SilentlyContinue
    Write-Host 'Relevé programmé arrêté.'
    exit 0
}

if ($Planifier) {
    if (-not (Test-Path $ConfigPath)) { Stop-WithMessage 'Lance d''abord ce script avec -Configurer.' }
    # conhost --headless : pas de fenêtre qui apparaît toutes les 15 minutes.
    $arguments = "--headless powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File `"$PSCommandPath`""
    $action = New-ScheduledTaskAction -Execute 'conhost.exe' -Argument $arguments
    $trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 15)
    $settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable `
        -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 5)
    Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Force | Out-Null
    Write-Host 'Relevé programmé toutes les 15 minutes.'
    exit 0
}

if (-not (Get-Command codex -ErrorAction SilentlyContinue)) {
    Stop-WithMessage 'Codex est introuvable. Installe-le (npm install -g @openai/codex), puis lance : codex login'
}

if ($Configurer) {
    $url = (Read-Host 'Adresse du site Widget Claude (ex. https://widget.exemple.fr)').TrimEnd('/')
    $secure = Read-Host 'Jeton (wc_...)' -AsSecureString
    $profil = Read-Host 'Nom du profil (ex. Perso, Pro) [Principal]'
    if ([string]::IsNullOrWhiteSpace($profil)) { $profil = 'Principal' }
    New-Item -ItemType Directory -Force -Path (Split-Path $ConfigPath) | Out-Null
    # Le jeton est chiffré pour le compte Windows courant (DPAPI) : illisible depuis un autre compte.
    [pscustomobject]@{ url = $url; token = (ConvertFrom-SecureString $secure); profile = $profil } |
        ConvertTo-Json | Set-Content -Path $ConfigPath -Encoding UTF8
    Write-Host "Configuration enregistrée dans $ConfigPath. Premier relevé..."
}

if (-not (Test-Path $ConfigPath)) { Stop-WithMessage 'Lance d''abord ce script avec -Configurer.' }
$config = Get-Content $ConfigPath -Raw -Encoding UTF8 | ConvertFrom-Json

# 1. Question à Codex. L'entrée reste ouverte jusqu'à la réponse, sinon Codex s'arrête avant de répondre.
$start = New-Object System.Diagnostics.ProcessStartInfo
if ($env:OS -eq 'Windows_NT') {
    # codex est un fichier .cmd (npm) : il se lance par cmd.exe.
    $start.FileName = $env:ComSpec
    $start.Arguments = '/d /c codex app-server'
} else {
    $start.FileName = 'codex'
    $start.Arguments = 'app-server'
}
$start.UseShellExecute = $false
$start.CreateNoWindow = $true
$start.RedirectStandardInput = $true
$start.RedirectStandardOutput = $true
$start.StandardOutputEncoding = New-Object System.Text.UTF8Encoding $false
$process = [System.Diagnostics.Process]::Start($start)

$answer = $null
try {
    $requests = @(
        '{"id":1,"method":"initialize","params":{"clientInfo":{"name":"widget-claude","title":"Widget Claude","version":"1.0"}}}',
        '{"method":"initialized"}',
        '{"id":2,"method":"account/rateLimits/read"}'
    ) -join "`n"
    $bytes = [System.Text.Encoding]::ASCII.GetBytes($requests + "`n")
    # Flux brut : StandardInput pourrait ajouter une marque d'encodage que Codex refuserait.
    $process.StandardInput.BaseStream.Write($bytes, 0, $bytes.Length)
    $process.StandardInput.BaseStream.Flush()

    $end = (Get-Date).AddSeconds($TimeoutSeconds)
    while (-not $answer) {
        $remaining = [int]($end - (Get-Date)).TotalMilliseconds
        if ($remaining -le 0) { break }
        $read = $process.StandardOutput.ReadLineAsync()
        if (-not $read.Wait($remaining)) { break }
        if ($null -eq $read.Result) { break }
        try { $message = $read.Result | ConvertFrom-Json } catch { continue }
        if ($message.id -eq 2 -and ($message.result -or $message.error)) { $answer = $message }
    }
} finally {
    try { $process.StandardInput.Close() } catch {}
    if (-not $process.WaitForExit(5000)) {
        # cmd.exe a lancé codex : il faut arrêter tout l'arbre.
        if ($env:OS -eq 'Windows_NT') { & taskkill.exe /T /F /PID $process.Id 2>&1 | Out-Null } else { $process.Kill() }
    }
}
if (-not $answer) { Stop-WithMessage 'Codex n''a pas répondu. Vérifie qu''il est à jour (npm install -g @openai/codex).' }
if ($answer.error) { Stop-WithMessage "Codex a refusé la demande : $($answer.error.message). Connecte-toi avec ton compte ChatGPT : codex login" }

# 2. Tri des fenêtres par durée (300 min = 5 h, 10080 min = 7 jours) : leur ordre change selon le forfait.
$limits = $answer.result.rateLimits
if ($answer.result.rateLimitsByLimitId -and $answer.result.rateLimitsByLimitId.codex) { $limits = $answer.result.rateLimitsByLimitId.codex }
$rateLimits = [ordered]@{}
foreach ($window in @($limits.primary, $limits.secondary)) {
    if (-not $window -or -not $window.windowDurationMins) { continue }
    $name = $null
    if ($window.windowDurationMins -ge 240 -and $window.windowDurationMins -le 360) { $name = 'five_hour' }
    if ($window.windowDurationMins -ge 9000 -and $window.windowDurationMins -le 11000) { $name = 'seven_day' }
    if (-not $name) { continue }
    $entry = [ordered]@{ used_percentage = $window.usedPercent }
    if ($window.resetsAt) { $entry.resets_at = $window.resetsAt }
    $rateLimits[$name] = $entry
}
if ($rateLimits.Count -eq 0) { Stop-WithMessage 'Codex ne donne aucune fenêtre de 5 heures ou de 7 jours pour ce compte.' }
$payload = [ordered]@{ provider = 'chatgpt'; profile = $config.profile; rate_limits = $rateLimits } | ConvertTo-Json -Depth 5 -Compress
Write-Host "Relevé : $payload"

# 3. Envoi
$token = ConvertTo-PlainText (ConvertTo-SecureString $config.token)
try {
    Invoke-RestMethod -Method Post -Uri "$($config.url)/api/v1/usage" -Headers @{ Authorization = "Bearer $token" } `
        -ContentType 'application/json; charset=utf-8' -Body ([System.Text.Encoding]::UTF8.GetBytes($payload)) -TimeoutSec 20 | Out-Null
} catch {
    Stop-WithMessage "Le site a refusé l'envoi : $($_.Exception.Message)"
}
Write-Host 'Envoyé au site.'
