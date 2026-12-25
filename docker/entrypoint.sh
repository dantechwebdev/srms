#!/usr/bin/env bash
set -e
cd /var/www/html

export PORT="${PORT:-8080}"

# Render nginx config for the injected port (only substitute $PORT so nginx
# variables like $uri survive).
envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/conf.d/default.conf

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views \
         storage/logs storage/app/public bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# Wait for the database (Neon/MySQL may take a few seconds to accept).
echo "Waiting for database..."
php -r '
$deadline = time() + 60;
do {
    try {
        $url = getenv("DB_URL");
        if ($url) {
            $p = parse_url($url);
            $driver = ($p["scheme"] === "postgres" || $p["scheme"] === "postgresql") ? "pgsql" : $p["scheme"];
            $dsn = $driver.":host=".$p["host"].";port=".($p["port"] ?? 5432).";dbname=".ltrim($p["path"], "/");
            if ($driver === "pgsql") { $dsn .= ";sslmode=".(getenv("DB_SSLMODE") ?: "require"); }
            new PDO($dsn, urldecode($p["user"] ?? ""), urldecode($p["pass"] ?? ""));
        } else {
            $driver = getenv("DB_CONNECTION") ?: "mysql";
            $dsn = $driver.":host=".(getenv("DB_HOST") ?: "127.0.0.1")
                 .";port=".(getenv("DB_PORT") ?: ($driver === "pgsql" ? 5432 : 3306))
                 .";dbname=".(getenv("DB_DATABASE") ?: "srms");
            if ($driver === "pgsql") { $dsn .= ";sslmode=".(getenv("DB_SSLMODE") ?: "prefer"); }
            new PDO($dsn, getenv("DB_USERNAME") ?: "root", getenv("DB_PASSWORD") ?: "");
        }
        echo "Database reachable.\n"; exit(0);
    } catch (Throwable $e) {
        if (time() >= $deadline) { fwrite(STDERR, "Database unreachable: ".$e->getMessage()."\n"); exit(1); }
        sleep(2);
    }
} while (true);
'

php artisan migrate --force

# Seed ONLY a brand-new database. Never reseed over real data: the seeders
# create the initial admin and reference data, and re-running them against a
# live school would be destructive/confusing.
USER_COUNT="$(php artisan tinker --execute='echo App\Models\User::count();' 2>/dev/null | tail -n 1 | tr -dc '0-9')"
if [ "${USER_COUNT:-0}" = "0" ]; then
    echo "Empty database — seeding initial data (admin from SRMS_ADMIN_EMAIL/SRMS_ADMIN_PASSWORD)."
    php artisan db:seed --force
else
    echo "Database already has ${USER_COUNT} users — skipping seed."
fi

php artisan storage:link || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

# php-fpm in the background, nginx in the foreground (PID 1 signal handling).
php-fpm -D
exec nginx -g 'daemon off;'
