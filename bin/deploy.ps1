# Wdrożenie na serwer domowy (#29): buduje obraz prod z bieżącego katalogu
# roboczego (także niezacommitowanych zmian), przesyła go przez SSH i uruchamia.
#
# Użycie (PowerShell albo cmd, z katalogu projektu lub dowolnego):
#   powershell -ExecutionPolicy Bypass -File bin\deploy.ps1
#
# Serwer to alias SSH "serwer" z ~/.ssh/config. Na serwerze w ~/batchbook
# leżą compose.yaml (nadpisywany przy każdym wdrożeniu), app.env z APP_SECRET
# i tailscale.env z pustym TS_AUTHKEY (tworzone raz, potem nieruszane). Dane
# są na wolumenie batchbook_db_data, log aplikacji na batchbook_log_data,
# tożsamość węzła Tailscale na batchbook_tailscale_state; przetrwają wdrożenie.
# Skrypt instaluje też w crontabie użytkownika linijki z przypomnieniami
# (README: "Przypomnienia"), kopią bazy (README: "Kopie zapasowe bazy") i stanem
# usług (README: "Stan usług"): usuwa
# poprzednie z tymi samymi znacznikami i dopisuje aktualne, więc kolejne
# wdrożenia ich nie dublują. Gdy nowy obraz ma migracje do wykonania, przed
# podmianą kontenera robi kopię bazy (bin/backup-db.sh); nieudana kopia
# przerywa wdrożenie, a stary kontener działa dalej.
#
# Uwaga: komunikaty są bez polskich znaków, bo PowerShell 5.1 czyta plik
# bez BOM jako ANSI.

$ErrorActionPreference = 'Stop'

$Server = 'serwer'
$RemoteDir = 'batchbook'
$Image = 'dziennik-nastawow:prod'

$Root = Split-Path $PSScriptRoot -Parent
$Compose = Join-Path $Root 'compose.yaml'
$Tar = Join-Path $env:TEMP 'dziennik-nastawow.tar'
$BackupScript = Join-Path $PSScriptRoot 'backup-db.sh'

# Przypomnienia codziennie o 7:00 czasu hosta (UTC), wyjscie dopisywane do logu.
# Kopia bazy codziennie o 3:00 czasu hosta. Skrypt sam pisze linie do backup.log;
# wyjscie dopisywane tam tez, zeby bylo widac bledy, ktorych skrypt nie zaloguje
# (brak skryptu, brak docker w PATH). Skrypt wtedy nie dubluje swoich linii.
# Stan uslug codziennie o 7:05 czasu hosta (po kopii i przypomnieniach), wyjscie do health.log.
# Znacznik na koncu linijki (komentarz powloki) pozwala ja podmienic przy wdrozeniu.
$CronMarker = 'batchbook-reminders'
$BackupCronMarker = 'batchbook-backup'
$HealthCronMarker = 'batchbook-health'
$CronLines = @(
    "0 7 * * * cd ~/$RemoteDir && docker compose exec -T app php bin/console app:reminders:send >> ~/$RemoteDir/reminders.log 2>&1 # $CronMarker"
    "0 3 * * * sh ~/$RemoteDir/backup-db.sh >> ~/$RemoteDir/backup.log 2>&1 # $BackupCronMarker"
    "5 7 * * * cd ~/$RemoteDir && docker compose exec -T app php bin/console app:health:check >> ~/$RemoteDir/health.log 2>&1 # $HealthCronMarker"
)
$CronFileName = 'batchbook.cron'
$DataVolume = "${RemoteDir}_db_data"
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
    # Najpierw pliki dotenv: bez nich kazde polecenie docker compose konczy sie bledem.
    'test -f app.env || (umask 077 && echo APP_SECRET=$(openssl rand -hex 32) > app.env)'
    # Bez klucza kontener Tailscale czeka na logowanie, a aplikacja dziala; klucz wpisuje wlasciciel (README: "Dostep z internetu").
    'test -f tailscale.env || (umask 077 && echo TS_AUTHKEY= > tailscale.env)'
    # Wolumen z danymi bez dzialajacego kontenera: kopii przed migracjami nie da
    # sie zrobic. Przerywamy przed docker load, zeby tag wskazywal stary obraz
    # i docker compose up -d uruchomil stara wersje.
    "if ! docker compose ps -q app | grep -q . && docker volume inspect $DataVolume > /dev/null 2>&1; then echo ERROR: volume $DataVolume exists but the app container is not running, so the database cannot be backed up before migrations. Start the old version on the server: cd ~/$RemoteDir, docker compose up -d. Then deploy again.; exit 1; fi"
    'docker load -i dziennik-nastawow.tar'
    'rm dziennik-nastawow.tar'
    # Kopia przed migracjami: nowy obraz sprawdza baze na wolumenie produkcyjnym.
    # Bez dzialajacego kontenera jest tu tylko pierwsze wdrozenie (brak wolumenu,
    # sprawdzone wyzej), wiec nie ma czego kopiowac.
    # Nieudana kopia konczy skrypt (set -e) przed podmiana kontenera.
    'if docker compose ps -q app | grep -q .; then if docker compose run --rm --no-deps -T app php bin/console doctrine:migrations:up-to-date; then echo No new migrations, no backup; else echo New migrations, backup first; sh backup-db.sh; fi; else echo First deploy, no backup; fi'
    # Compose nie zauważa nowego obrazu pod tym samym tagiem, więc wymuszamy.
    'docker compose up -d --no-build --force-recreate'
    'docker image prune -f > /dev/null'
    # crontab -l bez crontaba i grep bez wynikow koncza sie kodem 1, stad || true.
    "(crontab -l 2>/dev/null | grep -v -F -e $CronMarker -e $BackupCronMarker -e $HealthCronMarker || true; cat $CronFileName) | crontab -"
    "rm $CronFileName"
    'docker compose ps'
    # Adres z Funnela, nie ze skryptu: nazwa tailnetu nie trafia do repozytorium. Bez zalogowanego Tailscale tylko ostrzezenie.
    'docker compose exec -T tailscale tailscale funnel status || echo WARNING: Tailscale Funnel not running, see README: Dostep z internetu'
) -join '; '

try {
    Write-Host '==> Build image' $Image
    Invoke-Native docker @('compose', '-f', $Compose, 'build')

    Write-Host '==> Save image to' $Tar
    Invoke-Native docker @('save', '-o', $Tar, $Image)

    # Koniec linii LF i bez BOM, bo plik czyta crontab na Linuksie.
    [System.IO.File]::WriteAllText($CronFile, (($CronLines -join "`n") + "`n"), (New-Object System.Text.UTF8Encoding $false))

    Write-Host '==> Upload to' "${Server}:~/$RemoteDir"
    Invoke-Native ssh @($Server, "mkdir -p $RemoteDir")
    Invoke-Native scp @('-q', $Tar, $Compose, $CronFile, $BackupScript, "${Server}:$RemoteDir/")

    Write-Host '==> Load and start on server'
    Invoke-Native ssh @($Server, $RemoteScript)
}
finally {
    if (Test-Path $Tar) { Remove-Item $Tar }
    if (Test-Path $CronFile) { Remove-Item $CronFile }
}

Write-Host '==> Deployed, address: see Funnel status above'
