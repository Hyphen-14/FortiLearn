<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method: string, pattern: string, regex: string, paramNames: array<int, string>, handler: callable|array, name: ?string, middlewares: array<int, string>}> */
    private static array $routes = [];

    /** @var array<string, int> */
    private static array $namedRoutes = [];

    private static ?string $currentRouteName = null;

    public static function reset(): void
    {
        self::$routes = [];
        self::$namedRoutes = [];
        self::$currentRouteName = null;
    }

    public static function add(
        string $method,
        string $pattern,
        callable|array $handler,
        ?string $name = null,
        array $middlewares = [],
        array $wheres = []
    ): void {
        $normalizedPattern = '/' . trim($pattern, '/');
        if ($normalizedPattern !== '/') {
            $normalizedPattern = rtrim($normalizedPattern, '/');
        }

        $paramNames = [];
        $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', static function (array $m) use (&$paramNames, $wheres): string {
            $param = $m[1];
            $paramNames[] = $param;
            $subPattern = $wheres[$param] ?? '[^/]+';

            return '(' . $subPattern . ')';
        }, $normalizedPattern);

        $idx = count(self::$routes);
        self::$routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalizedPattern,
            'regex' => '#^' . $regex . '$#',
            'paramNames' => $paramNames,
            'handler' => $handler,
            'name' => $name,
            'middlewares' => $middlewares,
        ];

        if ($name !== null) {
            self::$namedRoutes[$name] = $idx;
        }
    }

    public static function route(string $name, mixed $params = [], array $query = []): string
    {
        if (! isset(self::$namedRoutes[$name])) {
            return '/';
        }

        $route = self::$routes[self::$namedRoutes[$name]];
        $url = $route['pattern'];

        if (! is_array($params)) {
            $params = count($route['paramNames']) > 0 ? [$route['paramNames'][0] => $params] : [];
        }

        $positionalIdx = 0;
        foreach ($route['paramNames'] as $paramName) {
            $val = $params[$paramName] ?? ($params[$positionalIdx] ?? '');
            unset($params[$paramName], $params[$positionalIdx]);
            $positionalIdx++;
            $url = str_replace('{' . $paramName . '}', rawurlencode((string) $val), $url);
        }

        $extraQuery = array_merge($params, $query);
        if (! empty($extraQuery)) {
            $qs = http_build_query($extraQuery);
            if ($qs !== '') {
                $url .= '?' . $qs;
            }
        }

        return $url;
    }

    public static function currentRouteName(): ?string
    {
        return self::$currentRouteName;
    }

    public static function routeIs(string ...$patterns): bool
    {
        if (self::$currentRouteName === null) {
            return false;
        }

        foreach ($patterns as $pattern) {
            if ($pattern === self::$currentRouteName) {
                return true;
            }
            $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#';
            if (preg_match($regex, self::$currentRouteName) === 1) {
                return true;
            }
        }

        return false;
    }

    public static function dispatch(Request $request): Response
    {
        Session::start();
        Session::ageFlashData();

        try {
            $activeGuard = Session::ensureActiveUser($request);
            if ($activeGuard !== null) {
                return SecurityHeaders::apply($activeGuard);
            }

            $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
            $path = $request->path();
            $pathMatchedDifferentMethod = false;

            foreach (self::$routes as $route) {
                if (preg_match($route['regex'], $path, $matches) !== 1) {
                    continue;
                }

                if ($route['method'] !== $method) {
                    $pathMatchedDifferentMethod = true;
                    continue;
                }

                self::$currentRouteName = $route['name'];

                if (! Csrf::verify($request)) {
                    Audit::record('security.csrf_rejected', $request, ['path' => $path, 'method' => $method]);
                    if ($request->expectsJson()) {
                        return SecurityHeaders::apply(Response::json(['message' => 'CSRF token mismatch.'], 419));
                    }

                    return SecurityHeaders::apply(Response::html(View::make('errors.error', [
                        'code' => 419,
                        'title' => 'Sesi Kedaluwarsa (419)',
                        'message' => 'Token keamanan formulir tidak valid atau sudah kedaluwarsa. Silakan muat ulang halaman dan coba kembali.',
                    ]), 419));
                }

                $mwResponse = self::runMiddlewares($route['middlewares'], $request);
                if ($mwResponse !== null) {
                    return SecurityHeaders::apply($mwResponse);
                }

                $params = [];
                foreach ($route['paramNames'] as $i => $pName) {
                    $params[$pName] = $matches[$i + 1] ?? '';
                }

                $handler = $route['handler'];
                if (is_array($handler)) {
                    [$class, $action] = $handler;
                    $controller = new $class();
                    $response = $controller->{$action}($request, ...array_values($params));
                } else {
                    $response = $handler($request, ...array_values($params));
                }

                if (is_string($response)) {
                    $response = Response::html($response);
                }

                return SecurityHeaders::apply($response);
            }

            if ($pathMatchedDifferentMethod) {
                return SecurityHeaders::apply(self::errorResponse($request, 405, 'Metode HTTP Tidak Diizinkan'));
            }

            return SecurityHeaders::apply(self::errorResponse($request, 404, 'Halaman Tidak Ditemukan'));
        } catch (HttpResponseException $e) {
            return SecurityHeaders::apply($e->response());
        }
    }

    private static function runMiddlewares(array $middlewares, Request $request): ?Response
    {
        foreach ($middlewares as $mw) {
            if ($mw === 'guest') {
                $user = Session::user();
                if ($user !== null) {
                    $dest = match ($user['role'] ?? 'student') {
                        'admin' => self::route('admin.dashboard'),
                        'instructor' => self::route('instructor.dashboard'),
                        default => self::route('catalog.index'),
                    };

                    return Response::redirect($dest);
                }
            } elseif ($mw === 'auth') {
                if (Session::user() === null) {
                    if ($request->method() === 'GET') {
                        Session::setIntendedUrl($request->path());
                    }

                    return Response::redirect(self::route('login'));
                }
            } elseif (str_starts_with($mw, 'role:')) {
                $allowedRoles = explode(',', substr($mw, 5));
                $user = Session::user();
                if ($user === null) {
                    return Response::redirect(self::route('login'));
                }
                if (! (bool) $user['is_active']) {
                    Session::invalidate();

                    return Response::redirect(self::route('login'))
                        ->withErrors(['email' => 'Akun dinonaktifkan oleh administrator.']);
                }
                if (! in_array((string) $user['role'], $allowedRoles, true)) {
                    Audit::record('access.role_denied', $request, [
                        'required_roles' => $allowedRoles,
                        'actual_role' => $user['role'],
                        'path' => $request->path(),
                    ]);

                    return self::errorResponse($request, 403, 'Anda tidak memiliki hak akses ke halaman ini.');
                }
            } elseif (str_starts_with($mw, 'throttle:')) {
                [$maxStr, $minutesStr] = explode(',', substr($mw, 9)) + [10, 1];
                $max = max(1, (int) $maxStr);
                $decaySeconds = max(1, (int) $minutesStr) * 60;
                $key = 'route:' . (self::$currentRouteName ?? $request->path()) . '|' . $request->ip();

                if (RateLimiter::tooManyAttempts($key, $max)) {
                    $retryAfter = RateLimiter::availableIn($key);

                    return self::errorResponse($request, 429, "Terlalu banyak permintaan. Silakan coba lagi dalam {$retryAfter} detik.")
                        ->withHeader('Retry-After', (string) $retryAfter);
                }
                RateLimiter::hit($key, $decaySeconds);
            }
        }

        return null;
    }

    private static function errorResponse(Request $request, int $code, string $message): Response
    {
        if ($request->expectsJson()) {
            return Response::json(['error' => $message], $code);
        }

        return Response::html(View::make('errors.error', [
            'code' => $code,
            'title' => "Error {$code}",
            'message' => $message,
        ]), $code);
    }
}
