#!/bin/sh
set -eu

echo 'Preparando el entorno de desarrollo…'

# No sobrescribir configuraciones ni claves de instalaciones existentes.
if [ ! -f .env ]; then
    cp .env.example .env
fi

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
for directory in vendor storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; do
    if [ ! -w "$directory" ]; then
        echo "No se puede escribir en $directory. Revisá los permisos y UID/GID del archivo .env de Compose." >&2
        exit 1
    fi
done

export COMPOSER_CACHE_DIR="${COMPOSER_CACHE_DIR:-/tmp/composer-cache}"
mkdir -p "$COMPOSER_CACHE_DIR"

# Ejecutar siempre install: la existencia del autoloader no garantiza que los
# paquetes coincidan con composer.lock ni que una instalación haya terminado.
echo 'Verificando e instalando las dependencias de PHP…'
if ! composer install --no-interaction --prefer-dist; then
    echo 'Falló la instalación de dependencias. Los servicios PHP no se iniciarán.' >&2
    echo 'Si vendor quedó incompleto, seguí la recuperación indicada en README.md. No borres composer.lock.' >&2
    exit 1
fi

app_key="$(php -r '
    require "vendor/autoload.php";
    $values = Dotenv\Dotenv::parse(file_get_contents(".env"));
    echo $values["APP_KEY"] ?? "";
')"
if [ -z "$app_key" ]; then
    php artisan key:generate --no-interaction
fi

echo 'Aplicando las migraciones pendientes (sin cargar datos de demostración)…'
php artisan migrate --no-interaction

echo 'Inicialización completada. Los servicios PHP ya pueden iniciarse.'
