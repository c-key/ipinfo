# web: Apache as on the web host. tools: also Composer and pcov for the checks.
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer

FROM php:8.5-apache@sha256:482f5e761acf3dae9115046094165205ec33f6492de9d0f1fc714a634f2b2d5e AS base
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install zip \
 && a2enmod rewrite headers unique_id \
 && sed -ri 's!/var/www/html!/app/public!g' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /app/public>\n  AllowOverride All\n  Require all granted\n</Directory>\nServerTokens Prod\nServerSignature Off\nServerName localhost\n' > /etc/apache2/conf-enabled/zz-ipinfo.conf
WORKDIR /app

FROM base AS tools
RUN apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/* \
 && pecl install pcov && docker-php-ext-enable pcov
COPY --from=composer /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

FROM composer AS packages
WORKDIR /app
COPY composer.json composer.lock ./
COPY src ./src
RUN composer install --no-dev --no-plugins --no-scripts --optimize-autoloader --ignore-platform-req=php

FROM base AS web
COPY --from=packages /app/vendor ./vendor
COPY bin ./bin
COPY .htaccess ./
COPY public ./public
COPY src ./src
RUN mkdir data && chown www-data data

# Exactly the files that belong on the web host.
FROM scratch AS release
COPY --from=web /app/.htaccess /
COPY --from=web /app/bin /bin
COPY --from=web /app/public /public
COPY --from=web /app/src /src
COPY --from=web /app/vendor /vendor
