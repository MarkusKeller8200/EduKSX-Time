# EduKSX-Time – Image für den Betrieb (Aufbau wie EduKSX-Registry): Composer und Node bauen, PHP 8.5 mit Apache führt aus.
# Basis-Images per Digest festgelegt; neue Stände schlägt Dependabot als Pull Request vor.
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer
FROM node:26-trixie-slim@sha256:a74d637856659a6f5bb7e8e815a0c9c0be1901711ae0d0279c1e8a53e8d0c27e AS node

# ---------- PHP-Abhängigkeiten ----------
# Das Composer-Image bringt git und unzip mit; die PHP-Version prüft erst die Laufzeit (composer check-platform-reqs).
FROM composer AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs

# ---------- Oberfläche ----------
FROM php:8.5-cli@sha256:50449b46baf90d8009a86cfd34d166d89c9a1b04cb44450f9e736dd9bde541bb AS build
COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /app/vendor vendor
COPY . .
# Wayfinder braucht php artisan, darum zuerst der Autoloader
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction \
    && npm run build \
    && rm -rf node_modules .npmrc

# ---------- Laufzeit ----------
FROM php:8.5-apache@sha256:482f5e761acf3dae9115046094165205ec33f6492de9d0f1fc714a634f2b2d5e AS app

# PostgreSQL; SQLite ist in PHP schon enthalten
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_pgsql

COPY docker/apache.conf /etc/apache2/conf-available/zz-time.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/time.ini
RUN a2enmod rewrite headers deflate \
    && a2enconf zz-time \
    && sed -ri 's!/var/www/html!/var/www/html/public!g; s!(CustomLog \S+ combined)$!\1 env=\!dontlog!' /etc/apache2/sites-available/000-default.conf \
    && apache2ctl -t \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

WORKDIR /var/www/html
COPY --from=build --chown=www-data:www-data /app /var/www/html
COPY docker/entrypoint.sh /usr/local/bin/time-entrypoint
RUN chmod +x /usr/local/bin/time-entrypoint

ARG TIME_BUILD=""
ENV TIME_BUILD=$TIME_BUILD \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    SESSION_DRIVER=database \
    SESSION_ENCRYPT=true \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database \
    QUEUE_CONNECTION=database \
    EDUKSX_AUTH_LOCAL=true \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/var/www/html/storage/app/database/time.sqlite

VOLUME /var/www/html/storage
EXPOSE 80
HEALTHCHECK --interval=15s --timeout=5s --start-period=60s --retries=4 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/up") === false ? 1 : 0);'

ENTRYPOINT ["time-entrypoint"]
CMD ["apache2-foreground"]
