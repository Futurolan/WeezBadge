#!/bin/sh
set -e
cd /app
# Développement : installe les dépendances et rend le cache accessible à Apache.
if [ "$APP_ENV" = "dev" ] && [ "$(id -u)" = "0" ]; then
    export COMPOSER_ALLOW_SUPERUSER=1
    [ -f vendor/autoload.php ] || composer install --no-interaction
    mkdir -p var && chmod 777 var
    umask 0000
fi
if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
    n=0
    until php bin/console dbal:run-sql -q "SELECT 1" >/dev/null 2>&1; do
        n=$((n+1))
        if [ "$n" -ge 30 ]; then echo "Base de données injoignable." >&2; exit 1; fi
        sleep 2
    done
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
fi
exec docker-php-entrypoint "$@"
