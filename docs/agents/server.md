# Serwer domowy: wdrożona instancja

Jak wdrożyć: [README: Wdrożenie na serwer domowy](../../README.md#wdrożenie-na-serwer-domowy). Tu jest to, czego nie widać w skrypcie.

## Dostęp

- `ssh serwer` działa nieinteraktywnie (`ssh -o BatchMode=yes serwer "<polecenie>"`), `docker` bez sudo.
- `sudo` wymaga hasła właściciela. Wszystko, co wymaga roota (pakiety, `ufw`, systemd), to zadanie `ready-for-human`: przygotuj polecenia, właściciel je uruchamia.

## Wdrożenie z agenta

`bin/deploy.ps1` wypisuje pełny log builda (kilkadziesiąt KB). Przekieruj go do pliku i czytaj koniec:

```powershell
powershell -ExecutionPolicy Bypass -File bin\deploy.ps1 *> $env:TEMP\deploy.log; "exit: $LASTEXITCODE"; Get-Content $env:TEMP\deploy.log -Tail 10
```

## Podgląd instancji

Projekt Compose to `batchbook` w `~/batchbook`, kontener `batchbook-app-1`, dane na wolumenie `batchbook_db_data`.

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

`~/batchbook/reminders.log` zbiera wyjście każdego uruchomienia (komunikaty zaczynają się od dnia): wysłane, brak wpisów, wyłączone (pusty `DISCORD_WEBHOOK_URL`) albo powód nieudanej wysyłki. Plik rośnie o jedną linijkę dziennie i nie jest rotowany. Do sprawdzenia działania na produkcji używaj tylko `--dry-run`: bez niego polecenie wyśle prawdziwą wiadomość na kanał właściciela.

## Kopie zapasowe bazy (cron)

Jak działają, odtwarzanie i polecenia podglądu: [README: Kopie zapasowe bazy](../../README.md#kopie-zapasowe-bazy). Linijkę crona ze znacznikiem `# batchbook-backup` i `~/batchbook/backup-db.sh` instaluje `bin/deploy.ps1`; ręcznie ich nie edytuj.

- Ręczny przebieg (`ssh serwer "sh batchbook/backup-db.sh"`) tylko czyta bazę, ale zapisuje plik na pendrivie, gdy baza się zmieniła od ostatniej kopii.
- Na serwerze nie ma `sqlite3`. Kopię sprawdzisz przez PHP w kontenerze:

  ```sh
  docker cp /mnt/backup/batchbook/app-RRRRMMDD-GGMMSS.db batchbook-app-1:/tmp/check.db
  docker exec batchbook-app-1 php -r 'echo (new PDO("sqlite:/tmp/check.db"))->query("PRAGMA integrity_check")->fetchColumn(), "\n";'
  ```

- Nieudana kopia przed migracjami przerywa `bin/deploy.ps1` po załadowaniu obrazu: tag `dziennik-nastawow:prod` wskazuje już nowy obraz, ale stary kontener działa dalej. Napraw przyczynę (zwykle pendrive) i wdroż ponownie; nie uruchamiaj w tym czasie `docker compose up` ręcznie, bo podmieni kontener bez kopii.

## Stan usług (cron)

Jak działa: [README: Stan usług](../../README.md#stan-usług). Linijkę crona ze znacznikiem `# batchbook-health` instaluje `bin/deploy.ps1`; ręcznie jej nie edytuj.

```sh
ssh serwer "tail -n 20 batchbook/health.log"
ssh serwer "docker exec batchbook-app-1 cat var/data/backup-status"
ssh serwer "docker exec batchbook-app-1 cat var/data/service-status.json"
ssh serwer "cd batchbook && docker compose exec -T app php bin/console app:health:check --dry-run"
```

Bez `--dry-run` polecenie wyśle prawdziwą wiadomość na kanał właściciela, jeśli coś nie działa. `--dry-run` też zapisuje wynik do `var/data/service-status.json` (kropka na stronie się odświeży), to jest nieszkodliwe: plik leży poza bazą, więc nie zmienia jej i nie wywołuje nowej kopii.
