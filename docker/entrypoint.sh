#!/bin/sh
set -e
cd /var/www/html

# Railway, Render, Fly etc. pass the port to listen on in $PORT (default 8080).
sed -i "s/listen [0-9]* default_server/listen ${PORT:-8080} default_server/" /etc/nginx/sites-available/default

if [ "${RUN_MIGRATIONS:-true}" = "true" ] && [ "${CONTAINER_ROLE:-app}" = "app" ]; then
  php artisan migrate --force
fi
php artisan storage:link >/dev/null 2>&1 || true
php artisan config:cache && php artisan route:cache && php artisan view:cache

if [ "${CONTAINER_ROLE:-app}" = "queue" ]; then
  exec php artisan queue:work --sleep=2 --tries=3 --max-time=3600
fi
exec "$@"
