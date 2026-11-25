<?php

declare(strict_types=1);

namespace App\Core;

final class Env
{
    private static array $loaded = [];

    public static function load(string $filePath): void
    {
        if (! is_file($filePath)) {
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }

            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));

            if ($key === '') {
                continue;
            }

            if (strlen($val) >= 2 && $val[0] === "'" && str_ends_with($val, "'")) {
                $val = substr($val, 1, -1);
            } elseif (strlen($val) >= 2 && $val[0] === '"' && str_ends_with($val, '"')) {
                $val = substr($val, 1, -1);
                $val = preg_replace_callback('/\$\{([A-Z0-9_]+)\}/i', static function (array $m): string {
                    return (string) self::get($m[1], '');
                }, $val) ?? $val;
            } else {
                $commentPos = strpos($val, ' #');
                if ($commentPos !== false) {
                    $val = trim(substr($val, 0, $commentPos));
                }
            }

            self::$loaded[$key] = $val;
            if (getenv($key) === false) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
            }
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $_ENV)) {
            $val = $_ENV[$key];
        } else {
            $envVal = getenv($key);
            $val = $envVal !== false ? $envVal : (self::$loaded[$key] ?? null);
        }

        if ($val === null) {
            return $default;
        }

        $lower = strtolower((string) $val);
        if ($lower === 'null' || $lower === '(null)') {
            return null;
        }
        if ($lower === 'true' || $lower === '(true)') {
            return true;
        }
        if ($lower === 'false' || $lower === '(false)') {
            return false;
        }

        return $val;
    }
}
