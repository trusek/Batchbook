# Aplikacja z danymi demo (#14): osobny projekt Compose "<katalog>-demo" (np. wino2-demo) z wlasnym,
# wyrzucalnym wolumenem bazy, wiec baza dev (projekt "<katalog>") zostaje nietknieta, a demo
# kazdej kopii roboczej (np. worktree agenta) jest osobne.
#
# Uzycie (PowerShell, przy uruchomionym Docker Desktop):
#   powershell -ExecutionPolicy Bypass -File bin\demo.ps1            # start na wolnym porcie + dane demo
#   powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Port 8090 # start na podanym porcie
#   powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Down      # zatrzymanie i usuniecie wolumenu
#
# Kazde uruchomienie wypelnia baze od nowa (app:seed-demo --force): daty demo
# liczone sa od biezacej chwili, wiec plany i aktywnosc zawsze sa aktualne.
#
# Uwaga: komunikaty sa bez polskich znakow, bo PowerShell 5.1 czyta plik
# bez BOM jako ANSI.

param(
    [int]$Port = 0,
    [switch]$Down
)

$ErrorActionPreference = 'Stop'

$Root = Split-Path $PSScriptRoot -Parent
$Project = (Split-Path $Root -Leaf).ToLower() + '-demo'

# PowerShell 5.1 nie przerywa skryptu, gdy program zewnetrzny zwroci blad.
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

    # Entrypoint wykonuje migracje przed startem serwera, wiec odpowiedz HTTP
    # oznacza gotowy schemat bazy. Pierwsze zadanie w dev buduje cache.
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
