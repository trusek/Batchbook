"""Reads the Security Key through the Windows system API; run by bin/read-security-key.ps1.

A regular user has no direct access to FIDO devices on Windows, so the library talks to the Security Key
through a system dialog (WindowsClient), without administrator rights.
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

# HRESULT codes from webauthn.dll.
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
        raise ReadingFailed(f"Invalid app address: {url}") from None

    if parts.scheme not in ("http", "https") or not domain:
        raise ReadingFailed(f"Invalid app address: {url}. Give the full address, e.g. http://localhost:8080")
    if domain != "localhost":
        # The browser rejects the same addresses when logging in with the Security Key.
        if not re.fullmatch(r"([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]([a-z0-9-]*[a-z0-9])", domain):
            raise ReadingFailed(f"The Security Key works only for a domain, not for an IP address or a bare name: {domain}")
        if parts.scheme != "https":
            raise ReadingFailed("Outside localhost the Security Key works only over https://")

    return f"{parts.scheme}://{domain}" + (f":{port}" if port else ""), domain


def read_key(origin: str, domain: str) -> str:
    if not WindowsClient.is_available():
        raise ReadingFailed("This Windows cannot read the Security Key: Windows 10 1903 or newer is required.")

    options = PublicKeyCredentialCreationOptions.from_dict({
        "rp": {"id": domain, "name": "Batchbook"},
        "user": {"id": secrets.token_bytes(16), "name": "Owner", "displayName": "Owner"},
        "challenge": secrets.token_bytes(32),
        "pubKeyCredParams": [{"type": "public-key", "alg": ES256}],
        "timeout": TIMEOUT_MS,
        "authenticatorSelection": {"residentKey": "discouraged", "userVerification": "discouraged"},
        "attestation": "none",
    })
    # U2F mode: just a touch. In FIDO2 mode Windows demands the PIN when the Security Key has one set, and with a blocked PIN
    # the read fails. The library knows this Windows mode but rejects it in the options, because it is not part of WebAuthn.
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
        raise ReadingFailed("The Security Key returned an unsupported public key type (ES256 is required).")

    return ":".join([domain, websafe_encode(credential.credential_id), websafe_encode(cbor.encode(dict(credential.public_key)))])


def explain(error: ClientError) -> str:
    winerror = getattr(error.cause, "winerror", None)
    code = winerror & 0xFFFFFFFF if winerror is not None else None
    if code in CANCELLED:
        return "Cancelled, or the time to touch the Security Key ran out. Try again."
    if code in TIMED_OUT:
        return "The time to touch the Security Key ran out. Try again."
    if code in NO_KEY:
        return "Security Key not found. Plug it into USB and try again."

    return f"Could not read the Security Key: {error.cause or error!r}"


def main() -> int:
    for stream in (sys.stdout, sys.stderr):
        if not stream.isatty():
            # The default encoding of redirected output (e.g. cp1252) lacks characters that a localized Windows error may contain.
            stream.reconfigure(encoding="utf-8")
    try:
        origin, domain = origin_and_domain(sys.argv[1])
        # To stderr, so that stdout has only the line to paste.
        print(f"Plug in the Security Key and touch it when the Windows dialog asks for it (domain: {domain}).", file=sys.stderr, flush=True)
        value = read_key(origin, domain)
    except ReadingFailed as error:
        print(error, file=sys.stderr)
        return 1
    except KeyboardInterrupt:
        print("Cancelled.", file=sys.stderr)
        return 1

    print(f"OWNER_SECURITY_KEY='{value}'")
    return 0


if __name__ == "__main__":
    sys.exit(main())
