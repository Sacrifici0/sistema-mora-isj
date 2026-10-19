FROM php:8.4-fpm-alpine AS base

RUN apk add --no-cache postgresql-dev icu-dev libzip-dev oniguruma-dev \
    && docker-php-ext-install pdo_pgsql pgsql bcmath intl zip opcache pcntl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY infra/php/entrypoint.sh /usr/local/bin/entrypoint.sh
COPY infra/php/init-dev.sh /usr/local/bin/init-dev.sh
COPY infra/php/runtime-dev.sh /usr/local/bin/runtime-dev.sh
RUN chmod +x /usr/local/bin/entrypoint.sh /usr/local/bin/init-dev.sh /usr/local/bin/runtime-dev.sh
COPY infra/php/logging.ini /usr/local/etc/php/conf.d/zz-logging.ini

WORKDIR /var/www/html
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]

# Desarrollo: el codigo llega por bind mount.
FROM base AS dev
ENTRYPOINT ["/usr/local/bin/runtime-dev.sh"]
CMD ["php-fpm"]

FROM base AS prod
COPY back/ /var/www/html
RUN composer install --no-dev --optimize-autoloader --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache
