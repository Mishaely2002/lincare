# Starts the local LinCare stack on Windows/XAMPP:
#   Meilisearch, Laravel dev server, queue worker, scheduler, and Tailwind in watch mode.
# Usage (from the project root):  powershell -ExecutionPolicy Bypass -File scripts\dev.ps1
# Requires MySQL running in the XAMPP control panel. Close the opened windows to stop.

$root   = Split-Path -Parent $PSScriptRoot
$php    = 'C:\xampp\php\php.exe'
$tools  = 'C:\xampp\tools'
$key    = (Select-String "$root\.env" -Pattern '^MEILISEARCH_KEY=(.+)$').Matches[0].Groups[1].Value

Start-Process -FilePath "$tools\meilisearch.exe" -WorkingDirectory $tools -ArgumentList @(
    '--master-key', $key, '--db-path', "$tools\meili_data", '--http-addr', '127.0.0.1:7700', '--env', 'development', '--no-analytics')
Start-Process -FilePath $php -WorkingDirectory $root -ArgumentList @('artisan', 'serve', '--host=127.0.0.1', '--port=8000')
Start-Process -FilePath $php -WorkingDirectory $root -ArgumentList @('artisan', 'queue:work', '--tries=3', '--sleep=1')
# Scheduler: re-checks ClickPesa payments and expires unpaid orders every 5 minutes.
Start-Process -FilePath $php -WorkingDirectory $root -ArgumentList @('artisan', 'schedule:work')
Start-Process -FilePath "$tools\tailwindcss.exe" -WorkingDirectory $root -ArgumentList @('-i', 'resources\css\app.css', '-o', 'public\css\app.css', '--watch')

Write-Host 'LinCare is starting:'
Write-Host '  Website     http://127.0.0.1:8000'
Write-Host '  Supermarket http://127.0.0.1:8000/supermarket'
Write-Host '  Admin       http://127.0.0.1:8000/admin'
