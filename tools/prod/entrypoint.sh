#!/usr/bin/env sh
set -e

APP_DIR=/var/www/html

cd "$APP_DIR"

echo "[entrypoint] Starting Laravel container bootstrap..."

if [ "${SKIP_CHOWN:-false}" != "true" ]; then
  echo "[entrypoint] Fixing permissions on storage, bootstrap/cache, public..."
  chown -R www-data:www-data storage bootstrap/cache public || true
  chmod -R 775 storage bootstrap/cache public || true
fi

if [ ! -L public/storage ]; then
  if [ -f artisan ]; then
    echo "[entrypoint] Creating storage symlink..."
    php artisan storage:link || echo "[entrypoint] storage:link failed (might already exist or not needed)."
  fi
fi

if [ -f artisan ]; then
  echo "[entrypoint] Clearing old caches..."
  php artisan optimize:clear || true
  echo "[entrypoint] Warming caches (config/route/view/event/optimize)..."
  php artisan config:cache || echo "[entrypoint] config:cache failed"
  php artisan route:cache || echo "[entrypoint] route:cache failed"
  php artisan view:cache || echo "[entrypoint] view:cache failed"
  php artisan event:cache || echo "[entrypoint] event:cache failed"
  php artisan optimize || echo "[entrypoint] optimize failed"
fi

echo "[entrypoint] Bootstrap complete, starting main process: $*"

exec "$@"
