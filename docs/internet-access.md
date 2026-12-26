# Internet access

The journal is available from the internet at `https://batchbook.<tailnet>.ts.net` through Tailscale Funnel ([ADR 0003](adr/0003-public-view-via-tailscale-funnel.md)). This is done by the `tailscale` service in `compose.yaml`: a `tailscale/tailscale` container sharing the network with the application passes HTTPS traffic from port 443 to port 80 of the application. It requires neither installing anything on the server nor sudo. The node identity is kept on the `batchbook_tailscale_state` volume, so it survives deployments and server restarts. Locally (`compose.override.yaml`) the service is disabled.

Once, in the [Tailscale admin console](https://login.tailscale.com/admin):

1. *DNS*: *MagicDNS* and *HTTPS Certificates* enabled. The tailnet name (`<tailnet>.ts.net`) is on the same page.
2. *Access controls*: the policy has the `funnel` attribute for the node in `nodeAttrs`. The default policy gives it to `autogroup:member`, which covers a node added with the owner's key.
3. *Settings → Keys → Generate auth key*: a one-time key, **without** *Ephemeral* (an ephemeral node disappears after disconnecting).
4. On the server put the key into `~/batchbook/tailscale.env` (`TS_AUTHKEY=tskey-auth-…`) and run `cd ~/batchbook && docker compose up -d`. The key is needed only for joining the first time; you can remove it from the file afterwards.
5. *Machines → batchbook → Disable key expiry*. Without this the node drops out of the tailnet after 180 days and the address stops working.

To check: `ssh serwer "cd batchbook && docker compose exec tailscale tailscale funnel status"` shows the address and `(Funnel on)`. More commands in [`docs/agents/server.md`](agents/server.md#tailscale-funnel).

On the home network the application is still at `http://192.168.1.12:8080`, also when the internet is down. This is plain HTTP, so the password travels there unencrypted; we accept that because the home network is trusted (ADR 0003). From outside, this port is invisible behind the router's NAT.

Funnel gives the application the client address in the `X-Forwarded-For` header and the protocol in `X-Forwarded-Proto`. The application trusts them only from `127.0.0.1`, that is from Funnel in the shared container network (`framework.trusted_proxies`), so the [login attempt limit](login.md) is counted separately for each client, and absolute URLs (e.g. the redirect after logging out) have `https://`. A request from the home network comes from the device's own address and its headers are ignored.
