<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Router;

require dirname(__DIR__) . '/src/bootstrap.php';

$request = Request::capture();
$response = Router::dispatch($request);
$response->send();
