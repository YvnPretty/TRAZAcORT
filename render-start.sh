#!/bin/sh
set -eu
: "${APP_SECRET:?}"
if [ -n "${TRAZACOST_MARIADB_URL:-}" ]; then
    export DB_CONNECTION=mariadb
    export MYSQL_ATTR_SSL_CA="${MYSQL_ATTR_SSL_CA:-/etc/ssl/certs/ca-certificates.crt}"
else
    : "${DB_URL:?}"
fi
export APP_KEY="$(php -r 'echo "base64:".base64_encode(hash("sha256", getenv("APP_SECRET"), true));')"
export APP_URL="${RENDER_EXTERNAL_URL:?}"
sed -i "s/^Listen 80$/Listen ${PORT:-10000}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT:-10000}>/" /etc/apache2/sites-available/000-default.conf
case "${TRAZACOST_CUTOVER:-}" in
    freeze|copy)
        sed -i '/<VirtualHost /a    Include /etc/apache2/conf-available/trazacost-maintenance.conf' /etc/apache2/sites-available/000-default.conf
        ;;
    '')
        ;;
    *)
        echo "Modo de migración desconocido." >&2; exit 1
        ;;
esac
if [ "${TRAZACOST_CUTOVER:-}" = freeze ]; then
    [ "${DB_CONNECTION:-pgsql}" = pgsql ]
    : "${TRAZACOST_MIGRATION_TARGET:?}"
    (
        export TRAZACOST_MARIADB_URL="$TRAZACOST_MIGRATION_TARGET"
        export DB_CONNECTION=mariadb
        export MYSQL_ATTR_SSL_CA="${MYSQL_ATTR_SSL_CA:-/etc/ssl/certs/ca-certificates.crt}"
        php /usr/local/share/trazacost-prepare-mariadb.php
        php artisan trazacost:verify-mariadb
        php artisan migrate --database=mariadb --force
    )
fi
if [ "${DB_CONNECTION:-pgsql}" = mariadb ]; then
    php artisan trazacost:verify-mariadb
fi
php artisan migrate --force
if [ "${TRAZACOST_CUTOVER:-}" = copy ]; then
    [ "${DB_CONNECTION:-}" = mariadb ]
    export TRAZACOST_SOURCE_PG_URL="${DB_URL:?}"
    if ! php artisan trazacost:transfer-mariadb --verify; then
        TRAZACOST_IMPORT_WRITE=yes php artisan trazacost:transfer-mariadb --copy
        php artisan trazacost:transfer-mariadb --verify
    fi
    unset TRAZACOST_SOURCE_PG_URL
fi
php artisan trazacost:bootstrap
php artisan trazacost:rotate-admin-once
unset TRAZACOST_ROTATION_ONCE
unset APP_SECRET INITIAL_ADMIN_PASSWORD
exec apache2-foreground
