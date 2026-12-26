# Deployment to the home server (#29): builds the prod image from the Version whose tag
# (vX.Y) HEAD is at, sends it over SSH and starts it. Refuses when the working tree has
# uncommitted or untracked changes, or HEAD has no annotated Version tag
# (#104), so that every Version on the server can be rebuilt from git. There is no bypass.
#
# Usage (PowerShell or cmd, from the project directory or any other):
#   powershell -ExecutionPolicy Bypass -File bin\deploy.ps1
#
# The server is the SSH alias "serwer" from ~/.ssh/config. On the server, ~/batchbook
# holds compose.yaml (overwritten by every deployment), app.env with APP_SECRET
# and tailscale.env with an empty TS_AUTHKEY (created once, then left alone). The data
# is on the batchbook_db_data volume, the app log on batchbook_log_data, the
# Tailscale node identity on batchbook_tailscale_state; they survive a deployment.
# The script also installs lines in the user's crontab for reminders
# (README: "Reminders"), the database backup (README: "Database backups") and service
# health (README: "Service Health"): it removes the
# previous ones with the same markers and appends the current ones, so further
# deployments do not duplicate them. Checking the running Version, the database backup before
# migrations, the deployment log, removing old images and the return steps are
# in bin/deployments.sh (#105).
#
# Note: this file is ASCII only, because PowerShell 5.1 reads a file
# without a BOM as ANSI.

$ErrorActionPreference = 'Stop'

$Server = 'serwer'
$RemoteDir = 'batchbook'
$CurrentImage = 'batchbook:prod'

$Root = Split-Path $PSScriptRoot -Parent
$Tar = Join-Path $env:TEMP 'batchbook.tar'
$Source = Join-Path $env:TEMP 'batchbook-source'
$SourceZip = "$Source.zip"
$Compose = Join-Path $Source 'compose.yaml'
$BackupScript = Join-Path $Source 'bin\backup-db.sh'
$DeploymentsScript = Join-Path $Source 'bin\deployments.sh'

# Reminders daily at 7:00 host time (UTC), output appended to the log.
# Database backup daily at 3:00 host time. The script writes its lines to backup.log itself;
# the output is appended there too, to show errors that the script cannot log
# (script missing, docker not in PATH). The script then does not duplicate its lines.
# Service health daily at 7:05 host time (after the backup and reminders), output to health.log.
# The marker at the end of a line (a shell comment) lets a deployment replace it.
$CronMarker = 'batchbook-reminders'
$BackupCronMarker = 'batchbook-backup'
$HealthCronMarker = 'batchbook-health'
$CronLines = @(
    "0 7 * * * cd ~/$RemoteDir && docker compose exec -T app php bin/console app:reminders:send >> ~/$RemoteDir/reminders.log 2>&1 # $CronMarker"
    "0 3 * * * sh ~/$RemoteDir/backup-db.sh >> ~/$RemoteDir/backup.log 2>&1 # $BackupCronMarker"
    "5 7 * * * cd ~/$RemoteDir && docker compose exec -T app php bin/console app:health:check >> ~/$RemoteDir/health.log 2>&1 # $HealthCronMarker"
)
$CronFileName = 'batchbook.cron'
$CronFile = Join-Path $env:TEMP $CronFileName

# PowerShell 5.1 does not stop the script when an external program returns an error.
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

function Get-TaggedVersion {
    # --untracked-files explicitly, because status.showUntrackedFiles=no would hide new files.
    $changes = @(Invoke-Native git @('-C', $Root, 'status', '--porcelain', '--untracked-files=all'))
    if ($changes.Count -gt 0) {
        Stop-Deploy (@('The working tree has uncommitted or untracked files:') + $changes + 'Commit them (or remove them), tag the commit with a version and deploy again.')
    }

    # The highest number comes first when a commit has several tags. Type "tag" is an annotated tag, a lightweight one has type "commit".
    $tags = @(Invoke-Native git @('-C', $Root, 'for-each-ref', '--points-at', 'HEAD', '--sort=-version:refname', '--format=%(objecttype)/%(refname:strip=2)', 'refs/tags'))
    $annotated = @($tags -cmatch '^tag/v[0-9]+\.[0-9]+$')
    if ($annotated.Count -gt 0) { return $annotated[0].Substring('tag/v'.Length) }

    $lightweight = @($tags -cmatch '^commit/v[0-9]+\.[0-9]+$')
    if ($lightweight.Count -gt 0) {
        $tag = $lightweight[0].Substring('commit/'.Length)
        Stop-Deploy @(
            "The version tag $tag has no annotation."
            "Replace it with an annotated one: git tag -a -f $tag -m $tag, then deploy again."
        )
    }

    Stop-Deploy @(
        'The current commit has no version tag vX.Y.'
        'New version: git tag -a vX.Y -m vX.Y, then deploy again.'
        'Existing version: git checkout vX.Y, then deploy again.'
    )
}

$Version = Get-TaggedVersion
$VersionImage = "batchbook:$Version"
$Revision = Invoke-Native git @('-C', $Root, 'rev-parse', 'HEAD')
$Created = [DateTime]::UtcNow.ToString('yyyy-MM-ddTHH:mm:ssZ', [Globalization.CultureInfo]::InvariantCulture)

# Commands on the server side; without double quotes, because PowerShell 5.1 loses them
# in arguments of external programs.
$RemoteScript = @(
    'set -e'
    "cd $RemoteDir"
    # Dotenv files first: without them every docker compose command ends with an error.
    'test -f app.env || (umask 077 && echo APP_SECRET=$(openssl rand -hex 32) > app.env)'
    # Without a key the Tailscale container waits for login and the app works; the owner enters the key (README: "Internet access").
    'test -f tailscale.env || (umask 077 && echo TS_AUTHKEY= > tailscale.env)'
    # Before docker load and the replacement, because later it is not known what worked. A refusal ends the script (set -e).
    "PREVIOUS=`$(sh deployments.sh check-running $Version)"
    # From docker load on, :prod points to the new Version, so the return steps are needed also after an error.
    "trap 'sh deployments.sh return-steps `$PREVIOUS' EXIT"
    'docker load -i batchbook.tar'
    'rm batchbook.tar'
    # A failed database backup ends the script before the container is replaced.
    "sh deployments.sh prepare $Version `$PREVIOUS"
    # Compose does not notice a new image under the same tag, so we force it.
    'docker compose up -d --no-build --force-recreate'
    # Waits for the app to respond: a failed start ends the script without a line in the deployment log.
    'sh deployments.sh record'
    # Only untagged images: earlier Versions have batchbook:X.Y tags and are removed by deployments.sh.
    'docker image prune -f > /dev/null'
    # crontab -l without a crontab and grep without results end with code 1, hence || true.
    "(crontab -l 2>/dev/null | grep -v -F -e $CronMarker -e $BackupCronMarker -e $HealthCronMarker || true; cat $CronFileName) | crontab -"
    "rm $CronFileName"
    'docker compose ps'
    # The address comes from Funnel, not from the script: the tailnet name does not go into the repository. Without a logged-in Tailscale only a warning.
    'docker compose exec -T tailscale tailscale funnel status || echo WARNING: Tailscale Funnel not running, see README: Internet access'
) -join '; '

try {
    # The image is built from the commit's files, not the working directory: files ignored by git
    # (e.g. .env.local.php) do not trigger the refusal, but would change the image.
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

    # LF line endings and no BOM, because the file is read by crontab on Linux.
    [System.IO.File]::WriteAllText($CronFile, (($CronLines -join "`n") + "`n"), (New-Object System.Text.UTF8Encoding $false))

    Write-Host '==> Upload to' "${Server}:~/$RemoteDir"
    Invoke-Native ssh @($Server, "mkdir -p $RemoteDir")
    Invoke-Native scp @('-q', $Tar, $Compose, $CronFile, $BackupScript, $DeploymentsScript, "${Server}:$RemoteDir/")

    Write-Host '==> Load and start on server'
    # Without Invoke-Native: its error quotes the whole command and would obscure the return steps.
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
