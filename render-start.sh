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
if [ "${DB_CONNECTION:-pgsql}" = mariadb ]; then
    php artisan trazacost:verify-mariadb
fi
php artisan migrate --force
php artisan trazacost:bootstrap
unset APP_SECRET INITIAL_ADMIN_PASSWORD
exec apache2-foreground
