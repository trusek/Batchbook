# Public view through Tailscale Funnel, writing behind the Owner's password

The journal is available from the internet at the fixed address `https://batchbook.<tailnet>.ts.net`, exposed by Tailscale Funnel from the home server. Any Guest can read it. Writing requires logging in: batches, entries, "Report feedback" and refreshing Service Health. Logging in means just the Owner's password, without a user name and without accounts. Its hash is in `.env` on the server.

This reverses the decision from the triage of #31: a private tunnel, access only for the Owner, no login. The Owner wants to show the journal to others. One password is enough because only one person writes. Accounts, roles and registration would add nothing.

## Options considered

- **Cloudflare Tunnel with an own domain**: gives a nice address, but requires buying a domain and moving its DNS to Cloudflare. Without a domain the `trycloudflare.com` address changes on every restart.
- **Port forwarding + a reverse proxy with Let's Encrypt**: opens a port of the home router to the world and requires a domain or DDNS.
- **A private tunnel without login** (the original direction from #31): does not allow showing the journal to anyone but the Owner.

Funnel gives a fixed HTTPS address without a domain and without opening the router. The price is a less readable address and dependence on Tailscale's infrastructure.

## Consequences

- Besides Funnel, the entrance from the home network over HTTP stays (`http://192.168.1.12:8080`). Originally it was to disappear, so that the password would never travel over plain HTTP; in #71 the Owner decided otherwise. The home network is a few known devices behind the router's NAT, so eavesdropping would take a deliberate action by someone with access to the Wi-Fi, and access from the LAN also works without the internet and without Tailscale. For the same reason Docker bypassing `ufw` (#32) does not matter: the port is not visible from the internet. Links in reminders (`APP_URL`) point to the Funnel address, because it works everywhere.
- A Guest does not see the write buttons, "Report feedback" or anything from Service Health: the dot, the dashboard message, the page. Feedback creates issues with the server's token in a public repository (ADR 0001), and Service Health describes the infrastructure, not the journal. Pages have `noindex`.
- An empty hash in `.env` means nobody can log in (the application is then read-only), and Service Health reports the missing configuration. The session lasts 90 days from the last visit. Changing the password logs out all devices.
- The only protection against guessing is the attempt limit: 5 failed attempts per 15 minutes, each recorded in the log. Tailscale does not document whether Funnel passes on the client IP, so in #71 we checked it in production: Funnel connects to the application from `127.0.0.1` and gives the external client IP in `X-Forwarded-For`. The application trusts this header only from `127.0.0.1`, so the limit is counted separately for each client and someone guessing cannot block the Owner's login.
- We expose Funnel only once login works in production.

## Addendum: Security Key (#118)

Besides the password, the Owner can log in with a **Security Key** (WebAuthn), a single one, stored in `OWNER_SECURITY_KEY` just like the password hash, without accounts and without database changes. Either method is enough on its own. This changes two of the decisions above: an empty hash disables writing only when there is no Security Key either, and the attempt limit protects only the password, because a Security Key signature cannot be guessed. A touch is enough, without a PIN; we accept that whoever finds the Security Key can log in until it is removed from the configuration. On the home network over HTTP the Security Key does not work, because browsers require HTTPS; the password remains there.
