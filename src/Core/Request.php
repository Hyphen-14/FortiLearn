<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $queryParams,
        private readonly array $postParams,
        private readonly array $files,
        private readonly array $server
    ) {}

    public static function capture(): self
    {
        $rawMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $method = $rawMethod;

        if ($rawMethod === 'POST' && isset($_POST['_method']) && is_string($_POST['_method'])) {
            $spoofed = strtoupper(trim($_POST['_method']));
            if (in_array($spoofed, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $spoofed;
            }
        }

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $qPos = strpos($uri, '?');
        $path = $qPos !== false ? substr($uri, 0, $qPos) : $uri;
        $path = rawurldecode($path);
        $path = '/' . trim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        $post = $_POST;
        if ($rawMethod === 'POST' && empty($post) && str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
            $rawBody = file_get_contents('php://input');
            if (is_string($rawBody) && $rawBody !== '') {
                $decoded = json_decode($rawBody, true);
                if (is_array($decoded)) {
                    $post = $decoded;
                }
            }
        }

        return new self($method, $path, $_GET, $post, $_FILES, $_SERVER);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->queryParams;
        }

        return $this->queryParams[$key] ?? $default;
    }

    public function input(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return array_merge($this->queryParams, $this->postParams);
        }

        if (array_key_exists($key, $this->postParams)) {
            return $this->postParams[$key];
        }

        return $this->queryParams[$key] ?? $default;
    }

    public function post(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->postParams;
        }

        return $this->postParams[$key] ?? $default;
    }

    public function boolean(string $key): bool
    {
        $val = $this->input($key);

        return in_array($val, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    public function file(string $key): ?array
    {
        if (! isset($this->files[$key]) || ! is_array($this->files[$key])) {
            return null;
        }
        if (($this->files[$key]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $this->files[$key];
    }

    public function hasFile(string $key): bool
    {
        $f = $this->file($key);

        return $f !== null && ($f['tmp_name'] ?? '') !== '';
    }

    public function header(string $name): ?string
    {
        $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if (isset($this->server[$serverKey])) {
            return (string) $this->server[$serverKey];
        }
        if (strcasecmp($name, 'Content-Type') === 0 && isset($this->server['CONTENT_TYPE'])) {
            return (string) $this->server['CONTENT_TYPE'];
        }

        return null;
    }

    public function expectsJson(): bool
    {
        $accept = (string) ($this->header('Accept') ?? '');

        return str_contains($accept, 'application/json') || $this->header('X-Requested-With') === 'XMLHttpRequest';
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public function userAgent(): string
    {
        return (string) ($this->server['HTTP_USER_AGENT'] ?? '');
    }

    public function referer(): string
    {
        $ref = (string) ($this->server['HTTP_REFERER'] ?? '');
        if ($ref === '') {
            return '/';
        }
        $parsed = parse_url($ref);
        $path = $parsed['path'] ?? '/';
        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';

        return $path . $query;
    }
}
