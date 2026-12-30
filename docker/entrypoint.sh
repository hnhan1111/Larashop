#!/bin/sh
# Khởi động LARASHOP trong container: chuẩn bị thư mục, tạo APP_KEY nếu thiếu,
# chờ database, migrate (và seed dữ liệu mẫu khi bật), rồi chạy tiến trình chính.
set -e

APP_DIR="${APP_DIR:-/var/www/html}"
cd "$APP_DIR"

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app public/content-media

# Never regenerate a deployed key or enable debugging/seed data on the server.
if [ "${APP_ENV:-local}" = production ]; then
  case "${APP_DEBUG:-false}" in false|0) ;; *) echo "Production requires APP_DEBUG=false" >&2; exit 1;; esac
  case "${RUN_SEED:-false}" in false|0) ;; *) echo "Production requires RUN_SEED=false" >&2; exit 1;; esac
  if [ -z "${APP_KEY:-}" ] && [ ! -s storage/app/.app_key ]; then
    echo "Restore the existing application key before starting production" >&2
    exit 1
  fi
fi

# APP_KEY: ưu tiên biến môi trường; nếu trống thì sinh một lần và lưu trong volume storage.
if [ -z "${APP_KEY:-}" ]; then
  if [ ! -s storage/app/.app_key ]; then
    php artisan key:generate --show > storage/app/.app_key
    echo "[entrypoint] Đã tạo APP_KEY mới và lưu ở storage/app/.app_key (production: hãy đặt LS_APP_KEY và sao lưu khóa này)."
  fi
  APP_KEY="$(cat storage/app/.app_key)"
  export APP_KEY
fi

# Chờ database sẵn sàng.
if [ "${WAIT_FOR_DB:-true}" = "true" ]; then
  tries=0
  until php -r '
    try {
      new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: "3306").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));
    } catch (Throwable $e) { fwrite(STDERR, $e->getMessage().PHP_EOL); exit(1); }
  ' 2>/dev/null; do
    tries=$((tries + 1))
    if [ "$tries" -ge 60 ]; then echo "[entrypoint] Database không sẵn sàng sau 120s." >&2; exit 1; fi
    echo "[entrypoint] Chờ database... ($tries)"
    sleep 2
  done
fi

# Chỉ container web chạy migrate/seed/cache (scheduler dùng cùng image nhưng không làm các việc này).
if [ "$1" = "apache2-foreground" ]; then
  if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force
  fi
  if [ "${RUN_SEED:-false}" = "true" ]; then
    php artisan db:seed --force
  fi
  php artisan optimize
fi

chown -R www-data:www-data storage bootstrap/cache public/content-media 2>/dev/null || true

# Apache tự hạ quyền xuống www-data; các lệnh khác (scheduler, artisan) chạy bằng www-data.
if [ "$1" = "apache2-foreground" ]; then
  exec "$@"
fi
exec runuser -u www-data -- "$@"
