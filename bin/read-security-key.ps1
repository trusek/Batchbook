# Reads the Security Key (GLOSSARY.md, #119): asks for a touch of the Security Key in a Windows dialog and prints the line
# OWNER_SECURITY_KEY='...' for the environment variables file. It saves nothing in the configuration and does not
# send the data it reads. It runs on the host, not in the container, because Docker cannot see USB.
#
# Usage (PowerShell, without administrator rights), with the address at which you open the app:
#   powershell -ExecutionPolicy Bypass -File bin\read-security-key.ps1 http://localhost:8080
#
# Requires Python 3.10 or newer. Installs the Yubico fido2 library on the first run (from PyPI)
# in its own environment: %LOCALAPPDATA%\Batchbook\security-key-venv.
#
# Note: this file is ASCII only, because PowerShell 5.1 reads a file
# without a BOM as ANSI.

param(
    [Parameter(Position = 0)]
    [string]$Url = ''
)

$ErrorActionPreference = 'Stop'

$Fido2Version = '2.3.0'
$Venv = Join-Path $env:LOCALAPPDATA 'Batchbook\security-key-venv'
$VenvPython = Join-Path $Venv 'Scripts\python.exe'
$Reader = Join-Path $PSScriptRoot 'read-security-key.py'

function Exit-WithError {
    param([string]$Message)
    [Console]::Error.WriteLine($Message)
    exit 1
}

function Test-Fido2 {
    if (-not (Test-Path $VenvPython)) {
        return $false
    }
    $installed = & $VenvPython -I -c "from importlib.metadata import distributions; print(next((d.version for d in distributions() if d.name == 'fido2'), ''))"
    return $LASTEXITCODE -eq 0 -and $installed -eq $Fido2Version
}

if ($Url -eq '') {
    Exit-WithError 'Give the address of the app, e.g.: bin\read-security-key.ps1 http://localhost:8080'
}

if (-not (Test-Fido2)) {
    if (-not (Get-Command python -ErrorAction SilentlyContinue)) {
        Exit-WithError 'Python not found. Install Python 3.10 or newer (https://www.python.org/downloads/) and try again.'
    }
    & python -I -c "import sys; sys.exit(sys.version_info < (3, 10))"
    if ($LASTEXITCODE -ne 0) {
        Exit-WithError 'Python 3.10 or newer is required (https://www.python.org/downloads/).'
    }
    [Console]::Error.WriteLine("First run: installing the fido2 library in $Venv ...")
    & python -I -m venv $Venv
    if ($LASTEXITCODE -ne 0) {
        Exit-WithError "Could not create the Python environment in $Venv."
    }
    & $VenvPython -I -m pip install --quiet --disable-pip-version-check "fido2==$Fido2Version"
    if ($LASTEXITCODE -ne 0) {
        Exit-WithError 'Could not install the fido2 library. Check the internet connection and try again.'
    }
}

& $VenvPython -I $Reader $Url
exit $LASTEXITCODE
