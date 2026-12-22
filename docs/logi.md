# Logi

Aplikacja loguje przez Monolog (`config/packages/monolog.yaml`): jeden wpis to jedna linia JSON z polami `datetime`, `level_name` (i liczbowym `level`), `channel`, `message`, `context` i `extra`. W `extra.version` każdy wpis ma **Wersję** aplikacji (poza wdrożeniem „dev”). W logu zawsze są:

- **błędy aplikacji**: niezłapane wyjątki i błędy PHP, na poziomie `ERROR` albo `CRITICAL` (wszystkie kanały oprócz `http_client`);
- **każda próba wysyłki na Discorda** (kanał `discord`), także dry-run, wyłączona (bez bota i webhooka) i „nic do wysłania”: wysłane i pominięte na `INFO`, nieudane na `ERROR`. W kontekście `kind` (`reminder`, `service_status`), `outcome` (`sent`, `dry_run`, `disabled`, `nothing_to_send`, `failed`), przy wysłanej `route` (`bot`, `webhook`), przy webhooku `fallback_reason`, czyli dlaczego nie wysłał bot, a przy nieudanej i wyłączonej `reason`;
- **kliknięcia przycisków w przypomnieniu** (kanał `discord`): przyjęte na `INFO`, odrzucone na `WARNING`. Przy przyjętych w kontekście `step` (`button`, `confirmation`), `action` (`done`, `cancel`), `entry` (ID wpisu) i `outcome` (`asked`: otwarto okienko, `changed`, `unchanged`: wpis nie był już Planem). Przy odrzuconych `reason` (`signature`, `not_owner`, `unknown`), a przy `not_owner` także `user`, czyli ID konta Discord. Treść żądania nie trafia do logu, bo zawiera token kliknięcia;
- **każde sprawdzenie stanu usług** (kanał `health`), z crona i z przycisku „Sprawdź teraz”: wpis dla każdej usługi, działająca na `INFO`, niedziałająca na `WARNING`. W kontekście `service` (`backups`, `feedback`, `discord`) i `detail`, czyli opis, co poprawić.
- **nieudane próby i blokady logowania** (kanał `login`), na poziomie `WARNING`; wpisane hasło nigdy nie trafia do logu. Odrzucona odpowiedź Klucza ma w kontekście `ip` i `reason`.

Do logu nie trafia URL webhooka i token bota Discorda ani token GitHuba. Kanał `http_client` jest pominięty, bo jego wpisy zawierają URL żądania.

Pliki leżą w `var/log/` jako `<środowisko>-RRRR-MM-DD.log` (na serwerze `prod-…`). Rotują się codziennie, trzymamy 30 ostatnich. Na serwerze `var/log` to osobny wolumen `batchbook_log_data`, więc logi przetrwają wdrożenie, tak jak baza, i nie trafiają do kopii bazy. Jak je czytać: [`docs/agents/server.md`](agents/server.md#logi).

Testy piszą do osobnego `var/log/test.log` (czyszczonego przed każdym testem), nigdy do logu dev ani prod.
