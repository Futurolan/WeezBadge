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
# Les entrées du journal de plus de 12 mois sont effacées au même rythme.
# Les listes en cache contiennent des noms et des e-mails : celles qui ont expiré sont effacées du disque.
if [ "$1" = "apache2-foreground" ]; then
    while sleep "${CACHE_PRUNE_INTERVAL:-600}"; do
        php bin/console cache:pool:prune -q || echo "Nettoyage du cache impossible." >&2
        php bin/console app:journal:purge -q || echo "Nettoyage du journal impossible." >&2
    done &
fi
exec docker-php-entrypoint "$@"
