# Logowanie

Dziennik czyta każdy **Gość**, a zmieniać go może tylko **Właściciel** po zalogowaniu samym hasłem, bez nazwy użytkownika i bez kont ([ADR 0003](adr/0003-publiczny-podglad-przez-tailscale-funnel.md), [`GLOSSARY.md`](../GLOSSARY.md)). Jedyny wyjątek: **Plan** z **Przypomnienia** można oznaczyć jako zrobiony albo anulowany bez hasła, potwierdzając przycisk na Discordzie z konta Właściciela wpisanego w konfiguracji ([ADR 0004](adr/0004-klikniecia-z-discorda-przez-http.md)). Gość nie widzi przycisków zmiany, „Zgłoś uwagę” ani niczego ze stanu usług. Trasy, które zmieniają dane, wysyłają coś na zewnątrz albo pokazują stan usług, odsyłają Gościa na `/logowanie`, a po zalogowaniu wraca on na otwartą stronę. Te same zasady obowiązują w sieci domowej, bez wyjątków po IP. Strony mają `noindex`, a `/robots.txt` zabrania indeksowania.

Logowanie obsługuje komponent Security Symfony (`config/packages/security.yaml`): hasło sprawdza mały authenticator (`App\Owner\OwnerAuthenticator`), który każdą próbę przypisuje Właścicielowi, jedynemu `InMemoryUser` w `security.providers.owner`.

Po pięciu nieudanych próbach z jednego IP w ciągu 15 minut logowanie z tego IP jest zablokowane do końca okna, nawet dla poprawnego hasła; strona logowania podaje godzinę końca blokady (i nagłówek `Retry-After`), a udane logowanie zeruje licznik. Blokada dotyczy tylko formularza logowania, więc nie wylogowuje Właściciela zapamiętanego na urządzeniu z tym samym IP. Limit to `login_throttling` z limiterem `framework.rate_limiter.owner_login`. Za Funnelem IP klienta pochodzi z nagłówka `X-Forwarded-For` ([Dostęp z internetu](dostep-z-internetu.md)).

Po zalogowaniu Właściciela pamięta ciasteczko remember-me (`wlasciciel`) przez 90 dni od ostatniej wizyty, bez sesji na serwerze; „Wyloguj” jest na dole paska bocznego. Ciasteczko jest podpisane z użyciem `APP_SECRET` i hasha hasła, więc zmiana hasła (albo `APP_SECRET`) wylogowuje wszystkie urządzenia.

Na serwerze jest tylko hash hasła, w zmiennej `OWNER_PASSWORD_HASH`. Pusty hash znaczy, że nikt się nie zaloguje: aplikacja działa wtedy tylko do odczytu, a stan usług pokazuje „Logowanie” jako niedziałające. Ustawienie albo zmiana hasła na serwerze:

```sh
cd ~/batchbook
read -rsp 'Hasło: ' HASLO; echo
printf '%s' "$HASLO" | docker compose exec -T app php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT), PHP_EOL;'
unset HASLO
```

Wypisany hash wpisz do `~/batchbook/app.env` **w apostrofach**, bo zawiera znaki `$`, które Compose bez apostrofów potraktowałby jak zmienne: `OWNER_PASSWORD_HASH='$2y$12$…'`. Potem `docker compose up -d`. Hasła nie ma ani w historii powłoki, ani w pliku.

Lokalnie (`dev` i dane demo) hasło to `test`: jawny hash jest w `.env.dev`, własny ustaw w `.env.dev.local`. Testy logują się przed każdym testem hasłem z `.env.test` (`AppWebTestCase`).
