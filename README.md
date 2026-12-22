# Dziennik nastawów

Domowy dziennik produkcji wina i piwa. Symfony 7.4 + Doctrine (SQLite), Twig, Symfony UX Turbo/Stimulus, Pico.css przez AssetMapper (bez Node'a), jeden kontener FrankenPHP.

Szybki start (wystarczy Docker z Docker Compose): `docker compose up --build`, aplikacja jest pod <http://localhost:8080>.

## Development

- [Uruchomienie](docs/uruchomienie.md): wymagania, środowisko `dev`, polecenia w kontenerze.
- [Dane demo](docs/dane-demo.md): aplikacja z przykładowymi nastawami w osobnym projekcie Compose.
- [Testy](docs/testy.md): uruchamianie i zasady testów.
- [Sprawdzenia przed commitem](docs/sprawdzenia.md): `composer check`, reguły projektu, hook pre-commit.

## Funkcje i konfiguracja

- [Logowanie](docs/logowanie.md): Gość i Właściciel, ustawianie hasła i Klucza, limit prób.
- [Zgłaszanie uwag](docs/zglaszanie-uwag.md): issue z aplikacji, token GitHuba.
- [Przypomnienia](docs/przypomnienia.md): codzienna wiadomość o Planach na Discordzie.
- [Stan usług](docs/stan-uslug.md): co jest sprawdzane i kiedy przychodzi ostrzeżenie.
- [Logi](docs/logi.md): co trafia do logu, format i rotacja.

## Serwer

- [Wdrożenie na serwer domowy](docs/wdrozenie.md): `bin/deploy.ps1`, obrazy, [Dziennik wdrożeń](docs/wdrozenie.md#dziennik-wdrożeń).
- [Wydania](docs/wydania.md): wydanie nowej Wersji i powrót do poprzedniej.
- [Dostęp z internetu](docs/dostep-z-internetu.md): Tailscale Funnel.
- [Kopie zapasowe bazy](docs/kopie-zapasowe.md): kopie na pendrivie i odtworzenie bazy.

## Pozostałe

- [`GLOSSARY.md`](GLOSSARY.md): słownictwo domeny.
- [`CHANGELOG.md`](CHANGELOG.md): co zmieniła która Wersja.
- [`CODING_STANDARDS.md`](CODING_STANDARDS.md): standardy kodu.
- [`docs/adr/`](docs/adr/): decyzje architektoniczne.
