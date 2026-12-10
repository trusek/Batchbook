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
