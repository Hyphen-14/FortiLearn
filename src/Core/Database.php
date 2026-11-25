<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $driver = (string) Env::get('DB_CONNECTION', 'mysql');

        if ($driver === 'sqlite') {
            $dbPath = (string) Env::get('DB_DATABASE', ':memory:');
            $pdo = new PDO('sqlite:' . $dbPath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON;');
            self::$pdo = $pdo;

            return self::$pdo;
        }

        $host = (string) Env::get('DB_HOST', '127.0.0.1');
        $port = (string) Env::get('DB_PORT', '3306');
        $db   = (string) Env::get('DB_DATABASE', 'fortilearn');
        $user = (string) Env::get('DB_USERNAME', 'root');
        $pass = (string) (Env::get('DB_PASSWORD', '') ?? '');

        $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";

        self::$pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return self::$pdo;
    }

    public static function setConnection(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    public static function isSqlite(): bool
    {
        return self::connection()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    }

    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public static function fetchScalar(string $sql, array $params = []): mixed
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchColumn();
    }

    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    public static function insert(string $sql, array $params = []): int
    {
        $pdo = self::connection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $pdo->lastInsertId();
    }

    /**
     * @return array{items: array<int, array>, total: int, per_page: int, current_page: int, last_page: int}
     */
    public static function paginate(string $baseSql, array $params, int $perPage = 15, int $currentPage = 1): array
    {
        $currentPage = max(1, $currentPage);
        $perPage = max(1, $perPage);

        $countSql = "SELECT COUNT(*) FROM ({$baseSql}) AS _count_sub";
        $total = (int) self::fetchScalar($countSql, $params);
        $lastPage = max(1, (int) ceil($total / $perPage));
        if ($currentPage > $lastPage) {
            $currentPage = $lastPage;
        }
        $offset = ($currentPage - 1) * $perPage;

        $pagedSql = "{$baseSql} LIMIT " . (int) $perPage . " OFFSET " . (int) $offset;
        $items = self::fetchAll($pagedSql, $params);

        return [
            'items' => $items,
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $currentPage,
            'last_page' => $lastPage,
        ];
    }
}
