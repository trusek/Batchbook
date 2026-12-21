---
name: update-dev
description: Pull the current branch and bring the local dev environment (Docker container, Composer and importmap dependencies, dev database schema) up to date with it. Use when asked to update ("zaktualizuj") the app or the database without naming the server, or after switching branches. Deploying to the home server is `docs/agents/server.md`.
---

# Aktualizacja środowiska dev

„Zaktualizuj apkę/bazę” bez słowa o serwerze oznacza to środowisko: projekt Compose bieżącej kopii roboczej (w głównej `wino2`) i jego bazę dev. Serwer domowy zmieniasz tylko na wyraźną prośbę o wdrożenie.

## Kroki

Wszystko z PowerShella (Git Bash zawiesza `docker compose`), przy uruchomionym Docker Desktop. Długie wyjście kieruj do pliku i czytaj koniec.

0. **Kod.** `git pull --ff-only` na bieżącej gałęzi. Niezacommitowane zmiany właściciela zostają w katalogu, a pull przechodzi, o ile nie dotyka tych samych plików. Gdy pull się nie uda (gałęzie się rozeszły, konflikt z lokalnymi zmianami, gałąź bez upstreamu), zatrzymaj się i pokaż właścicielowi komunikat git. Rozwiązanie (merge, rebase, stash) wybiera on. Gotowe, gdy git wypisze `Already up to date.` albo listę pobranych zmian.
1. **Kontener.** `docker compose up -d --build`. Uruchamia zatrzymany kontener i przebudowuje obraz, gdy zmienił się `Dockerfile` albo `docker/`. Gotowe, gdy `docker compose ps` pokazuje `app` jako `Up`.
2. **Zależności.** Entrypoint instaluje je tylko, gdy brakuje `vendor/`, więc po zmianie `composer.lock` trzeba to zrobić ręcznie:

   ```powershell
   docker compose exec -T app composer install --no-interaction *> $env:TEMP\update-dev.log; "exit: $LASTEXITCODE"; Get-Content $env:TEMP\update-dev.log -Tail 12
   ```

   Gotowe, gdy kod wyjścia to 0, a na końcu jest `importmap:install [OK]`. Błąd „DirectoryLoader not found”: wyczyść `var/cache/*` i powtórz.
3. **Baza.** `docker compose exec -T app php bin/console doctrine:migrations:migrate --no-interaction`. To baza dev właściciela: migracje tylko w przód, bez `doctrine:schema:*` i bez kasowania wolumenu.
4. **Sprawdzenie.** `docker compose exec -T app php bin/console doctrine:migrations:up-to-date` wypisuje `[OK] Up-to-date!`, a `docker compose ps` pokazuje `app` jako `(healthy)`.

## Raport

Napisz właścicielowi, co się zmieniło w każdym kroku: jakie commity przyszły z pulla, czy obraz był przebudowany, czy Composer coś zainstalował, które migracje się wykonały (nazwy wersji) i pod jakim adresem działa aplikacja (domyślnie <http://localhost:8080>).
