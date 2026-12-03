ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-fpm-bookworm

ARG APP_UID=1000
ARG APP_GID=1000

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libonig-dev libicu-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql mbstring bcmath intl zip pcntl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN if ! getent group "${APP_GID}" > /dev/null; then groupadd --gid "${APP_GID}" app; fi \
    && useradd --uid "${APP_UID}" --gid "${APP_GID}" \
        --create-home --shell /bin/bash app \
    && sed -ri '/^(user|group)[[:space:]]*=/d' /usr/local/etc/php-fpm.d/www.conf \
    && mkdir -p /var/www/html \
    && chown "${APP_UID}:${APP_GID}" /var/www/html

ENV COMPOSER_HOME=/tmp/composer

WORKDIR /var/www/html
USER app

EXPOSE 9000
CMD ["php-fpm"]
