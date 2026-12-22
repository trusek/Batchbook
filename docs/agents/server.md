# Serwer domowy: wdrożona instancja

Jak wdrożyć: [README: Wdrożenie na serwer domowy](../../README.md#wdrożenie-na-serwer-domowy). Tu jest to, czego nie widać w skrypcie.

## Dostęp

- `ssh serwer` działa nieinteraktywnie (`ssh -o BatchMode=yes serwer "<polecenie>"`), `docker` bez sudo.
- `sudo` wymaga hasła właściciela. Wszystko, co wymaga roota (pakiety, `ufw`, systemd), to zadanie `ready-for-human`: przygotuj polecenia, właściciel je uruchamia.

## Wdrożenie z agenta

Nowa **Wersja** albo powrót do poprzedniej: idź krokami z [`docs/wydania.md`](../wydania.md). Tu są tylko szczegóły samego skryptu.

Numer **Wersji** wybiera właściciel: nie zakładaj ani nie zmieniaj tagu bez jego zgody, także po to, żeby przejść [blokadę skryptu](../../README.md#wdrożenie-na-serwer-domowy).

`bin/deploy.ps1` wypisuje pełny log builda (kilkadziesiąt KB). Przekieruj go do pliku i czytaj koniec:

```powershell
powershell -ExecutionPolicy Bypass -File bin\deploy.ps1 *> $env:TEMP\deploy.log; "exit: $LASTEXITCODE"; Get-Content $env:TEMP\deploy.log -Tail 10
```

## Podgląd instancji

Obrazy to `batchbook:X.Y` ([które zostają](../../README.md#dziennik-wdrożeń)) i `batchbook:prod`, wskaźnik bieżącej Wersji, który uruchamia Compose. Co i kiedy wdrożono, z jakimi migracjami i kopią bazy, mówi dziennik wdrożeń ([README](../../README.md#dziennik-wdrożeń)); plik `deployments.pending` obok niego istnieje tylko po nieudanym starcie. Obu nie edytuj: wynika z nich kolejność usuwania obrazów i poprzednia Wersja. Wyjątek: po odtworzeniu bazy usuwa się `deployments.pending` ([workflow powrotu](../wydania.md#powrót-do-poprzedniej-wersji)). Co działa i z którego commita:

```sh
ssh serwer "tail -n 10 batchbook/deployments.log"
ssh serwer "grep 'Wersja 1.2 ' batchbook/deployments.log"
ssh serwer "docker image ls batchbook"
ssh serwer "docker inspect --format '{{json .Config.Labels}}' batchbook-app-1"
```

Może tam jeszcze być `dziennik-nastawow:prod`, obraz sprzed Wersji: usuwa go właściciel ([README](../../README.md#dziennik-wdrożeń)).

Projekt Compose to `batchbook` w `~/batchbook`, kontenery `batchbook-app-1` i `batchbook-tailscale-1`, dane na wolumenie `batchbook_db_data`, logi na `batchbook_log_data`. Zmienne aplikacji są w `~/batchbook/app.env`, Tailscale w `~/batchbook/tailscale.env` (oba 600); `~/batchbook/.env` czyta tylko Compose.

```sh
ssh serwer "cd batchbook && docker compose ps && docker compose logs --tail 50"
ssh serwer 'docker exec batchbook-app-1 php bin/console dbal:run-sql "SELECT COUNT(*) FROM batch"'
```

To dane produkcyjne właściciela: tylko odczyt, zapis wyłącznie na jego prośbę.

## Przypomnienia (cron)

Crontab użytkownika `wojtek` (bez sudo) ma linijkę z przypomnieniami ([README: Przypomnienia](../../README.md#przypomnienia)). Instaluje ją `bin/deploy.ps1`: usuwa linijkę ze znacznikiem `# batchbook-reminders` i dopisuje aktualną. Ręcznie jej nie edytuj, zmień skrypt.

```sh
ssh serwer "crontab -l"
ssh serwer "tail -n 50 batchbook/reminders.log"
ssh serwer "cd batchbook && docker compose exec -T app php bin/console app:reminders:send --dry-run"
```

`~/batchbook/reminders.log` zbiera wyjście każdego uruchomienia (komunikaty zaczynają się od dnia): wysłane, brak wpisów, wyłączone (pusty `DISCORD_WEBHOOK_URL`) albo powód nieudanej wysyłki. Plik rośnie o jedną linijkę dziennie i nie jest rotowany. To samo, w formacie dla programów, jest w [logu aplikacji](#logi) (kanał `discord`). Do sprawdzenia działania na produkcji używaj tylko `--dry-run`: bez niego polecenie wyśle prawdziwą wiadomość na kanał właściciela.

## Kopie zapasowe bazy (cron)

Jak działają, odtwarzanie i polecenia podglądu: [README: Kopie zapasowe bazy](../../README.md#kopie-zapasowe-bazy). Linijkę crona ze znacznikiem `# batchbook-backup` i `~/batchbook/backup-db.sh` instaluje `bin/deploy.ps1`; ręcznie ich nie edytuj.

- Ręczny przebieg (`ssh serwer "sh batchbook/backup-db.sh"`) tylko czyta bazę, ale zapisuje plik na pendrivie, gdy baza się zmieniła od ostatniej kopii.
- Na serwerze nie ma `sqlite3`. Kopię sprawdzisz przez PHP w kontenerze:

  ```sh
  docker cp /mnt/backup/batchbook/app-RRRRMMDD-GGMMSS.db batchbook-app-1:/tmp/check.db
  docker exec batchbook-app-1 php -r 'echo (new PDO("sqlite:/tmp/check.db"))->query("PRAGMA integrity_check")->fetchColumn(), "\n";'
  ```

- Nieudana kopia przed migracjami przerywa `bin/deploy.ps1` po załadowaniu obrazu: tag `batchbook:prod` wskazuje już nowy obraz, ale stary kontener działa dalej. Napraw przyczynę (zwykle pendrive) i wdroż ponownie; nie uruchamiaj w tym czasie `docker compose up` ręcznie, bo podmieni kontener bez kopii. Gdy wdrożenia nie da się szybko powtórzyć, przestaw `:prod` z powrotem poleceniem `docker tag`, które skrypt wypisał na końcu.

## Logi

Co jest w logu i w jakim formacie: [README: Logi](../../README.md#logi). Pliki `prod-RRRR-MM-DD.log` leżą w kontenerze w `/app/var/log`, na wolumenie `batchbook_log_data` (osobnym od bazy, przetrwa wdrożenie). Rotują się codziennie, Monolog sam usuwa pliki starsze niż 30 ostatnich. Na serwerze nie ma `jq`, więc filtruj `grep` po polach JSON:

```sh
ssh serwer "docker exec batchbook-app-1 ls -l var/log"
ssh serwer "docker exec batchbook-app-1 sh -c 'tail -n 50 \$(ls var/log/prod-*.log | tail -n 1)'"
ssh serwer "docker exec batchbook-app-1 sh -c 'cat var/log/prod-*.log' | grep -E 'level_name.:.(ERROR|CRITICAL|WARNING)'"
ssh serwer "docker exec batchbook-app-1 sh -c 'cat var/log/prod-*.log' | grep 'channel.:.discord'"
```

Wzorce `grep` mają `.` w miejscu cudzysłowów JSON, żeby nie walczyć z cytowaniem w `ssh`. Daty w nazwach plików i w polu `datetime` są w czasie polskim (`Europe/Warsaw`, `docker/php.ini`). `reminders.log` i `health.log` w `~/batchbook` to tylko wyjście poleceń z crona; źródłem dla programów jest log Monologa.

## Stan usług (cron)

Jak działa: [README: Stan usług](../../README.md#stan-usług). Linijkę crona ze znacznikiem `# batchbook-health` instaluje `bin/deploy.ps1`; ręcznie jej nie edytuj.

```sh
ssh serwer "tail -n 20 batchbook/health.log"
ssh serwer "docker exec batchbook-app-1 sh -c 'cat var/log/prod-*.log' | grep 'channel.:.health'"
ssh serwer "docker exec batchbook-app-1 cat var/data/backup-status"
ssh serwer "docker exec batchbook-app-1 cat var/data/service-status.json"
ssh serwer "cd batchbook && docker compose exec -T app php bin/console app:health:check --dry-run"
```

Bez `--dry-run` polecenie wyśle prawdziwą wiadomość na kanał właściciela, jeśli coś nie działa. `--dry-run` też zapisuje wynik do `var/data/service-status.json` (kropka na stronie się odświeży), to jest nieszkodliwe: plik leży poza bazą, więc nie zmienia jej i nie wywołuje nowej kopii.

## Tailscale Funnel

Jak działa i co ustawia właściciel w panelu Tailscale: [README: Dostęp z internetu](../../README.md#dostęp-z-internetu). Panel (klucz, HTTPS, ACL, wygasanie klucza węzła) to zadanie `ready-for-human`.

Aplikacja ma dwa wejścia: Funnel z internetu i port 8080 w sieci domowej ([README: Dostęp z internetu](../../README.md#dostęp-z-internetu)). `APP_URL` w `app.env` to adres `ts.net` z `tailscale funnel status` (linki w przypomnieniach i w stanie usług); zmienia go właściciel, skrypt wdrożenia nie rusza `app.env`.

```sh
ssh serwer "cd batchbook && docker compose exec -T app php bin/console app:reminders:send --dry-run"
```

Kontener `tailscale` używa sieci kontenera `app` (`network_mode: service:app`). Compose odtwarza go razem z `app`, więc zwykłe `docker compose up -d` wystarcza. Bez klucza i bez zapisanego stanu kontener czeka na logowanie (link `login.tailscale.com` w logu), a aplikacja działa dalej.

```sh
ssh serwer "cd batchbook && docker compose logs --tail 50 tailscale"
ssh serwer "cd batchbook && docker compose exec tailscale tailscale status"
ssh serwer "cd batchbook && docker compose exec tailscale tailscale funnel status"
```

Nagłówki, które dochodzą do aplikacji przez Funnel (np. z IP klienta), widać w logu dostępu Caddy. Domyślnie jest wyłączony; włącza go zmienna obrazu FrankenPHP, bez przebudowy:

```sh
ssh serwer "cd batchbook && echo CADDY_SERVER_EXTRA_DIRECTIVES=log >> app.env && docker compose up -d"
# otwórz stronę przez adres ts.net, potem:
ssh serwer "cd batchbook && docker compose logs --since 10m app" | grep '"request"'
ssh serwer "cd batchbook && sed -i '/^CADDY_SERVER_EXTRA_DIRECTIVES=/d' app.env && docker compose up -d"
```

Log ma pola `request.remote_ip` (adres, z którego połączenie przyszło do Caddy) i `request.headers`. Caddy domyślnie ukrywa w nim `Cookie` i `Authorization`. Przez Funnel `remote_ip` to `127.0.0.1`, a adres klienta jest w `X-Forwarded-For`. Nieudane logowania w [logu](#logi) (kanał `login`) mają to IP w polu `ip`.
