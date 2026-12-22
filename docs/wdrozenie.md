# Wdrożenie na serwer domowy

Aplikacja działa na serwerze domowym pod http://192.168.1.12:8080 (sieć domowa) i pod adresem `ts.net` z internetu ([Dostęp z internetu](dostep-z-internetu.md)). Wdrożenie z PC (PowerShell albo cmd, przy uruchomionym Docker Desktop):

```sh
powershell -ExecutionPolicy Bypass -File bin\deploy.ps1
```

Wdraża się tylko **Wersję** ([`GLOSSARY.md`](../GLOSSARY.md)), czyli commit z tagiem `vX.Y` z adnotacją. Skrypt odmawia przed budowaniem i pisze, co zrobić, gdy w drzewie są niezacommitowane lub nieśledzone pliki albo bieżący commit (HEAD) nie ma takiego tagu (tag lekki nie wystarcza). Obejścia nie ma, więc każdą Wersję z serwera da się odtworzyć z gita. Kroki od zebrania zmian do wdrożenia, a także powrotu do poprzedniej Wersji: [`docs/wydania.md`](wydania.md); wydanie może poprowadzić agent skillem `/release`. Co zmieniła która Wersja: [`CHANGELOG.md`](../CHANGELOG.md).

Skrypt buduje lokalnie obraz `batchbook:X.Y` z plików otagowanego commita, przestawia na niego `batchbook:prod` (wskaźnik bieżącej Wersji, z którego Compose uruchamia aplikację), przesyła oba tagi przez SSH (alias `serwer` z `~/.ssh/config`) i uruchamia w `~/batchbook` na serwerze. Wersja, SHA commita i data buildu są w etykietach OCI obrazu (`docker image inspect batchbook:prod`), a Wersja także na stronie [Stanu usług](stan-uslug.md) i w [logu](logi.md). Obraz zawiera kod i zależności, a przy starcie wykonuje migracje. Dane są na wolumenie `batchbook_db_data` i przetrwają kolejne wdrożenia. Zmienne aplikacji (`APP_SECRET` i sekrety opisane w [Logowaniu](logowanie.md), [Zgłaszaniu uwag](zglaszanie-uwag.md) i [Przypomnieniach](przypomnienia.md), w tym `DISCORD_BOT_TOKEN` i `DISCORD_CHANNEL_ID` bota, `DISCORD_PUBLIC_KEY` i `DISCORD_OWNER_ID` jego przycisków oraz zapasowy `DISCORD_WEBHOOK_URL`) są tylko w `~/batchbook/app.env` na serwerze, zmienne Tailscale w `~/batchbook/tailscale.env`. Skrypt tworzy oba pliki przy pierwszym wdrożeniu (`app.env` z losowym `APP_SECRET`, `tailscale.env` z pustym kluczem) i potem ich nie zmienia. `~/batchbook/.env` czyta tylko sam Compose (np. `HTTP_PORT`), do kontenerów nie trafia. Po zmianie któregoś z plików: `cd ~/batchbook && docker compose up -d`.

Jeśli nowy obraz ma migracje do wykonania (`doctrine:migrations:up-to-date` na wolumenie produkcyjnym), skrypt przed podmianą kontenera robi kopię bazy ([Kopie zapasowe bazy](kopie-zapasowe.md)). Gdy kopia się nie uda (np. pendrive niezamontowany), wdrożenie się przerywa, a stary kontener działa dalej. Bez nowych migracji i przy pierwszym wdrożeniu (brak wolumenu `batchbook_db_data`) kopii nie ma.

Wdrożenie podmienia tylko działającą aplikację. Gdy kontener na serwerze nie odpowiada po HTTP (np. wstaje w kółko po nieudanym wdrożeniu), jest zatrzymany albo go nie ma, choć jest wolumen z bazą, skrypt odmawia przed załadowaniem obrazu i pisze, co zrobić: zwykle najpierw [wrócić do poprzedniej Wersji](wydania.md#powrót-do-poprzedniej-wersji), a potem wdrożyć ponownie.

## Dziennik wdrożeń

Każde udane wdrożenie dopisuje jedną linię do `~/batchbook/deployments.log` na serwerze (czas serwera): Wersja, wykonane migracje, kopia bazy sprzed nich i poprzednia Wersja, czyli ta, która działała przed wdrożeniem. „brak” znaczy, że migracji albo kopii nie było, a poprzednia Wersja nie jest znana. Robi to `bin/deployments.sh`, przesyłany przy wdrożeniu.

```
2027-01-10 18:20:11 | Wersja 1.1 | migracje: brak | kopia bazy: brak | poprzednia: 1.0
2027-02-03 19:02:45 | Wersja 1.2 | migracje: Version20270201120000 | kopia bazy: app-20270203-190231.db | poprzednia: 1.1
2027-03-01 17:40:12 | nieudane wdrożenie Wersji 1.3 | migracje, które mogły się wykonać: Version20270228090000 | kopia bazy: app-20270301-173655.db
```

Udane znaczy, że po podmianie kontenera aplikacja odpowiedziała po HTTP (skrypt czeka do 120 s). Wdrożenie przerwane na kopii bazy nie zostawia śladu. Po takim, po którym aplikacja nie wstała, zostaje plik `~/batchbook/deployments.pending` (Wersja, poprzednia Wersja, migracje, kopia bazy). Jeśli jego migracje mogły się wykonać, następne wdrożenie przenosi je do osobnej linii „nieudane wdrożenie”, bo jego własny obraz może ich nie zawierać.

Potem skrypt usuwa obrazy `batchbook:X.Y` spoza 5 najpóźniej wgranych według dziennika wdrożeń (ponownie wgrana stara Wersja liczy się jako najnowsza). Obrazy, których w nim nie ma (np. po nieudanym wdrożeniu), wypadają pierwsze. Obraz spod `batchbook:prod` i obraz poprzedniej Wersji zostają zawsze, więc po ręcznym powrocie do dawnej Wersji następne wdrożenie może zostawić szósty.

Na końcu wdrożenia, także nieudanego po załadowaniu obrazu, skrypt wypisuje polecenia powrotu do poprzedniej Wersji. Przy ponownym wdrożeniu tej samej Wersji jest nią ta, która działała przed nią. Gdy nie jest znana, skrypt mówi to i odsyła do dziennika wdrożeń. Całość, z decyzją o bazie po migracjach: [Powrót do poprzedniej Wersji](wydania.md#powrót-do-poprzedniej-wersji).

**Obraz sprzed Wersji.** Pierwsze wdrożenie Wersji nie ma do czego wracać w dzienniku wdrożeń, ale na serwerze zostaje dotychczasowy obraz `dziennik-nastawow:prod`, którego żaden skrypt nie rusza. Powrót do niego: `cd ~/batchbook && docker tag dziennik-nastawow:prod batchbook:prod && docker compose up -d --no-build --force-recreate`. Gdy pierwsza Wersja się sprawdzi, usuń go raz, ręcznie:

```sh
ssh serwer "docker image rm dziennik-nastawow:prod"
```

Test skryptu (lokalnie, z PowerShella, przy uruchomionym Docker Desktop) tworzy małe obrazy i projekt Compose o losowej nazwie i po sobie sprząta. Serwera ani obrazów `batchbook` nie dotyka:

```sh
docker run --rm -v //var/run/docker.sock:/var/run/docker.sock -v "${PWD}:/repo:ro" docker:cli sh /repo/tests/deploy/deployments.test.sh
```
