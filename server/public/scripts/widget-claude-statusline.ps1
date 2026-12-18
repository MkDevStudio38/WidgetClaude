<#
Widget Claude : script de status line pour Claude Code sous Windows (PowerShell 5.1 ou 7).
Claude Code lui passe en JSON (entrée standard) l'état de la session, dont les seuils 5 h et 7 jours
(rate_limits, abonnements Pro, Max et Ultra). Le script affiche une ligne courte et envoie les pourcentages
au relais Widget Claude dans un processus séparé, sans bloquer Claude Code.

Installation :
  powershell -NoProfile -ExecutionPolicy Bypass -File "$HOME\.claude\widget-claude-statusline.ps1" -Configurer
Puis dans %USERPROFILE%\.claude\settings.json :
  "statusLine": { "type": "command", "command": "powershell -NoProfile -ExecutionPolicy Bypass -File C:/Users/TON_NOM/.claude/widget-claude-statusline.ps1" }
#>
param(
    [switch]$Configurer,
    [string]$Envoyer = ''
)

$ErrorActionPreference = 'SilentlyContinue'
$ConfigPath = if ($env:WIDGET_CLAUDE_CONFIG) { $env:WIDGET_CLAUDE_CONFIG } else { Join-Path $HOME '.claude\widget-claude.json' }
$StatePath = [IO.Path]::ChangeExtension($ConfigPath, '.state')
$MinInterval = 60
$Heartbeat = 900

function Read-Config {
    if (Test-Path $ConfigPath) { return Get-Content $ConfigPath -Raw | ConvertFrom-Json }
    return $null
}

if ($Configurer) {
    $ErrorActionPreference = 'Stop'
    $url = (Read-Host 'Adresse du site Widget Claude (ex. https://widget.exemple.fr)').TrimEnd('/')
    $secure = Read-Host 'Jeton (wc_...)' -AsSecureString
    $token = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure))
    $profil = Read-Host 'Nom du profil (ex. Perso, Pro) [Principal]'
    if ([string]::IsNullOrWhiteSpace($profil)) { $profil = 'Principal' }
    New-Item -ItemType Directory -Force -Path (Split-Path $ConfigPath) | Out-Null
    # Le jeton est chiffré pour le compte Windows courant (DPAPI) : illisible depuis un autre compte.
    $protected = ConvertFrom-SecureString (ConvertTo-SecureString $token -AsPlainText -Force)
    [pscustomobject]@{ url = $url; token = $protected; profile = $profil } | ConvertTo-Json | Set-Content -Path $ConfigPath -Encoding UTF8
    try {
        Invoke-RestMethod -Uri "$url/api/v1/usage" -Headers @{ Authorization = "Bearer $token" } -TimeoutSec 10 | Out-Null
        Write-Host "Connexion réussie. Configuration enregistrée dans $ConfigPath."
    } catch {
        Write-Host "Configuration enregistrée dans $ConfigPath, mais le test de connexion a échoué : $($_.Exception.Message)"
    }
    exit 0
}

function Get-Token($config) {
    $secure = ConvertTo-SecureString $config.token
    return [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure))
}

# Processus séparé lancé par le mode normal : envoie le fichier puis le supprime.
if ($Envoyer -ne '') {
    $config = Read-Config
    if ($config -and (Test-Path $Envoyer)) {
        $body = [IO.File]::ReadAllBytes($Envoyer)
        try {
            Invoke-RestMethod -Method Post -Uri "$($config.url)/api/v1/usage" -Headers @{ Authorization = "Bearer $(Get-Token $config)" } `
                -ContentType 'application/json; charset=utf-8' -Body $body -TimeoutSec 10 | Out-Null
        } catch {}
        Remove-Item $Envoyer -Force
    }
    exit 0
}

$raw = [Console]::In.ReadToEnd()
$data = $raw | ConvertFrom-Json
if (-not $data) { exit 0 }

# 1. Affichage
$parts = @()
if ($data.model.display_name) { $parts += $data.model.display_name }
if ($null -ne $data.rate_limits.five_hour.used_percentage) { $parts += ('5h {0} %' -f [math]::Floor($data.rate_limits.five_hour.used_percentage)) }
if ($null -ne $data.rate_limits.seven_day.used_percentage) { $parts += ('7j {0} %' -f [math]::Floor($data.rate_limits.seven_day.used_percentage)) }
Write-Output ($parts -join ' · ')

# 2. Envoi au relais
$config = Read-Config
if (-not $config -or -not $config.url) { exit 0 }
$five = $data.rate_limits.five_hour
$seven = $data.rate_limits.seven_day
if (-not $five -and -not $seven) { exit 0 }

$limits = [ordered]@{}
if ($five) { $limits.five_hour = [ordered]@{ used_percentage = $five.used_percentage; resets_at = $five.resets_at } }
if ($seven) { $limits.seven_day = [ordered]@{ used_percentage = $seven.used_percentage; resets_at = $seven.resets_at } }
$payload = [ordered]@{
    profile = $config.profile
    rate_limits = $limits
    context_window = [ordered]@{ total_input_tokens = $data.context_window.total_input_tokens; total_output_tokens = $data.context_window.total_output_tokens }
    cost = [ordered]@{ total_cost_usd = $data.cost.total_cost_usd }
    model = [ordered]@{ display_name = $data.model.display_name }
    version = $data.version
}

$key = "$($five.used_percentage)|$($seven.used_percentage)|$($five.resets_at)"
$now = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds()
$lastKey = ''; $lastTime = 0
if (Test-Path $StatePath) {
    $state = Get-Content $StatePath
    $lastKey = $state[0]; $lastTime = [long]$state[1]
}
$elapsed = $now - $lastTime
if ((($key -ne $lastKey) -and ($elapsed -ge $MinInterval)) -or ($elapsed -ge $Heartbeat)) {
    Set-Content -Path $StatePath -Value @($key, $now)
    $tmp = [IO.Path]::GetTempFileName()
    [IO.File]::WriteAllText($tmp, ($payload | ConvertTo-Json -Depth 5 -Compress), (New-Object Text.UTF8Encoding $false))
    $shell = (Get-Process -Id $PID).Path
    Start-Process -FilePath $shell -WindowStyle Hidden -ArgumentList @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$PSCommandPath`"", '-Envoyer', "`"$tmp`"")
}
exit 0
