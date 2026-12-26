# Login

Any **Guest** can read the journal, but only the **Owner** can change it, after logging in with a password or a **Security Key**, without a user name and without accounts ([ADR 0003](adr/0003-public-view-via-tailscale-funnel.md), [`GLOSSARY.md`](../GLOSSARY.md)). The only exception: a **Plan** from a **Reminder** can be marked as done or cancelled without the password, by confirming a button on Discord from the Owner's account set in the configuration ([ADR 0004](adr/0004-discord-clicks-over-http.md)). A Guest does not see the edit buttons, "Report feedback" or anything from Service Health. Routes that change data, send something outside or show Service Health redirect a Guest to `/login`, and after logging in they return to the page they opened. The same rules apply on the home network, with no exceptions by IP. Pages have `noindex`, and `/robots.txt` forbids indexing.

Login is handled by the Symfony Security component (`config/packages/security.yaml`): the password is checked by `App\Owner\OwnerAuthenticator` and the Security Key by `App\Owner\SecurityKeyAuthenticator`. Both attribute every attempt to the Owner, the only user in `security.providers.owner`. The password and the Security Key are independent: either one is enough.

After five failed password attempts from one IP within 15 minutes, password login from that IP is blocked until the end of the window, even for the correct password; the login page gives the time the block ends (and a `Retry-After` header), and a successful login resets the counter. The block covers only the login form, so it does not log out an Owner remembered on a device with the same IP. The limit is `login_throttling` with the `framework.rate_limiter.owner_login` limiter. Behind Funnel the client IP comes from the `X-Forwarded-For` header ([Internet access](internet-access.md)).

After login the Owner is remembered by a remember-me cookie (`owner`) for 90 days from the last visit, without a session on the server; "Log out" is at the bottom of the sidebar. The cookie is signed using `APP_SECRET`, the password hash and the Security Key, so changing any of them (including adding or removing the Security Key) logs out all devices.

## Password

The server holds only the password hash, in the `OWNER_PASSWORD_HASH` variable. An empty hash means nobody can log in with a password. When there is no Security Key either, the application is read-only and Service Health shows "Login" as not working. Setting or changing the password on the server:

```sh
cd ~/batchbook
read -rsp 'Password: ' PASSWORD; echo
printf '%s' "$PASSWORD" | docker compose exec -T app php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT), PHP_EOL;'
unset PASSWORD
```

Put the printed hash into `~/batchbook/app.env` **in single quotes**, because it contains `$` characters, which Compose would treat as variables without them: `OWNER_PASSWORD_HASH='$2y$12$…'`. Then `docker compose up -d`. The password is neither in the shell history nor in a file.

Locally (`dev` and the demo data) the password is `test`: the public hash is in `.env.dev`, set your own in `.env.dev.local`. Tests log in before each test with the password from `.env.test` (`AppWebTestCase`).

## Security Key

A Security Key is a physical USB device (e.g. a YubiKey, including older ones that support only U2F). The "Log in with Security Key" button is below the password form when the Security Key is configured correctly. A touch is enough: the application does not require a PIN. So whoever finds the Security Key and knows the address of the journal can log in until the Security Key is removed from the configuration.

The browser allows using the Security Key only over HTTPS or on `localhost`, and only under the domain it was read for. On the home network over HTTP there is a note with the address from `APP_URL` instead of the button; the password works there as before.

Failed Security Key attempts go into the [log](logs.md) (channel `login`), but they do not use up the password attempt limit, and the password block does not affect the Security Key. A Security Key response works once and for at most 2 minutes. The application does not store the Security Key's signature counter, so it will not detect a copy of it.

### Reading and configuration

On a computer with Windows (10 1903 or later) and Python 3.10 or later, with the Security Key plugged in, without administrator rights:

```powershell
powershell -ExecutionPolicy Bypass -File bin\read-security-key.ps1 https://batchbook.<tailnet>.ts.net
```

Give the same address as in `APP_URL`. Touch the Security Key when the Windows dialog asks for it. The command saves nothing in the configuration, it only prints the line `OWNER_SECURITY_KEY='…'`. On the first run it installs Yubico's `fido2` library in `%LOCALAPPDATA%\Batchbook\security-key-venv`; this directory can be deleted.

- **On the server** paste the line into `~/batchbook/app.env` and run `docker compose up -d`. `APP_URL` must be set to the HTTPS address.
- **Locally** read the Security Key for `http://localhost:8080` and paste the line into `.env.dev.local`. Leave `APP_URL` empty: the Security Key then works on `localhost` with any port.

The value contains the domain, the identifier and the public key. It is not a secret, but do not put it into the repository or an issue. [Service Health](service-health.md) shows whether it is valid.

### Replacement and loss

- **Lost Security Key:** remove the value of `OWNER_SECURITY_KEY` from `app.env` and run `docker compose up -d`. The Security Key loses access at once and all devices are logged out. Log in with the password.
- **New Security Key:** read it and replace the line. Only one Security Key works at a time.
- **Changing the domain** (`APP_URL`) or **resetting the Security Key** (e.g. in YubiKey Manager): read the Security Key again, the old value will no longer work.
