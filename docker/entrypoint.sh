#!/bin/sh
set -e

mkdir -p /var/www/html/storage/private/courses /var/www/html/storage/logs
chown -R www-data:www-data /var/www/html/storage
chmod -R 770 /var/www/html/storage

echo "[FortiLearn] Waiting for MySQL database connection..."
php -r '
$host = getenv("DB_HOST") ?: "db";
$port = getenv("DB_PORT") ?: "3306";
$db   = getenv("DB_DATABASE") ?: "fortilearn";
$user = getenv("DB_USERNAME") ?: "root";
$pass = getenv("DB_PASSWORD") ?: "";
for ($i = 0; $i < 30; $i++) {
    try {
        new PDO("mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4", $user, $pass, [
            PDO::ATTR_TIMEOUT => 3,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        echo "[FortiLearn] MySQL is ready.\n";
        exit(0);
    } catch (Throwable $e) {
        sleep(2);
    }
}
fwrite(STDERR, "[FortiLearn] Could not connect to MySQL after 60s.\n");
exit(1);
'

echo "[FortiLearn] Ensuring database schema and initial courses..."
php /var/www/html/database/seed.php

chown -R www-data:www-data /var/www/html/storage

exec "$@"
