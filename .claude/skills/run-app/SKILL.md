---
name: run-app
description: Start Batchbook locally with demo data on a free port, open it in the browser, and clean up afterwards. Use when asked to run, start, view or screenshot the app, or to check a change in a real browser.
---

# Uruchamianie aplikacji z danymi demo

Demo działa w osobnym projekcie Compose `<katalog>-demo` (w głównej kopii `wino2-demo`, w worktree osobny) z własnym wolumenem bazy. Baza dev zostaje nietknięta. Kod jest podmontowany z hosta, więc zmiany w PHP i Twigu widać po odświeżeniu strony.

## Start

Z PowerShella, nie z Git Basha (ten zawiesza `docker compose`), przy uruchomionym Docker Desktop:

```powershell
powershell -ExecutionPolicy Bypass -File bin\demo.ps1
```

Skrypt wybiera wolny port, czeka, aż aplikacja odpowie, i wypełnia bazę od nowa (`app:seed-demo --force`). Na końcu wypisuje adres, np. `Demo ready: http://localhost:63077`. Stały port: `-Port 8090`.

Ponowne uruchomienie odtwarza dane demo. Daty są liczone od bieżącej chwili.

## Oglądanie

Otwórz wypisany adres w przeglądarce Brave z rozszerzeniem Claude (narzędzia `mcp__claude-in-chrome__*`).

Bez logowania widać dziennik tak jak Gość: bez przycisków zmiany i stanu usług. Żeby zobaczyć wszystko, kliknij „Zaloguj” na dole paska bocznego i wpisz hasło `test` (jawny hash w `.env.dev`).

Co jest w danych demo (`src/Command/SeedDemoCommand.php`):

- 30 widocznych nastawów. „Miód pitny z czarną porzeczką” ma ponad 50 wpisów.
- Przypadki brzegowe: nastaw bez daty, nastaw bez wpisów, same plany, wpis z chwili wgrania i plan za godzinę, wpisy o 00:00 i 23:59, długa nazwa, długa notatka bez spacji, HTML i emoji w tekstach, wpisy o równym czasie, plan za ponad rok.
- Plany na jutro i za 3 dni, więc `docker compose -p wino2-demo exec -T app php bin/console app:reminders:send --dry-run` pokazuje przypomnienie.
- Usunięty nastaw i usunięte wpisy, z tekstem „USUNIĘTY”, którego nie powinno być nigdzie widać.

## Sprzątanie

```powershell
powershell -ExecutionPolicy Bypass -File bin\demo.ps1 -Down
```

Zatrzymuje kontener i usuwa wolumen demo.
