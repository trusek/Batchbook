# Odczytanie Klucza (GLOSSARY.md, #119): prosi o dotkniecie Klucza w okienku Windows i wypisuje linijke
# OWNER_SECURITY_KEY='...' do pliku ze zmiennymi srodowiskowymi. Niczego nie zapisuje w konfiguracji i nie
# wysyla odczytanych danych. Dziala na hoscie, a nie w kontenerze, bo Docker nie widzi USB.
#
# Uzycie (PowerShell, bez uprawnien administratora), z adresem, pod ktorym otwierasz aplikacje:
#   powershell -ExecutionPolicy Bypass -File bin\read-security-key.ps1 http://localhost:8080
#
# Wymaga Pythona 3.10 lub nowszego. Biblioteke Yubico fido2 instaluje przy pierwszym uruchomieniu (z PyPI)
# we wlasnym srodowisku: %LOCALAPPDATA%\Batchbook\security-key-venv.
#
# Uwaga: komunikaty sa bez polskich znakow, bo PowerShell 5.1 czyta plik
# bez BOM jako ANSI.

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
    Exit-WithError 'Podaj adres aplikacji, np.: bin\read-security-key.ps1 http://localhost:8080'
}

if (-not (Test-Fido2)) {
    if (-not (Get-Command python -ErrorAction SilentlyContinue)) {
        Exit-WithError 'Brak Pythona. Zainstaluj Pythona 3.10 lub nowszego (https://www.python.org/downloads/) i sprobuj ponownie.'
    }
    & python -I -c "import sys; sys.exit(sys.version_info < (3, 10))"
    if ($LASTEXITCODE -ne 0) {
        Exit-WithError 'Potrzebny jest Python 3.10 lub nowszy (https://www.python.org/downloads/).'
    }
    [Console]::Error.WriteLine("Pierwsze uruchomienie: instaluje biblioteke fido2 w $Venv ...")
    & python -I -m venv $Venv
    if ($LASTEXITCODE -ne 0) {
        Exit-WithError "Nie udalo sie utworzyc srodowiska Pythona w $Venv."
    }
    & $VenvPython -I -m pip install --quiet --disable-pip-version-check "fido2==$Fido2Version"
    if ($LASTEXITCODE -ne 0) {
        Exit-WithError 'Nie udalo sie zainstalowac biblioteki fido2. Sprawdz polaczenie z internetem i sprobuj ponownie.'
    }
}

& $VenvPython -I $Reader $Url
exit $LASTEXITCODE
