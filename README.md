# Dziennik nastawów

Domowy dziennik produkcji wina i piwa. Symfony 7.4 + Doctrine (SQLite), Twig, Symfony UX Turbo/Stimulus, Pico.css przez AssetMapper (bez Node'a), jeden kontener FrankenPHP.

Słownictwo domeny: [`GLOSSARY.md`](GLOSSARY.md).

## Wymagania

Tylko Docker z Docker Compose. PHP i Composer działają w kontenerze.

## Uruchomienie (development)

```sh
docker compose up --build
```

Aplikacja jest pod <http://localhost:8080> (inny port: `HTTP_PORT=8081 docker compose up`).
Przy pierwszym starcie kontener instaluje zależności (`vendor/`) i wykonuje migracje.

`compose.override.yaml` jest wczytywany automatycznie: montuje kod z hosta i uruchamia aplikację w środowisku `dev`.
Baza SQLite leży w `var/data/` na wolumenie Dockera `db_data`, więc przetrwa przebudowę obrazu.

`APP_SECRET` w `.env.dev` jest jawną wartością tylko do developmentu. Własną ustaw w `.env.dev.local` (plik jest w `.gitignore`):

```sh
echo "APP_SECRET=$(openssl rand -hex 16)" > .env.dev.local
```

Polecenia w kontenerze:

```sh
docker compose run --rm app composer install
docker compose run --rm app php bin/console doctrine:migrations:migrate
docker compose run --rm app php bin/console make:migration
```

## Dane demo

Aplikacja z danymi demo na wolnym porcie, w osobnym projekcie Compose `<katalog>-demo` (np. `wino2-demo`, osobny dla każdej kopii roboczej) z wyrzucalnym wolumenem (baza dev zostaje nietknięta). Uruchamiaj z PowerShella:

```sh
powershell -ExecutionPolicy Bypass -File bin\demo.ps1            # start, na końcu wypisuje adres
powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Port 8090 # stały port
powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Down      # zatrzymanie i usunięcie wolumenu
```

Dane tworzy `php bin/console app:seed-demo` (tylko w `dev` i `test`): 30 nastawów, jeden z ponad 50 wpisami, przypadki brzegowe oraz usunięty nastaw i usunięte wpisy. Daty liczy od bieżącej chwili. Na niepustej bazie odmawia; `--force` usuwa wszystkie nastawy i wpisy przed wypełnieniem. Agent uruchamia demo skillem `.claude/skills/run-app`.

## Testy

```sh
docker compose run --rm app bin/phpunit
```

Testy są funkcjonalne (`WebTestCase`, przez HTTP) i dziedziczą po `tests/AppWebTestCase.php`:
zegar jest zamrożony (`MockClock`), baza testowa (`var/data/test.db`) powstaje z migracji na początku przebiegu,
a każdy test startuje na pustej bazie (rollback transakcji przez DAMA DoctrineTestBundle).
Wyjątek: `tests/Tools/` to testy jednostkowe narzędzi z `tools/` (reguł sprawdzanych przez `composer check`).

## Sprawdzenia przed commitem

Jedno polecenie uruchamia sprawdzenia plików (`bin/check-source-files`), zbędne docblocki (PHP CS Fixer, `.php-cs-fixer.dist.php`), lintery (Twig, YAML, kontener), PHPStan (`phpstan.dist.neon`) i PHPUnit:

```sh
docker compose run --rm -T app composer check
```

To samo polecenie uruchamia GitHub Actions dla każdego pull requesta i pushu do `main` (`.github/workflows/check.yml`).

Reguły projektu sprawdzane automatycznie (każda ma test w `tests/Tools/`):

- „Teraz” wyłącznie z `ClockInterface`: PHPStan zgłasza funkcje i konstruktory, które same czytają bieżący czas (`tools/PHPStan/NoImplicitNowRule.php`).
- Bez `find()` na repozytoriach i menedżerze encji, bo omija filtr miękkiego usuwania; po id `findOneBy(['id' => …])` (`tools/PHPStan/NoFindRule.php`, [ADR 0002](docs/adr/0002-miekkie-usuwanie-przez-filtr-doctrine.md)).
- Testy tylko przez HTTP: PHPStan zgłasza w `App\Tests` odwołania do repozytoriów, `EntityManagerInterface` i `Connection` (`tools/PHPStan/HttpOnlyTestsRule.php`). Wyjątek: test migracji danych (np. `tests/EntryDateMigrationTest.php`) ustawia stan sprzed migracji i odczytuje wynik przez `dbal:run-sql`, gdy aplikacja nie pozwala już takiego stanu utworzyć ani zobaczyć.
- Pliki: BOM na początku `*.php`, `*.twig`, `*.yaml` oraz w Twigu `date('Y-m-d\TH:i')` z pojedynczym backslashem, który Twig zjada; poprawnie `date('Y-m-d\\TH:i')` (`tools/SourceFiles/SourceFileChecker.php`).

Poza nimi PHP CS Fixer (`.php-cs-fixer.dist.php`) zgłasza docblocki, które powtarzają sygnaturę ([CODING_STANDARDS.md](CODING_STANDARDS.md)). Reguły pochodzą z narzędzia, więc nie mają własnych testów. Poprawia je `docker compose run --rm -T app vendor/bin/php-cs-fixer fix`.

Hook pre-commit z `.githooks/` uruchamia to samo polecenie i blokuje commit, gdy coś nie przechodzi.
Sprawdza całą kopię roboczą, nie tylko pliki dodane do commita.
Zainstaluj go raz w każdej kopii roboczej:

```sh
git config core.hooksPath .githooks
```

W wyjątkowej sytuacji hook można pominąć: `git commit --no-verify`.

## Wdrożenie na serwer domowy

Aplikacja działa na serwerze domowym pod http://192.168.1.12:8080 (sieć domowa) i pod adresem `ts.net` z internetu ([Dostęp z internetu](#dostęp-z-internetu)). Wdrożenie z PC (PowerShell albo cmd, przy uruchomionym Docker Desktop):

```sh
powershell -ExecutionPolicy Bypass -File bin\deploy.ps1
```

Wdraża się tylko **Wersję** ([`GLOSSARY.md`](GLOSSARY.md)), czyli commit z tagiem `vX.Y` z adnotacją. Skrypt odmawia przed budowaniem i pisze, co zrobić, gdy w drzewie są niezacommitowane lub nieśledzone pliki albo bieżący commit (HEAD) nie ma takiego tagu (tag lekki nie wystarcza). Obejścia nie ma, więc każdą Wersję z serwera da się odtworzyć z gita. Kroki od zebrania zmian do wdrożenia, a także powrotu do poprzedniej Wersji: [`docs/wydania.md`](docs/wydania.md); wydanie może poprowadzić agent skillem `/release`. Co zmieniła która Wersja: [`CHANGELOG.md`](CHANGELOG.md).

Skrypt buduje lokalnie obraz `batchbook:X.Y` z plików otagowanego commita, przestawia na niego `batchbook:prod` (wskaźnik bieżącej Wersji, z którego Compose uruchamia aplikację), przesyła oba tagi przez SSH (alias `serwer` z `~/.ssh/config`) i uruchamia w `~/batchbook` na serwerze. Wersja, SHA commita i data buildu są w etykietach OCI obrazu (`docker image inspect batchbook:prod`), a Wersja także na stronie [Stanu usług](#stan-usług) i w [logu](#logi). Obraz zawiera kod i zależności, a przy starcie wykonuje migracje. Dane są na wolumenie `batchbook_db_data` i przetrwają kolejne wdrożenia. Zmienne aplikacji (`APP_SECRET` i sekrety z kolejnych rozdziałów) są tylko w `~/batchbook/app.env` na serwerze, zmienne Tailscale w `~/batchbook/tailscale.env`. Skrypt tworzy oba pliki przy pierwszym wdrożeniu (`app.env` z losowym `APP_SECRET`, `tailscale.env` z pustym kluczem) i potem ich nie zmienia. `~/batchbook/.env` czyta tylko sam Compose (np. `HTTP_PORT`), do kontenerów nie trafia. Po zmianie któregoś z plików: `cd ~/batchbook && docker compose up -d`.

Jeśli nowy obraz ma migracje do wykonania (`doctrine:migrations:up-to-date` na wolumenie produkcyjnym), skrypt przed podmianą kontenera robi kopię bazy ([Kopie zapasowe bazy](#kopie-zapasowe-bazy)). Gdy kopia się nie uda (np. pendrive niezamontowany), wdrożenie się przerywa, a stary kontener działa dalej. Bez nowych migracji i przy pierwszym wdrożeniu (brak wolumenu `batchbook_db_data`) kopii nie ma.

Wdrożenie podmienia tylko działającą aplikację. Gdy kontener na serwerze nie odpowiada po HTTP (np. wstaje w kółko po nieudanym wdrożeniu), jest zatrzymany albo go nie ma, choć jest wolumen z bazą, skrypt odmawia przed załadowaniem obrazu i pisze, co zrobić: zwykle najpierw [wrócić do poprzedniej Wersji](docs/wydania.md#powrót-do-poprzedniej-wersji), a potem wdrożyć ponownie.

### Dziennik wdrożeń

Każde udane wdrożenie dopisuje jedną linię do `~/batchbook/deployments.log` na serwerze (czas serwera): Wersja, wykonane migracje, kopia bazy sprzed nich i poprzednia Wersja, czyli ta, która działała przed wdrożeniem. „brak” znaczy, że migracji albo kopii nie było, a poprzednia Wersja nie jest znana. Robi to `bin/deployments.sh`, przesyłany przy wdrożeniu.

```
2027-01-10 18:20:11 | Wersja 1.1 | migracje: brak | kopia bazy: brak | poprzednia: 1.0
2027-02-03 19:02:45 | Wersja 1.2 | migracje: Version20270201120000 | kopia bazy: app-20270203-190231.db | poprzednia: 1.1
2027-03-01 17:40:12 | nieudane wdrożenie Wersji 1.3 | migracje, które mogły się wykonać: Version20270228090000 | kopia bazy: app-20270301-173655.db
```

Udane znaczy, że po podmianie kontenera aplikacja odpowiedziała po HTTP (skrypt czeka do 120 s). Wdrożenie przerwane na kopii bazy nie zostawia śladu. Po takim, po którym aplikacja nie wstała, zostaje plik `~/batchbook/deployments.pending` (Wersja, poprzednia Wersja, migracje, kopia bazy). Jeśli jego migracje mogły się wykonać, następne wdrożenie przenosi je do osobnej linii „nieudane wdrożenie”, bo jego własny obraz może ich nie zawierać.

Potem skrypt usuwa obrazy `batchbook:X.Y` spoza 5 najpóźniej wgranych według dziennika wdrożeń (ponownie wgrana stara Wersja liczy się jako najnowsza). Obrazy, których w nim nie ma (np. po nieudanym wdrożeniu), wypadają pierwsze. Obraz spod `batchbook:prod` i obraz poprzedniej Wersji zostają zawsze, więc po ręcznym powrocie do dawnej Wersji następne wdrożenie może zostawić szósty.

Na końcu wdrożenia, także nieudanego po załadowaniu obrazu, skrypt wypisuje polecenia powrotu do poprzedniej Wersji. Przy ponownym wdrożeniu tej samej Wersji jest nią ta, która działała przed nią. Gdy nie jest znana, skrypt mówi to i odsyła do dziennika wdrożeń. Całość, z decyzją o bazie po migracjach: [Powrót do poprzedniej Wersji](docs/wydania.md#powrót-do-poprzedniej-wersji).

**Obraz sprzed Wersji.** Pierwsze wdrożenie Wersji nie ma do czego wracać w dzienniku wdrożeń, ale na serwerze zostaje dotychczasowy obraz `dziennik-nastawow:prod`, którego żaden skrypt nie rusza. Powrót do niego: `cd ~/batchbook && docker tag dziennik-nastawow:prod batchbook:prod && docker compose up -d --no-build --force-recreate`. Gdy pierwsza Wersja się sprawdzi, usuń go raz, ręcznie:

```sh
ssh serwer "docker image rm dziennik-nastawow:prod"
```

Test skryptu (lokalnie, z PowerShella, przy uruchomionym Docker Desktop) tworzy małe obrazy i projekt Compose o losowej nazwie i po sobie sprząta. Serwera ani obrazów `batchbook` nie dotyka:

```sh
docker run --rm -v //var/run/docker.sock:/var/run/docker.sock -v "${PWD}:/repo:ro" docker:cli sh /repo/tests/deploy/deployments.test.sh
```

## Dostęp z internetu

Dziennik jest dostępny z internetu pod `https://batchbook.<tailnet>.ts.net` przez Tailscale Funnel ([ADR 0003](docs/adr/0003-publiczny-podglad-przez-tailscale-funnel.md)). Robi to usługa `tailscale` w `compose.yaml`: kontener `tailscale/tailscale` we wspólnej sieci z aplikacją przekazuje ruch HTTPS z portu 443 na port 80 aplikacji. Nie wymaga instalacji niczego na serwerze ani sudo. Tożsamość węzła leży na wolumenie `batchbook_tailscale_state`, więc przetrwa wdrożenia i restart serwera. Lokalnie (`compose.override.yaml`) usługa jest wyłączona.

Jednorazowo, w [panelu Tailscale](https://login.tailscale.com/admin):

1. *DNS*: włączone *MagicDNS* i *HTTPS Certificates*. Nazwa tailnetu (`<tailnet>.ts.net`) jest na tej samej stronie.
2. *Access controls*: polityka ma w `nodeAttrs` atrybut `funnel` dla węzła. Domyślna polityka daje go `autogroup:member`, co obejmuje węzeł dodany kluczem właściciela.
3. *Settings → Keys → Generate auth key*: klucz jednorazowy, **bez** *Ephemeral* (węzeł ephemeral znika po rozłączeniu).
4. Na serwerze wpisz klucz do `~/batchbook/tailscale.env` (`TS_AUTHKEY=tskey-auth-…`) i uruchom `cd ~/batchbook && docker compose up -d`. Klucz jest potrzebny tylko do pierwszego dołączenia; potem możesz go z pliku usunąć.
5. *Machines → batchbook → Disable key expiry*. Bez tego po 180 dniach węzeł wypada z tailnetu, a adres przestaje działać.

Sprawdzenie: `ssh serwer "cd batchbook && docker compose exec tailscale tailscale funnel status"` pokazuje adres i `(Funnel on)`. Więcej poleceń w [`docs/agents/server.md`](docs/agents/server.md#tailscale-funnel).

W sieci domowej aplikacja jest dalej pod `http://192.168.1.12:8080`, także gdy nie ma internetu. To zwykły HTTP, więc hasło idzie tam bez szyfrowania; przyjmujemy to, bo sieć domowa jest zaufana (ADR 0003). Z zewnątrz ten port jest niewidoczny za NAT-em routera.

Funnel podaje aplikacji adres klienta w nagłówku `X-Forwarded-For`. Aplikacja ufa mu tylko od `127.0.0.1`, czyli od Funnela we wspólnej sieci kontenerów (`framework.trusted_proxies`), więc [limit prób logowania](#logowanie) liczy się osobno dla każdego klienta. Żądanie z sieci domowej przychodzi z adresu urządzenia i jego nagłówek jest ignorowany.

## Kopie zapasowe bazy

Kopie bazy leżą na pendrivie w serwerze: `/mnt/backup/batchbook/app-RRRRMMDD-GGMMSS.db` (czas serwera). Robi je `bin/backup-db.sh`, uruchamiany bez argumentów:

- codziennie o 3:00 czasu serwera z crona użytkownika `wojtek` (linijkę ze znacznikiem `# batchbook-backup` instaluje `bin/deploy.ps1`, skrypt leży w `~/batchbook/backup-db.sh`),
- przez `bin/deploy.ps1` przed wdrożeniem z nowymi migracjami.

Skrypt robi spójną kopię z działającego kontenera (`VACUUM INTO`, potem `docker cp`) i zapisuje ją tylko wtedy, gdy różni się od najnowszej kopii. Starych kopii nie kasuje. Pisze tylko do katalogu z plikiem-znacznikiem `.batchbook-backup` (montowanie pendrive'a: #41); bez znacznika kończy się błędem i niczego nie tworzy, żeby kopie nie trafiały na dysk systemowy. Kod wyjścia 0 = zapisano albo bez zmian, 1 = błąd.

Każdy przebieg zapisuje też w kontenerze aplikacji plik stanu `var/data/backup-status` (wynik, czas, komunikat), z którego korzysta [stan usług](#stan-usług). Każdy przebieg dopisuje jedną linię do `~/batchbook/backup.log`: `zapisano app-….db`, `bez zmian (najnowsza kopia app-….db)` albo `błąd: <powód>`. Cron dopisuje tam też wyjście uruchomienia, więc widać błędy, których skrypt sam nie zapisze (np. brak skryptu). Przebiegi z crona i z wdrożenia nie nakładają się: drugi czeka na pierwszy (`flock`).

```sh
ssh serwer "tail -n 20 batchbook/backup.log"
ssh serwer "ls -l /mnt/backup/batchbook"
```

**Odtworzenie bazy z kopii** (na serwerze, `ssh serwer`):

```sh
cd ~/batchbook
sh backup-db.sh                     # najpierw kopia obecnego stanu
docker compose stop app
docker compose run --rm --no-deps -v /mnt/backup/batchbook:/backup:ro app \
  sh -c 'cp /backup/app-RRRRMMDD-GGMMSS.db var/data/app.db && rm -f var/data/app.db-journal var/data/app.db-wal var/data/app.db-shm'
docker compose up -d
```

Przy starcie kontener wykona migracje, których kopia jeszcze nie ma.

Test skryptu (lokalnie, z PowerShella, przy uruchomionym Docker Desktop) buduje obraz `prod`, uruchamia z niego tymczasowy kontener i robi kopie do katalogu wewnątrz kontenera `docker:cli`. Serwera nie dotyka:

```sh
docker build --target prod -t batchbook-backup-test .
docker run --rm -v //var/run/docker.sock:/var/run/docker.sock -v "${PWD}:/repo:ro" docker:cli sh /repo/tests/backup/backup-db.test.sh
```

## Logowanie

Dziennik czyta każdy **Gość**, a zmieniać go może tylko **Właściciel** po zalogowaniu samym hasłem, bez nazwy użytkownika i bez kont ([ADR 0003](docs/adr/0003-publiczny-podglad-przez-tailscale-funnel.md), [`GLOSSARY.md`](GLOSSARY.md)). Gość nie widzi przycisków zmiany, „Zgłoś uwagę” ani niczego ze stanu usług. Trasy, które zmieniają dane, wysyłają coś na zewnątrz albo pokazują stan usług, odsyłają Gościa na `/logowanie`, a po zalogowaniu wraca on na otwartą stronę. Te same zasady obowiązują w sieci domowej, bez wyjątków po IP. Strony mają `noindex`, a `/robots.txt` zabrania indeksowania.

Logowanie obsługuje komponent Security Symfony (`config/packages/security.yaml`): hasło sprawdza mały authenticator (`App\Owner\OwnerAuthenticator`), który każdą próbę przypisuje Właścicielowi, jedynemu `InMemoryUser` w `security.providers.owner`.

Po pięciu nieudanych próbach z jednego IP w ciągu 15 minut logowanie z tego IP jest zablokowane do końca okna, nawet dla poprawnego hasła; strona logowania podaje godzinę końca blokady (i nagłówek `Retry-After`), a udane logowanie zeruje licznik. Blokada dotyczy tylko formularza logowania, więc nie wylogowuje Właściciela zapamiętanego na urządzeniu z tym samym IP. Limit to `login_throttling` z limiterem `framework.rate_limiter.owner_login`. Za Funnelem IP klienta pochodzi z nagłówka `X-Forwarded-For` ([Dostęp z internetu](#dostęp-z-internetu)).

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

## Zgłaszanie uwag

Przycisk „Zgłoś uwagę” na dole paska bocznego (tylko dla Właściciela) zakłada issue w [`trusek/Batchbook`](https://github.com/trusek/Batchbook/issues) z etykietą `needs-triage`, ze ścieżką strony, z której zgłoszono ([ADR 0001](docs/adr/0001-zgloszenia-przez-api-github.md)). Repozytorium jest publiczne: do issue trafia tylko tytuł, opis i ścieżka, bez danych nastawów.

Zgłaszanie wymaga tokena GitHuba w zmiennej `GITHUB_TOKEN`. Bez niego dialog mówi, że zgłaszanie nie jest skonfigurowane.

1. Na GitHubie: *Settings → Developer settings → Personal access tokens → Fine-grained tokens → Generate new token*.
2. *Repository access*: *Only select repositories* → `trusek/Batchbook`.
3. *Permissions → Repository permissions → Issues*: *Read and write*. Nic więcej nie jest potrzebne.
4. Ustaw datę wygaśnięcia (najwyżej rok) i zapisz ją sobie: po wygaśnięciu dialog pokaże, że GitHub odrzucił token, i trzeba wygenerować nowy.
5. Wpisz token:
   - na serwerze dopisz do `~/batchbook/app.env` linię `GITHUB_TOKEN=github_pat_…` i uruchom ponownie aplikację (`cd ~/batchbook && docker compose up -d`). Skrypt wdrożenia nie zmienia tego pliku, więc token przetrwa kolejne wdrożenia;
   - lokalnie (opcjonalnie, zgłoszenia trafią do prawdziwego repozytorium) dopisz tę samą linię do `.env.dev.local`.

Testy nigdy nie łączą się z GitHubem: w środowisku `test` klient HTTP jest zastąpiony udawanymi usługami (`tests/Fake/ExternalHttp.php` kieruje żądania do `tests/Fake/GitHubApi.php`).

## Przypomnienia

Codziennie rano na prywatny kanał Discord przychodzi **przypomnienie** ([`GLOSSARY.md`](GLOSSARY.md)): jedna wiadomość z Planami zaległymi oraz Planami, do których dnia zostały 3 dni albo 1 dzień kalendarzowy, w sekcjach „Zaległe”, „Za 3 dni” i „Jutro”. Gdy takich Planów nie ma, nic nie przychodzi. Wiadomość wysyła polecenie konsoli przez webhook Discorda:

```sh
php bin/console app:reminders:send                    # wysyła przypomnienie na dziś
php bin/console app:reminders:send --dry-run          # tylko wypisuje treść
php bin/console app:reminders:send --date=2026-03-15  # liczy tak, jakby dziś był ten dzień
```

Polecenie niczego nie zapisuje: ponowne uruchomienie tego samego dnia wyśle wiadomość drugi raz, a dni, w których serwer był wyłączony, przepadają. Błąd Discorda (odpowiedź spoza 2xx, brak odpowiedzi w 10 s) kończy je kodem różnym od 0, bez ponawiania.

Konfiguracja w zmiennych środowiskowych (na serwerze w `~/batchbook/app.env`, potem `cd ~/batchbook && docker compose up -d`):

- `DISCORD_WEBHOOK_URL`: URL webhooka kanału (*Ustawienia kanału → Integracje → Webhooki*). To sekret: tylko w `app.env` na serwerze, nigdy w repo. Pusty wyłącza przypomnienia i wiadomości o stanie usług (polecenia kończą się kodem 0).
- `APP_URL`: adres aplikacji do linków przy pozycjach, na serwerze adres Funnela `https://batchbook.<tailnet>.ts.net`. Pusty pomija linki.

Na serwerze polecenie uruchamia cron użytkownika `wojtek` codziennie o 7:00 czasu hosta (UTC, czyli 8:00 zimą i 9:00 latem). Linijkę crona instaluje `bin/deploy.ps1` przy każdym wdrożeniu (podmienia poprzednią po znaczniku `# batchbook-reminders`). Wyjście trafia do `~/batchbook/reminders.log`, patrz [`docs/agents/server.md`](docs/agents/server.md).

Testy nigdy nie wysyłają prawdziwej wiadomości: żądania do Discorda przejmuje udawany webhook (`tests/Fake/DiscordWebhook.php`).

## Stan usług

Aplikacja sprawdza usługi, od których zależy, a których awarii nie widać od razu ([`GLOSSARY.md`](GLOSSARY.md)):

- **Kopie zapasowe bazy**: plik stanu zapisany przez `backup-db.sh`. Nie działają, gdy ostatni przebieg się nie udał (np. pendrive niezamontowany), był ponad 26 godzin temu (cron kopii nie działa, wystarczy jedna pominięta kopia) albo pliku stanu nie ma.
- **Zgłaszanie uwag (GitHub)**: odczyt repozytorium z `GITHUB_TOKEN`, bez zakładania issue. Nie działa przy braku tokena, tokenie odrzuconym lub wygasłym, niedostępnym GitHubie i gdy token wygasa w ciągu 14 dni. Uprawnień tokena (dostęp do repozytorium, zapis issue) nie sprawdza: repozytorium jest publiczne, więc odczyt udaje się każdym ważnym tokenem, a zapisu nie da się sprawdzić bez zakładania issue.
- **Discord (przypomnienia)**: odczyt webhooka (`GET` na `DISCORD_WEBHOOK_URL`), bez wysyłania wiadomości.
- **Logowanie**: hash hasła Właściciela w `OWNER_PASSWORD_HASH`. Nie działa, gdy jest pusty albo nie jest hashem hasła (np. wpisany bez apostrofów, więc Compose zjadł znaki `$`). Patrz „Logowanie”.

Ostatni wynik każdej usługi jest w pliku `var/data/service-status.json` (nadpisywany przy każdym sprawdzeniu, bez historii), a nie w bazie: inaczej codzienne sprawdzenie zmieniałoby bazę i skrypt kopii zapisywałby nową kopię każdej nocy.

Stan usług widzi tylko Właściciel. Kropka na prawym brzegu wiersza z nazwą aplikacji w pasku bocznym pokazuje ostatni wynik: zielona, gdy wszystko działa, pomarańczowa, gdy część usług nie działa, czerwona, gdy żadna, szara, gdy jeszcze nie sprawdzano albo ostatnie sprawdzenie jest starsze niż 48 godzin. Prowadzi do strony `/stan-uslug` z opisem, co poprawić, przyciskiem „Sprawdź teraz” (bez wiadomości na Discorda) i wdrożoną **Wersją** (poza wdrożeniem „dev”; ustawia ją zmienna `APP_VERSION` obrazu). Gdy nie wszystko działa, pulpit pokazuje nad listami komunikat z nazwami niedziałających usług (albo o nieznanym stanie) i linkiem do tej strony.

Na serwerze sprawdzenie uruchamia cron użytkownika `wojtek` codziennie o 7:05 czasu hosta (UTC), po kopii i przypomnieniach. Linijkę ze znacznikiem `# batchbook-health` instaluje `bin/deploy.ps1`. Gdy coś nie działa, na kanał przypomnień przychodzi jedna wiadomość z listą problemów i linkiem do strony stanu (z `APP_URL`); gdy wszystko działa, nic nie przychodzi. Wyjście trafia do `~/batchbook/health.log`.

```sh
php bin/console app:health:check            # sprawdza, zapisuje wynik, o problemach pisze na Discorda
php bin/console app:health:check --dry-run  # sprawdza i zapisuje, ale treść wiadomości tylko wypisuje
```

Gdy nie działa sam Discord, wiadomość nie dojdzie: wtedy widać to tylko po kropce. Testy nie łączą się z GitHubem ani Discordem (`tests/Fake/`), a plik stanu kopii zapisują same (`AppWebTestCase::backupRan()`).

## Logi

Aplikacja loguje przez Monolog (`config/packages/monolog.yaml`): jeden wpis to jedna linia JSON z polami `datetime`, `level_name` (i liczbowym `level`), `channel`, `message`, `context` i `extra`. W `extra.version` każdy wpis ma **Wersję** aplikacji (poza wdrożeniem „dev”). W logu zawsze są:

- **błędy aplikacji**: niezłapane wyjątki i błędy PHP, na poziomie `ERROR` albo `CRITICAL` (wszystkie kanały oprócz `http_client`);
- **każda próba wysyłki na Discorda** (kanał `discord`), także dry-run, wyłączona (pusty `DISCORD_WEBHOOK_URL`) i „nic do wysłania”: wysłane i pominięte na `INFO`, nieudane na `ERROR`. W kontekście `kind` (`reminder`, `service_status`), `outcome` (`sent`, `dry_run`, `disabled`, `nothing_to_send`, `failed`) i przy nieudanej `reason`;
- **każde sprawdzenie stanu usług** (kanał `health`), z crona i z przycisku „Sprawdź teraz”: wpis dla każdej usługi, działająca na `INFO`, niedziałająca na `WARNING`. W kontekście `service` (`backups`, `feedback`, `discord`) i `detail`, czyli opis, co poprawić.
- **nieudane próby i blokady logowania** (kanał `login`), na poziomie `WARNING`; wpisane hasło nigdy nie trafia do logu.

Do logu nie trafia URL webhooka Discorda ani token GitHuba. Kanał `http_client` jest pominięty, bo jego wpisy zawierają URL żądania.

Pliki leżą w `var/log/` jako `<środowisko>-RRRR-MM-DD.log` (na serwerze `prod-…`). Rotują się codziennie, trzymamy 30 ostatnich. Na serwerze `var/log` to osobny wolumen `batchbook_log_data`, więc logi przetrwają wdrożenie, tak jak baza, i nie trafiają do kopii bazy. Jak je czytać: [`docs/agents/server.md`](docs/agents/server.md#logi).

Testy piszą do osobnego `var/log/test.log` (czyszczonego przed każdym testem), nigdy do logu dev ani prod.
