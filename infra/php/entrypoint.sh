#!/bin/sh
set -e

[ -f .env ] || cp .env.example .env
[ -f vendor/autoload.php ] || composer install --no-interaction --prefer-dist
if grep -q '^APP_KEY=$' .env; then php artisan key:generate --no-interaction; fi
chown -R www-data:www-data storage bootstrap/cache

exec "$@"
