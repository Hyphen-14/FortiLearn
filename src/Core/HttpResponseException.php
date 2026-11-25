<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class HttpResponseException extends RuntimeException
{
    public function __construct(private readonly Response $response)
    {
        parent::__construct('HTTP ' . $response->status(), $response->status());
    }

    public function response(): Response
    {
        return $this->response;
    }
}
