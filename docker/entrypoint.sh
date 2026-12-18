#!/bin/sh
set -e

echo "🔧 Ejecutando comandos de preparación de Laravel..."

DB_WAIT_HOST="${DB_HOST:-db}"
DB_WAIT_PORT="${DB_PORT:-3306}"

# 1) Esperar a que el puerto de MySQL responda
echo "⏳ Esperando a la base de datos en ${DB_WAIT_HOST}:${DB_WAIT_PORT}..."
until nc -z "$DB_WAIT_HOST" "$DB_WAIT_PORT"; do
  sleep 1
done

# 2) Esperar a que MySQL acepte conexiones reales (primer arranque de MySQL 8 reinicia el servidor)
TRIES=0
until php -r '
  $e = [];
  foreach (file(".env", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
    if (strpos($l, "=") !== false && $l[0] !== "#") { [$k, $v] = explode("=", $l, 2); $e[trim($k)] = trim($v, " \"\r"); }
  }
  new PDO("mysql:host={$e["DB_HOST"]};port={$e["DB_PORT"]};dbname={$e["DB_DATABASE"]}", $e["DB_USERNAME"], $e["DB_PASSWORD"]);
' >/dev/null 2>&1; do
  TRIES=$((TRIES + 1))
  if [ "$TRIES" -ge 60 ]; then
    echo "❌ La base de datos no aceptó conexiones tras 60 intentos."
    exit 1
  fi
  sleep 2
done
echo "✅ Base de datos lista."

# Directorios escribibles (el volumen storage_data puede venir vacío)
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
         storage/logs storage/app/public storage/app/private bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# Ejecutar comandos de Laravel
php artisan config:cache
# Si el caché de rutas falla (p. ej. nombres de ruta duplicados) se continúa sin caché, igual que en Laragon
php artisan route:cache || { echo "⚠️ route:cache falló; se continúa sin caché de rutas."; php artisan route:clear; }
php artisan view:cache || echo "⚠️ view:cache falló; las vistas se compilarán bajo demanda."
php artisan migrate --force
# php artisan db:seed --force # Ejecutar los seeders manualmente (solo la primera vez)

if [ ! -L public/storage ]; then
  php artisan storage:link
fi

# Dar permisos a la carpeta temporal de mpdf (requerido para PhpWord en Docker)
if [ -d "vendor/mpdf/mpdf" ]; then
    mkdir -p vendor/mpdf/mpdf/tmp
    chmod -R 777 vendor/mpdf/mpdf/tmp
fi

echo "✅ Laravel listo. Iniciando PHP-FPM..."
exec php-fpm