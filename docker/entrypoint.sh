#!/bin/sh
set -e

# When the server starts, we install missing dependencies (dev with mounted
# code) and bring the database schema up to the latest migration.
if [ "$1" = 'frankenphp' ]; then
    mkdir -p var/data
    if [ ! -f vendor/autoload.php ]; then
        composer install --prefer-dist --no-progress --no-interaction
    fi
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
fi

exec "$@"
