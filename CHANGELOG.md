# Changelog

Wszystkie istotne zmiany w aplikacji są opisane w tym pliku.

Format opiera się na [Prowadź Changelog 1.0.0](https://keepachangelog.com/pl/1.0.0/). **Wersja** ([`GLOSSARY.md`](GLOSSARY.md)) ma numer MAJOR.MINOR; projekt nie stosuje wersjonowania semantycznego, wagę zmian ocenia Właściciel.

- Sekcje, w tej kolejności, puste pomijamy: Dodane, Zmienione, Zdezaprobowane, Usunięte, Naprawione, Bezpieczeństwo.
- Zmiana trafia do „Niewydane” razem z kodem, w tym samym PR-ze. Przy wydaniu „Niewydane” staje się wpisem Wersji ([workflow](docs/wydania.md#wydanie-nowej-wersji)).
- Piszemy dla ludzi: po polsku, słowami ze słownika, z linkiem do issue albo PR-a. Zmiany bez znaczenia dla używania i wdrażania aplikacji (testy, refaktoryzacja) pomijamy.
- Pozycja, która zmienia bazę, podaje nazwę migracji (`VersionRRRRMMDDGGMMSS`): przy powrocie do poprzedniej Wersji od niej zależy decyzja o bazie.

## [Niewydane]

### Dodane

- Logowanie **Kluczem**: przycisk „Zaloguj Kluczem” na stronie logowania, obok hasła. Klucz odczytuje się poleceniem `bin/read-security-key.ps1`, a wypisaną linijkę `OWNER_SECURITY_KEY` wkleja do `app.env` ([konfiguracja](docs/logowanie.md#klucz)); bez niej działa samo hasło. Wdrożenie tej zmiany jednorazowo wylogowuje wszystkie urządzenia ([#119](https://github.com/trusek/Batchbook/issues/119)).
- Przyciski Zrobione i Anuluj pod każdym Planem w Przypomnieniu od bota: po potwierdzeniu w okienku Plan zmienia status, a wiadomość pokazuje bieżący stan swoich wpisów. Działają tylko dla konta Discord Właściciela i wymagają `DISCORD_PUBLIC_KEY` i `DISCORD_OWNER_ID` w `app.env` oraz adresu odbioru kliknięć w panelu Discorda ([konfiguracja](docs/przypomnienia.md#przyciski-zrobione-i-anuluj)); bez nich bot wysyła listę bez przycisków ([#111](https://github.com/trusek/Batchbook/issues/111)).
- Przypomnienia i wiadomości o Stanie usług może wysyłać bot Discorda (`DISCORD_BOT_TOKEN` i `DISCORD_CHANNEL_ID` w `app.env`). Webhook jest zapasem, gdy bot nie jest skonfigurowany, zostanie odrzucony albo nie odpowie; bez bota wszystko działa jak dotąd ([#110](https://github.com/trusek/Batchbook/issues/110)).

### Zmienione

- „Logowanie” w Stanie usług obejmuje hasło i Klucz: wymienia dostępne sposoby i zgłasza uszkodzoną wartość także wtedy, gdy drugi sposób działa ([#119](https://github.com/trusek/Batchbook/issues/119)).
- Stan usług sprawdza na Discordzie każdą skonfigurowaną drogę: bota (token i dostęp do kanału), odbiór kliknięć (adres w panelu Discorda zgodny z `APP_URL`) i webhook, więc działający webhook nie ukrywa awarii bota. Niepełna konfiguracja bota też jest problemem, a sam bot bez webhooka albo sam webhook bez bota działa. Opis wymienia wszystkie problemy i mówi, co poprawić ([#112](https://github.com/trusek/Batchbook/issues/112)).

### Naprawione

- Po odrzuconej edycji nastawu albo wpisu błędne dane widać tylko w polach formularza. Reszta strony (tytuł, pasek boczny, pytanie o usunięcie, etykieta edycji wpisu) pokazuje to, co jest zapisane ([#123](https://github.com/trusek/Batchbook/issues/123)).

### Bezpieczeństwo

- Zaktualizowane biblioteki, z których korzysta aplikacja (m.in. Symfony 7.4 i Twig): nowe wersje usuwają wszystkie znane luki zgłaszane przez `composer audit`, 41 w 12 pakietach ([#125](https://github.com/trusek/Batchbook/issues/125)).

## [1.0] - 2026-12-22

Initial release

[Niewydane]: https://github.com/trusek/Batchbook/compare/v1.0...HEAD
[1.0]: https://github.com/trusek/Batchbook/releases/tag/v1.0
