<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\HttpResponseException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return Csrf::field();
}

function method_field(string $method): string
{
    return '<input type="hidden" name="_method" value="' . e(strtoupper($method)) . '">';
}

function route(string $name, mixed $params = [], array $query = []): string
{
    return Router::route($name, $params, $query);
}

function route_is(string ...$patterns): bool
{
    return Router::routeIs(...$patterns);
}

function auth_user(): ?array
{
    return Session::user();
}

function auth_check(): bool
{
    return Session::user() !== null;
}

function auth_id(): ?int
{
    $u = Session::user();

    return $u !== null ? (int) $u['id'] : null;
}

function is_admin(?array $user = null): bool
{
    $user ??= Session::user();

    return $user !== null && ($user['role'] ?? '') === 'admin';
}

function is_instructor(?array $user = null): bool
{
    $user ??= Session::user();

    return $user !== null && ($user['role'] ?? '') === 'instructor';
}

function is_student(?array $user = null): bool
{
    $user ??= Session::user();

    return $user !== null && ($user['role'] ?? '') === 'student';
}

function sidebar_enrolled_count(): int
{
    $uid = auth_id();
    if ($uid === null) {
        return 0;
    }

    try {
        return (int) \App\Core\Database::fetchScalar('SELECT COUNT(*) FROM enrollments WHERE user_id = ?', [$uid]);
    } catch (\Throwable) {
        return 0;
    }
}

function user_has_enrolled(int $courseId, ?int $userId = null): bool
{
    $uid = $userId ?? auth_id();
    if ($uid === null || $uid <= 0) {
        return false;
    }

    try {
        return (int) \App\Core\Database::fetchScalar(
            'SELECT COUNT(*) FROM enrollments WHERE user_id = ? AND course_id = ?',
            [$uid, $courseId]
        ) > 0;
    } catch (\Throwable) {
        return false;
    }
}

function old(string $key, mixed $default = ''): mixed
{
    return Session::old($key, $default);
}

function errors(): array
{
    return Session::errors();
}

function has_error(string $key): bool
{
    $errs = Session::errors();

    return isset($errs[$key]) && $errs[$key] !== '';
}

function first_error(string $key): ?string
{
    $errs = Session::errors();
    if (! isset($errs[$key])) {
        return null;
    }

    return is_array($errs[$key]) ? (string) ($errs[$key][0] ?? '') : (string) $errs[$key];
}

function all_error_messages(): array
{
    $messages = [];
    foreach (Session::errors() as $err) {
        if (is_array($err)) {
            foreach ($err as $msg) {
                $messages[] = (string) $msg;
            }
        } else {
            $messages[] = (string) $err;
        }
    }

    return $messages;
}

function flash(string $key, mixed $default = null): mixed
{
    return Session::getFlash($key, $default);
}

function request_query(?string $key = null, mixed $default = null): mixed
{
    if ($key === null) {
        return $_GET;
    }

    return $_GET[$key] ?? $default;
}

function format_date(?string $dateStr, string $format = 'd M Y, H:i'): string
{
    if ($dateStr === null || $dateStr === '') {
        return '—';
    }
    $ts = strtotime($dateStr);

    return $ts !== false ? date($format, $ts) : $dateStr;
}

function abort_http(int $code, string $message = ''): never
{
    $req = Request::capture();
    if ($req->expectsJson()) {
        throw new HttpResponseException(Response::json(['error' => $message !== '' ? $message : "HTTP {$code}"], $code));
    }

    $defaultTitles = [
        403 => 'Akses Ditolak (403)',
        404 => 'Halaman Tidak Ditemukan (404)',
        419 => 'Sesi Kedaluwarsa (419)',
        429 => 'Terlalu Banyak Permintaan (429)',
    ];

    $html = View::make('errors.error', [
        'code' => $code,
        'title' => $defaultTitles[$code] ?? "Error {$code}",
        'message' => $message !== '' ? $message : ($defaultTitles[$code] ?? 'Terjadi kesalahan.'),
    ]);

    throw new HttpResponseException(Response::html($html, $code));
}

function render_pagination(array $paginator): string
{
    $lastPage = (int) ($paginator['last_page'] ?? 1);
    $currentPage = (int) ($paginator['current_page'] ?? 1);
    if ($lastPage <= 1) {
        return '';
    }

    $query = $_GET;
    $buildUrl = static function (int $page) use ($query): string {
        $q = $query;
        $q['page'] = $page;
        $uri = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?') ?: '/';

        return $uri . '?' . http_build_query($q);
    };

    $html = '<nav aria-label="Navigasi Halaman" class="flex items-center justify-between gap-2 pt-3">';
    $html .= '<span class="text-xs text-slate-500 font-mono tabular-nums">Halaman ' . $currentPage . ' dari ' . $lastPage . ' (' . (int) ($paginator['total'] ?? 0) . ' data)</span>';
    $html .= '<div class="flex items-center gap-1.5">';

    if ($currentPage > 1) {
        $html .= '<a href="' . e($buildUrl($currentPage - 1)) . '" class="min-h-[36px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition">Sebelumnya</a>';
    }

    $start = max(1, $currentPage - 2);
    $end = min($lastPage, $currentPage + 2);
    for ($p = $start; $p <= $end; $p++) {
        $activeClass = $p === $currentPage
            ? 'bg-emerald-600 text-white border-emerald-600'
            : 'bg-white hover:bg-slate-50 text-slate-700 border-slate-200';
        $html .= '<a href="' . e($buildUrl($p)) . '" class="min-h-[36px] min-w-[36px] inline-flex items-center justify-center px-2.5 py-1.5 rounded-lg border text-xs font-mono font-bold tabular-nums transition ' . $activeClass . '">' . $p . '</a>';
    }

    if ($currentPage < $lastPage) {
        $html .= '<a href="' . e($buildUrl($currentPage + 1)) . '" class="min-h-[36px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 transition">Berikutnya</a>';
    }

    $html .= '</div></nav>';

    return $html;
}
