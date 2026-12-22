"""Odczytanie Klucza przez systemowe API Windows; uruchamia je bin/read-security-key.ps1.

Zwykły użytkownik nie ma w Windows bezpośredniego dostępu do urządzeń FIDO, więc biblioteka rozmawia z Kluczem
przez okienko systemu (WindowsClient), bez uprawnień administratora.
"""

import re
import secrets
import sys
from urllib.parse import urlsplit

from fido2 import cbor
from fido2.client import ClientError, DefaultClientDataCollector
from fido2.client.win_api import WebAuthNAuthenticatorAttachment
from fido2.client.windows import WindowsClient
from fido2.utils import websafe_encode
from fido2.webauthn import PublicKeyCredentialCreationOptions

ES256 = -7
TIMEOUT_MS = 60_000

# Kody HRESULT z webauthn.dll.
CANCELLED = {0x80090036, 0x800704C7}  # NTE_USER_CANCELLED, ERROR_CANCELLED
TIMED_OUT = {0x800705B4}  # ERROR_TIMEOUT
NO_KEY = {0x80090011, 0x80090035}  # NTE_NOT_FOUND, NTE_DEVICE_NOT_FOUND


class ReadingFailed(Exception):
    pass


def origin_and_domain(url: str) -> tuple[str, str]:
    try:
        parts = urlsplit(url)
        domain, port = parts.hostname or "", parts.port
    except ValueError:
        raise ReadingFailed(f"Błędny adres aplikacji: {url}") from None

    if parts.scheme not in ("http", "https") or not domain:
        raise ReadingFailed(f"Błędny adres aplikacji: {url}. Podaj cały adres, np. http://localhost:8080")
    if domain != "localhost":
        # Tych samych adresów nie przyjmuje przeglądarka przy logowaniu Kluczem.
        if not re.fullmatch(r"([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]([a-z0-9-]*[a-z0-9])", domain):
            raise ReadingFailed(f"Klucz działa tylko dla domeny, a nie dla adresu IP ani samej nazwy: {domain}")
        if parts.scheme != "https":
            raise ReadingFailed("Poza localhost Klucz działa tylko przez https://")

    return f"{parts.scheme}://{domain}" + (f":{port}" if port else ""), domain


def read_key(origin: str, domain: str) -> str:
    if not WindowsClient.is_available():
        raise ReadingFailed("Ten Windows nie obsługuje kluczy bezpieczeństwa: potrzebny jest Windows 10 1903 lub nowszy.")

    options = PublicKeyCredentialCreationOptions.from_dict({
        "rp": {"id": domain, "name": "Batchbook"},
        "user": {"id": secrets.token_bytes(16), "name": "Właściciel", "displayName": "Właściciel"},
        "challenge": secrets.token_bytes(32),
        "pubKeyCredParams": [{"type": "public-key", "alg": ES256}],
        "timeout": TIMEOUT_MS,
        "authenticatorSelection": {"residentKey": "discouraged", "userVerification": "discouraged"},
        "attestation": "none",
    })
    # Tryb U2F: samo dotknięcie. W trybie FIDO2 Windows żąda PIN-u, gdy Klucz ma go ustawiony, a z zablokowanym PIN-em
    # odczyt się nie udaje. Biblioteka zna ten tryb Windows, ale odrzuca go w opcjach, bo nie należy do WebAuthn.
    object.__setattr__(
        options.authenticator_selection,
        "authenticator_attachment",
        WebAuthNAuthenticatorAttachment.CROSS_PLATFORM_U2F_V2.name,
    )
    try:
        registration = WindowsClient(DefaultClientDataCollector(origin)).make_credential(options)
    except ClientError as error:
        raise ReadingFailed(explain(error)) from None

    credential = registration.response.attestation_object.auth_data.credential_data
    if credential is None or credential.public_key.get(3) != ES256:
        raise ReadingFailed("Klucz zwrócił nieobsługiwany rodzaj klucza publicznego (potrzebny ES256).")

    return ":".join([domain, websafe_encode(credential.credential_id), websafe_encode(cbor.encode(dict(credential.public_key)))])


def explain(error: ClientError) -> str:
    winerror = getattr(error.cause, "winerror", None)
    code = winerror & 0xFFFFFFFF if winerror is not None else None
    if code in CANCELLED:
        return "Anulowano albo minął czas na dotknięcie Klucza. Spróbuj ponownie."
    if code in TIMED_OUT:
        return "Minął czas na dotknięcie Klucza. Spróbuj ponownie."
    if code in NO_KEY:
        return "Nie znaleziono Klucza. Podłącz go do USB i spróbuj ponownie."

    return f"Nie udało się odczytać Klucza: {error.cause or error!r}"


def main() -> int:
    for stream in (sys.stdout, sys.stderr):
        if not stream.isatty():
            # Domyślne kodowanie przekierowanego wyjścia (np. cp1252) nie ma polskich znaków.
            stream.reconfigure(encoding="utf-8")
    try:
        origin, domain = origin_and_domain(sys.argv[1])
        # Na stderr, żeby stdout miał samą linijkę do wklejenia.
        print(f"Podłącz Klucz i dotknij go, gdy poprosi o to okienko Windows (domena: {domain}).", file=sys.stderr, flush=True)
        value = read_key(origin, domain)
    except ReadingFailed as error:
        print(error, file=sys.stderr)
        return 1
    except KeyboardInterrupt:
        print("Anulowano.", file=sys.stderr)
        return 1

    print(f"OWNER_SECURITY_KEY='{value}'")
    return 0


if __name__ == "__main__":
    sys.exit(main())
