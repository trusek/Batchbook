# Dostęp z internetu

Dziennik jest dostępny z internetu pod `https://batchbook.<tailnet>.ts.net` przez Tailscale Funnel ([ADR 0003](adr/0003-publiczny-podglad-przez-tailscale-funnel.md)). Robi to usługa `tailscale` w `compose.yaml`: kontener `tailscale/tailscale` we wspólnej sieci z aplikacją przekazuje ruch HTTPS z portu 443 na port 80 aplikacji. Nie wymaga instalacji niczego na serwerze ani sudo. Tożsamość węzła leży na wolumenie `batchbook_tailscale_state`, więc przetrwa wdrożenia i restart serwera. Lokalnie (`compose.override.yaml`) usługa jest wyłączona.

Jednorazowo, w [panelu Tailscale](https://login.tailscale.com/admin):

1. *DNS*: włączone *MagicDNS* i *HTTPS Certificates*. Nazwa tailnetu (`<tailnet>.ts.net`) jest na tej samej stronie.
2. *Access controls*: polityka ma w `nodeAttrs` atrybut `funnel` dla węzła. Domyślna polityka daje go `autogroup:member`, co obejmuje węzeł dodany kluczem właściciela.
3. *Settings → Keys → Generate auth key*: klucz jednorazowy, **bez** *Ephemeral* (węzeł ephemeral znika po rozłączeniu).
4. Na serwerze wpisz klucz do `~/batchbook/tailscale.env` (`TS_AUTHKEY=tskey-auth-…`) i uruchom `cd ~/batchbook && docker compose up -d`. Klucz jest potrzebny tylko do pierwszego dołączenia; potem możesz go z pliku usunąć.
5. *Machines → batchbook → Disable key expiry*. Bez tego po 180 dniach węzeł wypada z tailnetu, a adres przestaje działać.

Sprawdzenie: `ssh serwer "cd batchbook && docker compose exec tailscale tailscale funnel status"` pokazuje adres i `(Funnel on)`. Więcej poleceń w [`docs/agents/server.md`](agents/server.md#tailscale-funnel).

W sieci domowej aplikacja jest dalej pod `http://192.168.1.12:8080`, także gdy nie ma internetu. To zwykły HTTP, więc hasło idzie tam bez szyfrowania; przyjmujemy to, bo sieć domowa jest zaufana (ADR 0003). Z zewnątrz ten port jest niewidoczny za NAT-em routera.

Funnel podaje aplikacji adres klienta w nagłówku `X-Forwarded-For`, a protokół w `X-Forwarded-Proto`. Aplikacja ufa im tylko od `127.0.0.1`, czyli od Funnela we wspólnej sieci kontenerów (`framework.trusted_proxies`), więc [limit prób logowania](logowanie.md) liczy się osobno dla każdego klienta, a adresy bezwzględne (np. przekierowanie po wylogowaniu) mają `https://`. Żądanie z sieci domowej przychodzi z adresu urządzenia i jego nagłówki są ignorowane.
