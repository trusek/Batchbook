# Logowanie

Dziennik czyta każdy **Gość**, a zmieniać go może tylko **Właściciel** po zalogowaniu hasłem albo **Kluczem**, bez nazwy użytkownika i bez kont ([ADR 0003](adr/0003-publiczny-podglad-przez-tailscale-funnel.md), [`GLOSSARY.md`](../GLOSSARY.md)). Jedyny wyjątek: **Plan** z **Przypomnienia** można oznaczyć jako zrobiony albo anulowany bez hasła, potwierdzając przycisk na Discordzie z konta Właściciela wpisanego w konfiguracji ([ADR 0004](adr/0004-klikniecia-z-discorda-przez-http.md)). Gość nie widzi przycisków zmiany, „Zgłoś uwagę” ani niczego ze stanu usług. Trasy, które zmieniają dane, wysyłają coś na zewnątrz albo pokazują stan usług, odsyłają Gościa na `/logowanie`, a po zalogowaniu wraca on na otwartą stronę. Te same zasady obowiązują w sieci domowej, bez wyjątków po IP. Strony mają `noindex`, a `/robots.txt` zabrania indeksowania.

Logowanie obsługuje komponent Security Symfony (`config/packages/security.yaml`): hasło sprawdza `App\Owner\OwnerAuthenticator`, a Klucz `App\Owner\SecurityKeyAuthenticator`. Oba każdą próbę przypisują Właścicielowi, jedynemu użytkownikowi w `security.providers.owner`. Hasło i Klucz są niezależne: każde z nich samo wystarcza.

Po pięciu nieudanych próbach hasła z jednego IP w ciągu 15 minut logowanie hasłem z tego IP jest zablokowane do końca okna, nawet dla poprawnego hasła; strona logowania podaje godzinę końca blokady (i nagłówek `Retry-After`), a udane logowanie zeruje licznik. Blokada dotyczy tylko formularza logowania, więc nie wylogowuje Właściciela zapamiętanego na urządzeniu z tym samym IP. Limit to `login_throttling` z limiterem `framework.rate_limiter.owner_login`. Za Funnelem IP klienta pochodzi z nagłówka `X-Forwarded-For` ([Dostęp z internetu](dostep-z-internetu.md)).

Po zalogowaniu Właściciela pamięta ciasteczko remember-me (`wlasciciel`) przez 90 dni od ostatniej wizyty, bez sesji na serwerze; „Wyloguj” jest na dole paska bocznego. Ciasteczko jest podpisane z użyciem `APP_SECRET`, hasha hasła i Klucza, więc zmiana któregokolwiek (także dodanie i usunięcie Klucza) wylogowuje wszystkie urządzenia.

## Hasło

Na serwerze jest tylko hash hasła, w zmiennej `OWNER_PASSWORD_HASH`. Pusty hash znaczy, że hasłem nikt się nie zaloguje. Gdy nie ma też Klucza, aplikacja działa tylko do odczytu, a stan usług pokazuje „Logowanie” jako niedziałające. Ustawienie albo zmiana hasła na serwerze:

```sh
cd ~/batchbook
read -rsp 'Hasło: ' HASLO; echo
printf '%s' "$HASLO" | docker compose exec -T app php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT), PHP_EOL;'
unset HASLO
```

Wypisany hash wpisz do `~/batchbook/app.env` **w apostrofach**, bo zawiera znaki `$`, które Compose bez apostrofów potraktowałby jak zmienne: `OWNER_PASSWORD_HASH='$2y$12$…'`. Potem `docker compose up -d`. Hasła nie ma ani w historii powłoki, ani w pliku.

Lokalnie (`dev` i dane demo) hasło to `test`: jawny hash jest w `.env.dev`, własny ustaw w `.env.dev.local`. Testy logują się przed każdym testem hasłem z `.env.test` (`AppWebTestCase`).

## Klucz

Klucz to fizyczne urządzenie na USB (np. YubiKey, także starsze, obsługujące tylko U2F). Przycisk „Zaloguj Kluczem” jest pod formularzem hasła, gdy Klucz jest poprawnie skonfigurowany. Wystarcza dotknięcie: aplikacja nie wymaga PIN-u. Kto znajdzie Klucz i zna adres dziennika, zaloguje się więc, dopóki Klucz nie zniknie z konfiguracji.

Przeglądarka pozwala użyć Klucza tylko przez HTTPS albo na `localhost` i tylko pod domeną, dla której go odczytano. W sieci domowej po HTTP zamiast przycisku jest informacja z adresem z `APP_URL`; hasło działa tam jak dotąd.

Nieudane próby Kluczem trafiają do [logu](logi.md) (kanał `login`), ale nie zużywają limitu prób hasła, a blokada hasła nie dotyczy Klucza. Odpowiedź Klucza działa raz i najwyżej 2 minuty. Licznika podpisów Klucza aplikacja nie zapisuje, więc nie wykryje jego kopii.

### Odczytanie i konfiguracja

Na komputerze z Windows (10 1903 lub nowszym) i Pythonem 3.10 lub nowszym, z podłączonym Kluczem, bez uprawnień administratora:

```powershell
powershell -ExecutionPolicy Bypass -File bin\read-security-key.ps1 https://batchbook.<tailnet>.ts.net
```

Podaj ten sam adres, który jest w `APP_URL`. Dotknij Klucza, gdy poprosi o to okienko Windows. Polecenie niczego nie zapisuje w konfiguracji, tylko wypisuje linijkę `OWNER_SECURITY_KEY='…'`. Przy pierwszym uruchomieniu instaluje bibliotekę Yubico `fido2` w `%LOCALAPPDATA%\Batchbook\security-key-venv`; ten katalog można usunąć.

- **Na serwerze** wklej linijkę do `~/batchbook/app.env` i uruchom `docker compose up -d`. `APP_URL` musi być ustawiony na adres HTTPS.
- **Lokalnie** odczytaj Klucz dla `http://localhost:8080` i wklej linijkę do `.env.dev.local`. `APP_URL` zostaw pusty: Klucz działa wtedy na `localhost` z dowolnym portem.

Wartość zawiera domenę, identyfikator i klucz publiczny. Nie jest sekretem, ale nie wpisuj jej do repozytorium ani do issue. Czy jest poprawna, pokazuje [stan usług](stan-uslug.md).

### Wymiana i zgubienie

- **Zgubiony Klucz:** usuń wartość `OWNER_SECURITY_KEY` z `app.env` i uruchom `docker compose up -d`. Klucz od razu traci dostęp, a wszystkie urządzenia zostają wylogowane. Zaloguj się hasłem.
- **Nowy Klucz:** odczytaj go i podmień linijkę. Działa jeden Klucz naraz.
- **Zmiana domeny** (`APP_URL`) albo **reset Klucza** (np. w YubiKey Manager): odczytaj Klucz ponownie, stara wartość już nie zadziała.
