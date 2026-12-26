# App with demo data (#14): a separate Compose project "<directory>-demo" (e.g. wino2-demo) with its own,
# disposable database volume, so the dev database (project "<directory>") stays untouched and the demo
# of every working copy (e.g. an agent's worktree) is separate.
#
# Usage (PowerShell, with Docker Desktop running):
#   powershell -ExecutionPolicy Bypass -File bin\demo.ps1            # start on a free port + demo data
#   powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Port 8090 # start on the given port
#   powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Down      # stop and remove the volume
#
# Every run fills the database from scratch (app:seed-demo --force): demo dates
# are counted from the current moment, so plans and activity are always up to date.
#
# Note: this file is ASCII only, because PowerShell 5.1 reads a file
# without a BOM as ANSI.

param(
    [int]$Port = 0,
    [switch]$Down
)

$ErrorActionPreference = 'Stop'

$Root = Split-Path $PSScriptRoot -Parent
$Project = (Split-Path $Root -Leaf).ToLower() + '-demo'

# PowerShell 5.1 does not stop the script when an external program returns an error.
function Invoke-Native {
    param([string]$Exe, [string[]]$Arguments)
    & $Exe @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "Failed ($LASTEXITCODE): $Exe $($Arguments -join ' ')"
    }
}

function Get-FreePort {
    $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, 0)
    $listener.Start()
    $free = $listener.LocalEndpoint.Port
    $listener.Stop()
    return $free
}

Push-Location $Root
try {
    if ($Down) {
        Invoke-Native docker @('compose', '-p', $Project, 'down', '--volumes', '--remove-orphans')
        Write-Host "Demo stopped, volume ${Project}_db_data removed."
        return
    }

    if ($Port -eq 0) {
        $Port = Get-FreePort
    }
    $env:HTTP_PORT = "$Port"
    $Url = "http://localhost:$Port"

    Invoke-Native docker @('compose', '-p', $Project, 'up', '-d', '--build')

    # The entrypoint runs the migrations before the server starts, so an HTTP response
    # means the database schema is ready. The first request in dev builds the cache.
    Write-Host "Waiting for $Url ..."
    $deadline = (Get-Date).AddMinutes(3)
    while ($true) {
        try {
            Invoke-WebRequest -Uri $Url -UseBasicParsing -TimeoutSec 30 | Out-Null
            break
        } catch {
            if ((Get-Date) -gt $deadline) {
                throw "App did not respond at $Url within 3 minutes. Logs: docker compose -p $Project logs app"
            }
            Start-Sleep -Seconds 2
        }
    }

    Invoke-Native docker @('compose', '-p', $Project, 'exec', '-T', 'app', 'php', 'bin/console', 'app:seed-demo', '--force')

    Write-Host ''
    Write-Host "Demo ready: $Url"
    Write-Host "Stop and remove: powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Down"
} finally {
    Pop-Location
}
