# Przypomnienia

Codziennie rano na prywatny kanał Discord przychodzi **przypomnienie** ([`GLOSSARY.md`](../GLOSSARY.md)): jedna wiadomość z Planami zaległymi oraz Planami, do których dnia zostały 3 dni albo 1 dzień kalendarzowy, w sekcjach „Zaległe”, „Za 3 dni” i „Jutro”. Gdy takich Planów nie ma, nic nie przychodzi. Wiadomość wysyła polecenie konsoli przez webhook Discorda:

```sh
php bin/console app:reminders:send                    # wysyła przypomnienie na dziś
php bin/console app:reminders:send --dry-run          # tylko wypisuje treść
php bin/console app:reminders:send --date=2026-03-15  # liczy tak, jakby dziś był ten dzień
```

Polecenie niczego nie zapisuje: ponowne uruchomienie tego samego dnia wyśle wiadomość drugi raz, a dni, w których serwer był wyłączony, przepadają. Błąd Discorda (odpowiedź spoza 2xx, brak odpowiedzi w 10 s) kończy je kodem różnym od 0, bez ponawiania.

Konfiguracja w zmiennych środowiskowych (na serwerze w `~/batchbook/app.env`, potem `cd ~/batchbook && docker compose up -d`):

- `DISCORD_WEBHOOK_URL`: URL webhooka kanału (*Ustawienia kanału → Integracje → Webhooki*). To sekret: tylko w `app.env` na serwerze, nigdy w repo. Pusty wyłącza przypomnienia i wiadomości o stanie usług (polecenia kończą się kodem 0).
- `APP_URL`: adres aplikacji do linków przy pozycjach, na serwerze adres Funnela `https://batchbook.<tailnet>.ts.net`. Pusty pomija linki.

Na serwerze polecenie uruchamia cron użytkownika `wojtek` codziennie o 7:00 czasu hosta (UTC, czyli 8:00 zimą i 9:00 latem). Linijkę crona instaluje `bin/deploy.ps1` przy każdym wdrożeniu (podmienia poprzednią po znaczniku `# batchbook-reminders`). Wyjście trafia do `~/batchbook/reminders.log`, patrz [`docs/agents/server.md`](agents/server.md).

Testy nigdy nie wysyłają prawdziwej wiadomości: żądania do Discorda przejmuje udawany webhook (`tests/Fake/DiscordWebhook.php`).
