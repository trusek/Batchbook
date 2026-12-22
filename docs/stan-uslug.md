# Stan usług

Aplikacja sprawdza usługi, od których zależy, a których awarii nie widać od razu ([`GLOSSARY.md`](../GLOSSARY.md)):

- **Kopie zapasowe bazy**: plik stanu zapisany przez `backup-db.sh`. Nie działają, gdy ostatni przebieg się nie udał (np. pendrive niezamontowany), był ponad 26 godzin temu (cron kopii nie działa, wystarczy jedna pominięta kopia) albo pliku stanu nie ma.
- **Zgłaszanie uwag (GitHub)**: odczyt repozytorium z `GITHUB_TOKEN`, bez zakładania issue. Nie działa przy braku tokena, tokenie odrzuconym lub wygasłym, niedostępnym GitHubie i gdy token wygasa w ciągu 14 dni. Uprawnień tokena (dostęp do repozytorium, zapis issue) nie sprawdza: repozytorium jest publiczne, więc odczyt udaje się każdym ważnym tokenem, a zapisu nie da się sprawdzić bez zakładania issue.
- **Discord (przypomnienia)**: każda skonfigurowana droga osobno, bez wysyłania wiadomości, więc działający webhook nie ukrywa awarii bota. Działa, gdy działa wszystko, co jest skonfigurowane, i jest przynajmniej jedna droga wysyłki: sam webhook albo sam bot wystarczy. Opis wymienia wszystkie znalezione problemy. Zmienne opisuje [konfiguracja przypomnień](przypomnienia.md#konfiguracja).
  - **Bot**: Discord przyjmuje token (`GET /applications/@me`), a bot widzi kanał (`GET /channels/<ID>`). Bot jest skonfigurowany, gdy ustawiona jest choć jedna ze zmiennych `DISCORD_BOT_TOKEN`, `DISCORD_CHANNEL_ID`, `DISCORD_PUBLIC_KEY` i `DISCORD_OWNER_ID`; brak którejś z pozostałych to wtedy problem, a opis ją nazywa. Prawa bota do pisania na kanale nie sprawdza: jego brak widać dopiero w [logu](logi.md) jako wysyłkę przez webhook albo nieudaną.
  - **Odbiór kliknięć**: adres w ustawieniach aplikacji Discorda (pole `interactions_endpoint_url`) jest taki sam, jak wynika z `APP_URL`, czyli `<APP_URL>/discord/klikniecia`. Discord sam usuwa ten adres, gdy aplikacja źle sprawdza podpisy. Problemem jest też pusty `APP_URL` i błędnie wpisany `DISCORD_PUBLIC_KEY`. Tego, czy Funnel działa, nie sprawdza.
  - **Webhook**: odczyt webhooka (`GET` na `DISCORD_WEBHOOK_URL`).
- **Logowanie**: hash hasła w `OWNER_PASSWORD_HASH` i Klucz w `OWNER_SECURITY_KEY`. Działa, gdy ustawiony jest przynajmniej jeden sposób i żadna niepusta wartość nie jest uszkodzona; opis wymienia dostępne sposoby. Uszkodzona wartość to problem także wtedy, gdy drugi sposób działa: hash, który nie jest hashem hasła (np. wpisany bez apostrofów, więc Compose zjadł znaki `$`), ucięta linijka Klucza, Klucz odczytany dla innej domeny niż w `APP_URL` albo `APP_URL` bez HTTPS. Patrz [Logowanie](logowanie.md).

Ostatni wynik każdej usługi jest w pliku `var/data/service-status.json` (nadpisywany przy każdym sprawdzeniu, bez historii), a nie w bazie: inaczej codzienne sprawdzenie zmieniałoby bazę i skrypt kopii zapisywałby nową kopię każdej nocy.

Stan usług widzi tylko Właściciel. Kropka na prawym brzegu wiersza z nazwą aplikacji w pasku bocznym pokazuje ostatni wynik: zielona, gdy wszystko działa, pomarańczowa, gdy część usług nie działa, czerwona, gdy żadna, szara, gdy jeszcze nie sprawdzano albo ostatnie sprawdzenie jest starsze niż 48 godzin. Prowadzi do strony `/stan-uslug` z opisem, co poprawić, przyciskiem „Sprawdź teraz” (bez wiadomości na Discorda) i wdrożoną **Wersją** (poza wdrożeniem „dev”; ustawia ją zmienna `APP_VERSION` obrazu). Gdy nie wszystko działa, pulpit pokazuje nad listami komunikat z nazwami niedziałających usług (albo o nieznanym stanie) i linkiem do tej strony.

Na serwerze sprawdzenie uruchamia cron użytkownika `wojtek` codziennie o 7:05 czasu hosta (UTC), po kopii i przypomnieniach. Linijkę ze znacznikiem `# batchbook-health` instaluje `bin/deploy.ps1`. Gdy coś nie działa, na kanał przypomnień przychodzi jedna wiadomość z listą problemów i linkiem do strony stanu (z `APP_URL`); gdy wszystko działa, nic nie przychodzi. Wyjście trafia do `~/batchbook/health.log`.

```sh
php bin/console app:health:check            # sprawdza, zapisuje wynik, o problemach pisze na Discorda
php bin/console app:health:check --dry-run  # sprawdza i zapisuje, ale treść wiadomości tylko wypisuje
```

Gdy zepsute są wszystkie drogi wysyłki na Discorda, wiadomość nie dojdzie: wtedy widać to tylko po kropce. Testy nie łączą się z GitHubem ani Discordem (`tests/Fake/`), a plik stanu kopii zapisują same (`AppWebTestCase::backupRan()`).
