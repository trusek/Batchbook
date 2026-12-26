# Running

## Requirements

Only Docker with Docker Compose. PHP and Composer run in the container.

## Starting (development)

```sh
docker compose up --build
```

The application is at <http://localhost:8080> (another port: `HTTP_PORT=8081 docker compose up`).
On the first start the container installs dependencies (`vendor/`) and runs migrations.

`compose.override.yaml` is loaded automatically: it mounts the code from the host and runs the application in the `dev` environment.
The SQLite database is in `var/data/` on the Docker volume `db_data`, so it survives rebuilding the image.

`APP_SECRET` in `.env.dev` is a public value for development only. Set your own in `.env.dev.local` (the file is in `.gitignore`):

```sh
echo "APP_SECRET=$(openssl rand -hex 16)" > .env.dev.local
```

Commands in the container:

```sh
docker compose run --rm app composer install
docker compose run --rm app php bin/console doctrine:migrations:migrate
docker compose run --rm app php bin/console make:migration
```
