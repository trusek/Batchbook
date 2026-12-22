# Uruchomienie

## Wymagania

Tylko Docker z Docker Compose. PHP i Composer działają w kontenerze.

## Uruchomienie (development)

```sh
docker compose up --build
```

Aplikacja jest pod <http://localhost:8080> (inny port: `HTTP_PORT=8081 docker compose up`).
Przy pierwszym starcie kontener instaluje zależności (`vendor/`) i wykonuje migracje.

`compose.override.yaml` jest wczytywany automatycznie: montuje kod z hosta i uruchamia aplikację w środowisku `dev`.
Baza SQLite leży w `var/data/` na wolumenie Dockera `db_data`, więc przetrwa przebudowę obrazu.

`APP_SECRET` w `.env.dev` jest jawną wartością tylko do developmentu. Własną ustaw w `.env.dev.local` (plik jest w `.gitignore`):

```sh
echo "APP_SECRET=$(openssl rand -hex 16)" > .env.dev.local
```

Polecenia w kontenerze:

```sh
docker compose run --rm app composer install
docker compose run --rm app php bin/console doctrine:migrations:migrate
docker compose run --rm app php bin/console make:migration
```
