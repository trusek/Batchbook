# Wdrożenie na serwer domowy (#29): buduje obraz prod z Wersji, na której tagu
# (vX.Y) stoi HEAD, przesyła go przez SSH i uruchamia. Odmawia, gdy w drzewie są
# niezacommitowane lub nieśledzone zmiany albo HEAD nie ma tagu wersji (#104),
# żeby każdą Wersję z serwera dało się odtworzyć z gita. Obejścia nie ma.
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
# przerywa wdrożenie, a stary kontener działa dalej. Dziennik wdrożeń, usuwanie
# starych obrazów i kroki powrotu są w bin/deployments.sh (#105).
#
# Uwaga: komunikaty są bez polskich znaków, bo PowerShell 5.1 czyta plik
# bez BOM jako ANSI.

$ErrorActionPreference = 'Stop'

$Server = 'serwer'
$RemoteDir = 'batchbook'
$CurrentImage = 'batchbook:prod'

$Root = Split-Path $PSScriptRoot -Parent
$Tar = Join-Path $env:TEMP 'batchbook.tar'
# Pliki commita, z ktorych powstaje obraz.
$Source = Join-Path $env:TEMP 'batchbook-source'
$SourceZip = "$Source.zip"
$Compose = Join-Path $Source 'compose.yaml'
$BackupScript = Join-Path $Source 'bin\backup-db.sh'
$DeploymentsScript = Join-Path $Source 'bin\deployments.sh'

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

function Stop-Deploy {
    param([string[]]$Message)
    Write-Host 'ERROR: deployment refused, nothing was built or uploaded.'
    $Message | ForEach-Object { Write-Host $_ }
    exit 1
}

function Get-ReleaseVersion {
    # --untracked-files jawnie, bo status.showUntrackedFiles=no ukryloby nowe pliki.
    $changes = @(Invoke-Native git @('-C', $Root, 'status', '--porcelain', '--untracked-files=all'))
    if ($changes.Count -gt 0) {
        Stop-Deploy (@('The working tree has uncommitted or untracked files:') + $changes + 'Commit them (or remove them), tag the commit with a version and deploy again.')
    }

    # Najwyzszy numer jest pierwszy, gdy commit ma kilka tagow.
    $tags = @(Invoke-Native git @('-C', $Root, 'tag', '--points-at', 'HEAD', '--sort=-version:refname')) -cmatch '^v[0-9]+\.[0-9]+$'
    if ($tags.Count -eq 0) {
        Stop-Deploy @(
            'The current commit has no version tag vX.Y.'
            'New version: git tag -a vX.Y -m vX.Y, then deploy again.'
            'Existing version: git checkout vX.Y, then deploy again.'
        )
    }

    return $tags[0].Substring(1)
}

$Version = Get-ReleaseVersion
$VersionImage = "batchbook:$Version"
$Revision = Invoke-Native git @('-C', $Root, 'rev-parse', 'HEAD')
$Created = [DateTime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ssZ', [Globalization.CultureInfo]::InvariantCulture)

# Listy migracji trzeba spytac przed startem: potem nie wiadomo, ktore wykonalo to wdrozenie.
# Przy pierwszym wdrozeniu wykonaja sie wszystkie; ls zamiast konsoli, zeby nie zalozyc wolumenu przed startem.
$ListNewMigrations = "docker compose run --rm --no-deps -T app php bin/console doctrine:migrations:list | grep 'not migrated'"
$ListAllMigrations = "docker run --rm $CurrentImage ls migrations"
$JoinNames = "grep -o 'Version[0-9]*' | paste -s -d , -"
# Komunikat kopii ma nazwe pliku takze wtedy, gdy baza sie nie zmienila od najnowszej kopii.
$Backup = "MESSAGE=`$(sh backup-db.sh) || { echo ERROR: backup failed, the old container still runs, deployment of $Version not recorded.; exit 1; }; echo `$MESSAGE; BACKUP=`$(echo `$MESSAGE | grep -o 'app-[0-9-]*[.]db')"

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
    # sie zrobic. Przerywamy przed docker load, zeby :prod wskazywal stary obraz.
    # start, nie up: po nieudanej kopii :prod wskazuje juz nowy obraz, a przed
    # pierwszym wdrozeniem Wersji nie ma go wcale.
    "if ! docker compose ps -q app | grep -q . && docker volume inspect $DataVolume > /dev/null 2>&1; then echo ERROR: volume $DataVolume exists but the app container is not running, so the database cannot be backed up before migrations. Start the old container on the server: cd ~/$RemoteDir, docker compose start app. Then deploy again. If there is no container to start, see README: Dziennik wdrozen.; exit 1; fi"
    # Przed podmiana, bo potem nie wiadomo, co dzialalo. Obraz sprzed Wersji nie ma
    # tej zmiennej, a kontener, ktory nie wstal, nie odpowie: wtedy brak.
    'RUNNING=$(docker compose exec -T app printenv APP_VERSION 2> /dev/null || echo brak)'
    # Od docker load :prod wskazuje nowa Wersje, wiec kroki powrotu sa potrzebne takze po bledzie.
    "trap 'sh deployments.sh return-steps $Version `$RUNNING' EXIT"
    'docker load -i batchbook.tar'
    'rm batchbook.tar'
    # Kopia przed migracjami: nowy obraz sprawdza baze na wolumenie produkcyjnym.
    # Bez dzialajacego kontenera jest tu tylko pierwsze wdrozenie (brak wolumenu,
    # sprawdzone wyzej), wiec nie ma czego kopiowac.
    # Nieudana kopia konczy skrypt (set -e) przed podmiana kontenera.
    'MIGRATIONS=brak'
    'BACKUP=brak'
    "if docker compose ps -q app | grep -q .; then if docker compose run --rm --no-deps -T app php bin/console doctrine:migrations:up-to-date; then echo No new migrations, no backup; else echo New migrations, backup first; MIGRATIONS=`$($ListNewMigrations | $JoinNames); $Backup; fi; else echo First deploy, no backup; MIGRATIONS=`$($ListAllMigrations | $JoinNames); fi"
    'sh deployments.sh prepare ${MIGRATIONS:-nieznane} $BACKUP'
    # Compose nie zauważa nowego obrazu pod tym samym tagiem, więc wymuszamy.
    'docker compose up -d --no-build --force-recreate'
    # Czeka na odpowiedz aplikacji: nieudany start konczy skrypt bez linii w dzienniku.
    "sh deployments.sh record $Version"
    # Tylko obrazy bez tagu: wczesniejsze Wersje maja tagi batchbook:X.Y, usuwa je deployments.sh.
    'docker image prune -f > /dev/null'
    # crontab -l bez crontaba i grep bez wynikow koncza sie kodem 1, stad || true.
    "(crontab -l 2>/dev/null | grep -v -F -e $CronMarker -e $BackupCronMarker -e $HealthCronMarker || true; cat $CronFileName) | crontab -"
    "rm $CronFileName"
    'docker compose ps'
    # Adres z Funnela, nie ze skryptu: nazwa tailnetu nie trafia do repozytorium. Bez zalogowanego Tailscale tylko ostrzezenie.
    'docker compose exec -T tailscale tailscale funnel status || echo WARNING: Tailscale Funnel not running, see README: Dostep z internetu'
) -join '; '

try {
    # Obraz powstaje z plikow commita, nie z katalogu roboczego: pliki ignorowane przez gita
    # (np. .env.local.php) nie sa bledem blokady, ale zmienilyby obraz.
    if (Test-Path $Source) { Remove-Item -Recurse -Force $Source }
    Invoke-Native git @('-C', $Root, 'archive', '--format=zip', '-o', $SourceZip, $Revision)
    $ProgressPreference = 'SilentlyContinue'
    Expand-Archive -Path $SourceZip -DestinationPath $Source

    Write-Host '==> Build image' $VersionImage
    Invoke-Native docker @(
        'build', '--target', 'prod'
        '--build-arg', "APP_VERSION=$Version"
        '--label', "org.opencontainers.image.version=$Version"
        '--label', "org.opencontainers.image.revision=$Revision"
        '--label', "org.opencontainers.image.created=$Created"
        '-t', $VersionImage, '-t', $CurrentImage
        $Source
    )

    Write-Host '==> Save image to' $Tar
    Invoke-Native docker @('save', '-o', $Tar, $VersionImage, $CurrentImage)

    # Koniec linii LF i bez BOM, bo plik czyta crontab na Linuksie.
    [System.IO.File]::WriteAllText($CronFile, (($CronLines -join "`n") + "`n"), (New-Object System.Text.UTF8Encoding $false))

    Write-Host '==> Upload to' "${Server}:~/$RemoteDir"
    Invoke-Native ssh @($Server, "mkdir -p $RemoteDir")
    Invoke-Native scp @('-q', $Tar, $Compose, $CronFile, $BackupScript, $DeploymentsScript, "${Server}:$RemoteDir/")

    Write-Host '==> Load and start on server'
    # Bez Invoke-Native: jego blad cytuje cale polecenie i zaslonilby kroki powrotu.
    & ssh $Server $RemoteScript
    if ($LASTEXITCODE -ne 0) { throw "Deployment of $Version failed on the server ($LASTEXITCODE), see the messages above." }
}
finally {
    if (Test-Path $Tar) { Remove-Item $Tar }
    if (Test-Path $CronFile) { Remove-Item $CronFile }
    if (Test-Path $SourceZip) { Remove-Item $SourceZip }
    if (Test-Path $Source) { Remove-Item -Recurse -Force $Source }
}

Write-Host "==> Deployed version $Version, address: see Funnel status above, return steps: just above"
