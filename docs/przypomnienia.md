# Przypomnienia

Codziennie rano na prywatny kanał Discord przychodzi **przypomnienie** ([`GLOSSARY.md`](../GLOSSARY.md)): jedna wiadomość z Planami zaległymi oraz Planami, do których dnia zostały 3 dni albo 1 dzień kalendarzowy, w sekcjach „Zaległe”, „Za 3 dni” i „Jutro”. Gdy takich Planów nie ma, nic nie przychodzi. Wiadomość wysyła polecenie konsoli przez bota Discorda, a zapasem jest webhook tego samego kanału ([ADR 0004](adr/0004-klikniecia-z-discorda-przez-http.md)):

```sh
php bin/console app:reminders:send                    # wysyła przypomnienie na dziś
php bin/console app:reminders:send --dry-run          # tylko wypisuje treść
php bin/console app:reminders:send --date=2026-03-15  # liczy tak, jakby dziś był ten dzień
```

Polecenie niczego nie zapisuje: ponowne uruchomienie tego samego dnia wyśle wiadomość drugi raz, a dni, w których serwer był wyłączony, przepadają.

Ta sama treść idzie przez webhook, gdy bot nie jest skonfigurowany (brak tokena albo ID kanału), Discord odpowie botowi spoza 2xx albo nie odpowie w 10 s. Po braku odpowiedzi nie wiadomo, czy wiadomość bota doszła, więc może przyjść dwa razy. Dopiero gdy zawiodą wszystkie skonfigurowane drogi, polecenie kończy się kodem różnym od 0 i podaje powody. Niczego nie ponawia. Którą drogą poszła wiadomość i dlaczego użyto zapasu, mówi [log](logi.md). Tak samo wysyłane są wiadomości o [Stanie usług](stan-uslug.md).

Konfiguracja w zmiennych środowiskowych (na serwerze w `~/batchbook/app.env`, potem `cd ~/batchbook && docker compose up -d`):

- `DISCORD_BOT_TOKEN`: token bota ([Discord Developer Portal](https://discord.com/developers/applications) → aplikacja → *Bot → Reset Token*). To sekret: tylko w `app.env` na serwerze, nigdy w repo. Bot musi być zaproszony na serwer Discorda i mieć na kanale przypomnień uprawnienia do podglądu kanału i wysyłania wiadomości.
- `DISCORD_CHANNEL_ID`: ID kanału, na który pisze bot (w Discordzie włącz *Ustawienia użytkownika → Zaawansowane → Tryb dewelopera*, potem prawy przycisk na kanale → *Kopiuj ID kanału*). Bez tokena albo ID kanału bot nie jest używany i działa sam webhook.
- `DISCORD_WEBHOOK_URL`: URL webhooka tego samego kanału (*Ustawienia kanału → Integracje → Webhooki*), droga zapasowa. To też sekret. Pusty, gdy bot nie jest skonfigurowany, wyłącza przypomnienia i wiadomości o stanie usług (polecenia kończą się kodem 0).
- `APP_URL`: adres aplikacji do linków przy pozycjach, na serwerze adres Funnela `https://batchbook.<tailnet>.ts.net`. Pusty pomija linki.

Na serwerze polecenie uruchamia cron użytkownika `wojtek` codziennie o 7:00 czasu hosta (UTC, czyli 8:00 zimą i 9:00 latem). Linijkę crona instaluje `bin/deploy.ps1` przy każdym wdrożeniu (podmienia poprzednią po znaczniku `# batchbook-reminders`). Wyjście trafia do `~/batchbook/reminders.log`, patrz [`docs/agents/server.md`](agents/server.md).

Testy nigdy nie wysyłają prawdziwej wiadomości: żądania do Discorda przejmują udawane API bota i webhook (`tests/Fake/DiscordBotApi.php`, `tests/Fake/DiscordWebhook.php`).
