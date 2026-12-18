#!/bin/sh
set -eu

cd /var/www/html

mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    storage/app/public \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

run_as_www() {
    setpriv --reuid=www-data --regid=www-data --init-groups --inh-caps=-all "$@"
}

php <<'PHP'
<?php
$host = getenv('DB_HOST') ?: 'mysql';
$port = getenv('DB_PORT') ?: '3306';
$user = getenv('DB_USERNAME') ?: 'party';
$pass = getenv('DB_PASSWORD') ?: '';
$db = getenv('DB_DATABASE') ?: 'party_stash';

for ($i = 0; $i < 60; $i++) {
    try {
        new PDO("mysql:host={$host};port={$port};dbname={$db}", $user, $pass);
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, "Waiting for MySQL...\n");
        sleep(2);
    }
}

fwrite(STDERR, "MySQL is not ready\n");
exit(1);
PHP

run_as_www php artisan package:discover --ansi --no-interaction

if [ "${1:-php-fpm}" = "php-fpm" ]; then
    run_as_www php artisan migrate --force --no-interaction
    php artisan storage:link || true
    run_as_www php artisan config:cache
    run_as_www php artisan route:cache
    run_as_www php artisan view:cache

    # php-fpm стартует мастером под root и сам сбрасывает воркеры на www-data
    # (user/group в www.conf). Под www-data мастер не может открыть
    # error_log /proc/self/fd/2 → FPM initialization failed.
    exec "$@"
fi

# Прочие команды (например, queue:work) запускаем под www-data.
exec setpriv --reuid=www-data --regid=www-data --init-groups --inh-caps=-all "$@"
