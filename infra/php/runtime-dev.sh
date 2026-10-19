#!/bin/sh
set -eu

# La preparación pertenece exclusivamente al servicio init de desarrollo.
if [ ! -f .env ] || [ ! -f vendor/autoload.php ]; then
    echo 'El entorno no está preparado. Revisá los registros con: docker compose logs init' >&2
    exit 1
fi

exec "$@"
