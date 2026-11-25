<?php

declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    public static function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        $now = time();
        $hashed = hash('sha256', $key);
        $row = Database::fetchOne('SELECT attempts, reset_at FROM rate_limits WHERE rate_key = ?', [$hashed]);

        if ($row === null) {
            return false;
        }

        if ((int) $row['reset_at'] <= $now) {
            Database::execute('DELETE FROM rate_limits WHERE rate_key = ?', [$hashed]);

            return false;
        }

        return (int) $row['attempts'] >= $maxAttempts;
    }

    public static function availableIn(string $key): int
    {
        $now = time();
        $hashed = hash('sha256', $key);
        $row = Database::fetchOne('SELECT reset_at FROM rate_limits WHERE rate_key = ?', [$hashed]);

        if ($row === null) {
            return 0;
        }

        return max(1, (int) $row['reset_at'] - $now);
    }

    public static function hit(string $key, int $decaySeconds = 60): void
    {
        $now = time();
        $hashed = hash('sha256', $key);
        $row = Database::fetchOne('SELECT attempts, reset_at FROM rate_limits WHERE rate_key = ?', [$hashed]);

        if ($row === null || (int) $row['reset_at'] <= $now) {
            Database::execute('DELETE FROM rate_limits WHERE rate_key = ?', [$hashed]);
            Database::execute(
                'INSERT INTO rate_limits (rate_key, attempts, reset_at) VALUES (?, 1, ?)',
                [$hashed, $now + $decaySeconds]
            );

            return;
        }

        Database::execute(
            'UPDATE rate_limits SET attempts = attempts + 1 WHERE rate_key = ?',
            [$hashed]
        );
    }

    public static function clear(string $key): void
    {
        $hashed = hash('sha256', $key);
        Database::execute('DELETE FROM rate_limits WHERE rate_key = ?', [$hashed]);
    }
}
