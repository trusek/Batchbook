Uruchamianie, testy i pułapki Dockera na Windows: `docs/agents/dev-environment.md`.
Serwer domowy (wdrożenie, logi, baza produkcyjna, sudo): `docs/agents/server.md`.

## Komentarze w kodzie

DRY dla wiedzy: komentarz, który opowiada to, co mówi kod (co robi metoda, jakie dane składa, dokąd wysyła formularz), jest duplikatem i rozjedzie się z kodem. Komentarz odpowiada na *dlaczego*: reguła biznesowa, powód decyzji, wymóg z zewnątrz (Turbo, cron, Discord, prawo). Gdy linijka prosi o objaśnienie *co* robi, popraw nazwę albo wydziel metodę. Docblock `@param`/`@return`/`@var` zostaje tylko dla typów, których nie wyrazi sygnatura PHP (`list<…>`, `array{…}`).

## Agent skills

### Issue tracker

Przed pobraniem ticketu, utworzeniem gałęzi albo PR przeczytaj `docs/agents/issue-tracker.md` (GitHub Issues w `trusek/Batchbook`, przez `gh`).

### Triage labels

Uses the five default triage labels (needs-triage, needs-info, ready-for-agent, ready-for-human, wontfix), applied as GitHub labels. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: one `GLOSSARY.md` and `docs/adr/` at the project root. See `docs/agents/domain.md`.
