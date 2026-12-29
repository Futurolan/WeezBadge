# syntax=docker/dockerfile:1

FROM php:8.5-apache AS base
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions intl pdo_mysql apcu \
    && a2enmod rewrite headers remoteip
ENV APACHE_DOCUMENT_ROOT=/app/public
COPY docker/vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/ports.conf /etc/apache2/ports.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-weezbadge.ini
COPY docker/entrypoint.sh /usr/local/bin/weezbadge-entrypoint
RUN chmod +x /usr/local/bin/weezbadge-entrypoint
WORKDIR /app
EXPOSE 8080
ENTRYPOINT ["weezbadge-entrypoint"]
CMD ["apache2-foreground"]

FROM base AS dev
RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" \
    && apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV APP_ENV=dev COMPOSER_HOME=/tmp/composer

FROM dev AS build
ENV APP_ENV=prod APP_DEBUG=0
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
# Valeurs factices : elles ne servent qu'à compiler l'application.
RUN export APP_SECRET=build DATABASE_URL="mysql://x:x@localhost/x?serverVersion=11.8.0-MariaDB" \
    && composer dump-autoload --no-dev --classmap-authoritative \
    && php bin/console importmap:install \
    && php bin/console asset-map:compile \
    && rm -rf var && mkdir -p var
# Fige APP_ENV=prod : même sans variable d'environnement, l'image ne passe jamais en mode dev.
RUN composer dump-env prod

FROM base AS prod
LABEL org.opencontainers.image.source=https://github.com/Futurolan/WeezBadge
LABEL org.opencontainers.image.licenses=MIT
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
ENV APP_ENV=prod APP_DEBUG=0
COPY --from=build /app /app
RUN mkdir -p var && chown -R www-data:www-data var
USER www-data
# Numéro de la release, affiché en bas des pages.
ARG APP_VERSION=dev
ENV APP_VERSION=$APP_VERSION
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8080/healthz")==="ok"?0:1);'
