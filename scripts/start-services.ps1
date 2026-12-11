# LinCare background services for Windows/XAMPP (production-style, no console windows):
#   Meilisearch (search engine), queue worker (search sync, imports, emails), the scheduler and Reverb (live maps).
# Safe to run any time: it only starts what is not already running, so it doubles as a watchdog.
# Installed as the "LinCare Services" scheduled task (at logon + every 5 minutes).
# Usage: powershell -ExecutionPolicy Bypass -File scripts\start-services.ps1

$ErrorActionPreference = 'Stop'
$root      = Split-Path -Parent $PSScriptRoot
$php       = 'C:\Program Files\xamp\php\php.exe'
$meili     = 'C:\xampp\tools\meilisearch.exe'
$meiliData = 'C:\xampp\tools\meili_data'
$logDir    = Join-Path $env:LOCALAPPDATA 'LinCare'
New-Item -ItemType Directory -Force $logDir | Out-Null

function Get-EnvValue([string]$name) {
    $line = Select-String -Path "$root\.env" -Pattern "^$name=(.*)$" | Select-Object -First 1
    if ($line) { $line.Matches[0].Groups[1].Value.Trim('"') } else { $null }
}
function Test-Running([string]$exe, [string]$pattern) {
    [bool](Get-CimInstance Win32_Process -Filter "Name='$exe'" -ErrorAction SilentlyContinue |
        Where-Object { $_.CommandLine -like $pattern })
}
function Write-Log([string]$msg) { "$(Get-Date -Format s)  $msg" | Add-Content "$logDir\services.log" }

# 1. Meilisearch — the master key comes from .env and never leaves the server.
$key = Get-EnvValue 'MEILISEARCH_KEY'
$hostUrl = (Get-EnvValue 'MEILISEARCH_HOST'); if (-not $hostUrl) { $hostUrl = 'http://127.0.0.1:7700' }
$addr = ([Uri]$hostUrl).Authority
if ((Get-EnvValue 'SCOUT_DRIVER') -eq 'meilisearch' -and -not (Test-Running 'meilisearch.exe' '*')) {
    if (-not $key -or $key.Length -lt 16) { Write-Log 'MEILISEARCH_KEY missing or shorter than 16 characters; Meilisearch not started.' }
    else {
        # Passed through the environment (inherited by the child), so the key never shows in process listings.
        $env:MEILI_MASTER_KEY = $key
        Start-Process $meili -WorkingDirectory (Split-Path $meili) -WindowStyle Hidden `
            -RedirectStandardError "$logDir\meilisearch.log" -RedirectStandardOutput "$logDir\meilisearch.out.log" `
            -ArgumentList '--db-path', "`"$meiliData`"", '--http-addr', $addr, '--env', 'production', '--no-analytics'
        Remove-Item Env:MEILI_MASTER_KEY
        Write-Log "Meilisearch started on $addr"
    }
}

# 2. Queue worker — search index sync (with retries), product imports, emails.
if (-not (Test-Running 'php.exe' '*artisan queue:work*')) {
    Start-Process $php -WorkingDirectory $root -WindowStyle Hidden `
        -ArgumentList 'artisan', 'queue:work', '--sleep=2', '--tries=3', '--timeout=1800', '--max-time=3600'
    Write-Log 'Queue worker started'
}

# 3. Scheduler — unpaid-order expiry, daily report, hourly search ranking refresh, nightly index rebuild.
if (-not (Test-Running 'php.exe' '*artisan schedule:work*')) {
    Start-Process $php -WorkingDirectory $root -WindowStyle Hidden -ArgumentList 'artisan', 'schedule:work'
    Write-Log 'Scheduler started'
}

# 4. Reverb WebSocket server - instant delivery-map updates (maps fall back to polling if it is down).
if ((Get-EnvValue 'BROADCAST_CONNECTION') -eq 'reverb' -and -not (Test-Running 'php.exe' '*artisan reverb:start*')) {
    Start-Process $php -WorkingDirectory $root -WindowStyle Hidden -ArgumentList 'artisan', 'reverb:start'
    Write-Log 'Reverb WebSocket server started'
}