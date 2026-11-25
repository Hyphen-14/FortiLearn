<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    private static bool $started = false;

    private static ?array $cachedUser = null;

    private static bool $userLoaded = false;

    private static string $testSessionId = '';

    public static function start(): void
    {
        if (self::$started) {
            return;
        }

        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
            $secure = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_name('FORTILEARN_SESSID');
            session_start();
        }

        if (! isset($_SESSION) || ! is_array($_SESSION)) {
            $_SESSION = [];
        }

        if (PHP_SAPI === 'cli' && self::$testSessionId === '') {
            self::$testSessionId = bin2hex(random_bytes(20));
        }

        self::$started = true;
    }

    public static function id(): string
    {
        self::start();
        if (PHP_SAPI === 'cli') {
            return self::$testSessionId;
        }

        return (string) session_id();
    }

    public static function regenerate(): void
    {
        self::start();
        $oldId = self::id();

        if (PHP_SAPI === 'cli') {
            self::$testSessionId = bin2hex(random_bytes(20));
        } elseif (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        try {
            Database::execute('DELETE FROM sessions WHERE id = ?', [$oldId]);
        } catch (\Throwable) {
        }

        Csrf::rotate();
    }

    public static function invalidate(): void
    {
        self::start();
        $oldId = self::id();

        try {
            Database::execute('DELETE FROM sessions WHERE id = ?', [$oldId]);
        } catch (\Throwable) {
        }

        $_SESSION = [];
        self::$cachedUser = null;
        self::$userLoaded = false;

        if (PHP_SAPI === 'cli') {
            self::$testSessionId = bin2hex(random_bytes(20));
        } elseif (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        Csrf::rotate();
    }

    public static function ageFlashData(): void
    {
        self::start();
        $_SESSION['_flash_old'] = $_SESSION['_flash_new'] ?? [];
        $_SESSION['_flash_new'] = [];
    }

    public static function flash(string $key, mixed $value): void
    {
        self::start();
        $_SESSION['_flash_new'][$key] = $value;
    }

    public static function getFlash(string $key, mixed $default = null): mixed
    {
        self::start();
        if (isset($_SESSION['_flash_new']) && array_key_exists($key, $_SESSION['_flash_new'])) {
            return $_SESSION['_flash_new'][$key];
        }
        if (isset($_SESSION['_flash_old']) && array_key_exists($key, $_SESSION['_flash_old'])) {
            return $_SESSION['_flash_old'][$key];
        }

        return $default;
    }

    public static function flashErrors(array $errors): void
    {
        self::flash('_errors', $errors);
    }

    public static function errors(): array
    {
        $errs = self::getFlash('_errors', []);

        return is_array($errs) ? $errs : [];
    }

    public static function flashInput(array $input): void
    {
        unset($input['password'], $input['password_confirmation'], $input['_token']);
        self::flash('_old_input', $input);
    }

    public static function old(string $key, mixed $default = ''): mixed
    {
        $old = self::getFlash('_old_input', []);
        if (is_array($old) && array_key_exists($key, $old)) {
            return $old[$key];
        }

        return $default;
    }

    public static function login(int $userId, Request $request): void
    {
        self::start();
        self::regenerate();
        $_SESSION['auth_user_id'] = $userId;
        self::$cachedUser = null;
        self::$userLoaded = false;
        self::syncDbSession($userId, $request);
    }

    public static function logout(): void
    {
        self::invalidate();
    }

    public static function syncDbSession(?int $userId, Request $request): void
    {
        $sid = self::id();
        if ($sid === '') {
            return;
        }

        try {
            $exists = Database::fetchScalar('SELECT COUNT(*) FROM sessions WHERE id = ?', [$sid]);
            if ((int) $exists > 0) {
                Database::execute(
                    'UPDATE sessions SET user_id = ?, ip_address = ?, user_agent = ?, last_activity = ? WHERE id = ?',
                    [$userId, $request->ip(), substr($request->userAgent(), 0, 500), time(), $sid]
                );
            } else {
                Database::execute(
                    'INSERT INTO sessions (id, user_id, ip_address, user_agent, payload, last_activity) VALUES (?, ?, ?, ?, ?, ?)',
                    [$sid, $userId, $request->ip(), substr($request->userAgent(), 0, 500), '', time()]
                );
            }
        } catch (\Throwable) {
        }
    }

    public static function revokeUserSessions(int $userId): void
    {
        try {
            Database::execute('DELETE FROM sessions WHERE user_id = ?', [$userId]);
        } catch (\Throwable) {
        }
    }

    public static function user(): ?array
    {
        self::start();
        $userId = isset($_SESSION['auth_user_id']) ? (int) $_SESSION['auth_user_id'] : 0;
        if ($userId <= 0) {
            return null;
        }

        if (self::$userLoaded && self::$cachedUser !== null && (int) self::$cachedUser['id'] === $userId) {
            return self::$cachedUser;
        }

        $row = Database::fetchOne('SELECT * FROM users WHERE id = ? LIMIT 1', [$userId]);
        self::$userLoaded = true;
        self::$cachedUser = $row;

        return $row;
    }

    public static function refreshUser(): ?array
    {
        self::$userLoaded = false;
        self::$cachedUser = null;

        return self::user();
    }

    public static function ensureActiveUser(Request $request): ?Response
    {
        self::start();
        $userId = isset($_SESSION['auth_user_id']) ? (int) $_SESSION['auth_user_id'] : 0;
        if ($userId <= 0) {
            return null;
        }

        $sid = self::id();
        try {
            $sessionExists = Database::fetchScalar('SELECT COUNT(*) FROM sessions WHERE id = ? AND user_id = ?', [$sid, $userId]);
            if ($sessionExists !== false && (int) $sessionExists === 0) {
                self::invalidate();

                return Response::redirect(Router::route('login'))
                    ->withErrors(['email' => 'Sesi Anda telah berakhir. Silakan masuk kembali.']);
            }
        } catch (\Throwable) {
        }

        $user = self::refreshUser();
        if ($user === null || ! (bool) $user['is_active']) {
            Audit::record('auth.session_terminated_inactive', $request, [], $userId);
            self::invalidate();

            return Response::redirect(Router::route('login'))
                ->withErrors(['email' => 'Akun Anda telah dinonaktifkan oleh administrator.']);
        }

        self::syncDbSession($userId, $request);

        return null;
    }

    public static function setIntendedUrl(string $url): void
    {
        self::start();
        if (str_starts_with($url, '/')) {
            $_SESSION['_intended_url'] = $url;
        }
    }

    public static function pullIntendedUrl(string $default): string
    {
        self::start();
        $intended = $_SESSION['_intended_url'] ?? null;
        unset($_SESSION['_intended_url']);

        if (is_string($intended) && str_starts_with($intended, '/') && ! str_starts_with($intended, '//')) {
            return $intended;
        }

        return $default;
    }
}
