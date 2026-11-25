<?php

declare(strict_types=1);

namespace App\Core;

use Closure;

final class Response
{
    /** @var array<string, string> */
    private array $headers = [];

    private ?Closure $streamCallback = null;

    public function __construct(
        private string $body = '',
        private int $status = 200,
        array $headers = []
    ) {
        foreach ($headers as $k => $v) {
            $this->headers[$k] = (string) $v;
        }
    }

    public static function html(string $html, int $status = 200, array $headers = []): self
    {
        $headers['Content-Type'] ??= 'text/html; charset=UTF-8';

        return new self($html, $status, $headers);
    }

    public static function json(array $data, int $status = 200, array $headers = []): self
    {
        $headers['Content-Type'] = 'application/json; charset=UTF-8';

        return new self((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, $headers);
    }

    public static function redirect(string $url, int $status = 302): self
    {
        if ($url === '' || (! str_starts_with($url, '/') && ! str_starts_with($url, 'http://localhost') && ! str_starts_with($url, 'http://127.0.0.1'))) {
            $url = '/';
        }

        return new self('', $status, ['Location' => $url]);
    }

    public static function stream(Closure $callback, int $status = 200, array $headers = []): self
    {
        $res = new self('', $status, $headers);
        $res->streamCallback = $callback;

        return $res;
    }

    public function withFlash(string $key, mixed $value): self
    {
        Session::flash($key, $value);

        return $this;
    }

    public function withErrors(array $errors): self
    {
        Session::flashErrors($errors);

        return $this;
    }

    public function withInput(?array $input = null): self
    {
        Session::flashInput($input ?? $_POST);

        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        if ($this->streamCallback !== null && $this->body === '') {
            ob_start();
            ($this->streamCallback)();
            $this->body = (string) ob_get_clean();
            $this->streamCallback = null;
        }

        return $this->body;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $k => $v) {
            if (strcasecmp($k, $name) === 0) {
                return $v;
            }
        }

        return null;
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function send(): void
    {
        if (! headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header("{$name}: {$value}", true);
            }
        }

        if ($this->streamCallback !== null) {
            ($this->streamCallback)();

            return;
        }

        echo $this->body;
    }
}
