# Wdrożenie na serwer domowy (#29): buduje obraz prod z bieżącego katalogu
# roboczego (także niezacommitowanych zmian), przesyła go przez SSH i uruchamia.
#
# Użycie (PowerShell albo cmd, z katalogu projektu lub dowolnego):
#   powershell -ExecutionPolicy Bypass -File bin\deploy.ps1
#
# Serwer to alias SSH "serwer" z ~/.ssh/config. Na serwerze w ~/batchbook
# leżą compose.yaml (nadpisywany przy każdym wdrożeniu) i .env z APP_SECRET
# (tworzony raz, potem nieruszany). Dane są na wolumenie batchbook_db_data.
# Skrypt instaluje też w crontabie użytkownika linijkę z przypomnieniami
# (README: "Przypomnienia"): usuwa poprzednią z tym samym znacznikiem i dopisuje
# aktualną, więc kolejne wdrożenia jej nie dublują.
#
# Uwaga: komunikaty są bez polskich znaków, bo PowerShell 5.1 czyta plik
# bez BOM jako ANSI.

$ErrorActionPreference = 'Stop'

$Server = 'serwer'
$RemoteDir = 'batchbook'
$Image = 'dziennik-nastawow:prod'
$Url = 'http://192.168.1.12:8080'

$Root = Split-Path $PSScriptRoot -Parent
$Compose = Join-Path $Root 'compose.yaml'
$Tar = Join-Path $env:TEMP 'dziennik-nastawow.tar'

# Przypomnienia codziennie o 7:00 czasu hosta (UTC), wyjscie dopisywane do logu.
# Znacznik na koncu linijki (komentarz powloki) pozwala ja podmienic przy wdrozeniu.
$CronMarker = 'batchbook-reminders'
$CronLine = "0 7 * * * cd ~/$RemoteDir && docker compose exec -T app php bin/console app:reminders:send >> ~/$RemoteDir/reminders.log 2>&1 # $CronMarker"
$CronFileName = 'batchbook-reminders.cron'
$CronFile = Join-Path $env:TEMP $CronFileName

# PowerShell 5.1 nie przerywa skryptu, gdy program zewnętrzny zwróci błąd.
function Invoke-Native {
    param([string]$Exe, [string[]]$Arguments)
    & $Exe @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "Failed ($LASTEXITCODE): $Exe $($Arguments -join ' ')"
    }
}

# Polecenia po stronie serwera; bez cudzysłowów, bo PowerShell 5.1 gubi je
# w argumentach programów zewnętrznych.
$RemoteScript = @(
    'set -e'
    "cd $RemoteDir"
    'docker load -i dziennik-nastawow.tar'
    'rm dziennik-nastawow.tar'
    'test -f .env || (umask 077 && echo APP_SECRET=$(openssl rand -hex 32) > .env)'
    # Compose nie zauważa nowego obrazu pod tym samym tagiem, więc wymuszamy.
    'docker compose up -d --no-build --force-recreate'
    'docker image prune -f > /dev/null'
    # crontab -l bez crontaba i grep bez wynikow koncza sie kodem 1, stad || true.
    "(crontab -l 2>/dev/null | grep -v -F $CronMarker || true; cat $CronFileName) | crontab -"
    "rm $CronFileName"
    'docker compose ps'
) -join '; '

try {
    Write-Host '==> Build image' $Image
    Invoke-Native docker @('compose', '-f', $Compose, 'build')

    Write-Host '==> Save image to' $Tar
    Invoke-Native docker @('save', '-o', $Tar, $Image)

    # Koniec linii LF i bez BOM, bo plik czyta crontab na Linuksie.
    [System.IO.File]::WriteAllText($CronFile, "$CronLine`n", (New-Object System.Text.UTF8Encoding $false))

    Write-Host '==> Upload to' "${Server}:~/$RemoteDir"
    Invoke-Native ssh @($Server, "mkdir -p $RemoteDir")
    Invoke-Native scp @('-q', $Tar, $Compose, $CronFile, "${Server}:$RemoteDir/")

    Write-Host '==> Load and start on server'
    Invoke-Native ssh @($Server, $RemoteScript)
}
finally {
    if (Test-Path $Tar) { Remove-Item $Tar }
    if (Test-Path $CronFile) { Remove-Item $CronFile }
}

Write-Host "==> Deployed: $Url"
