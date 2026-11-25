<?php

declare(strict_types=1);

use App\Core\Autoloader;
use App\Core\Env;
use App\Core\Router;
use App\Core\View;

$baseDir = dirname(__DIR__);

require_once $baseDir . '/src/Core/Autoloader.php';
Autoloader::register($baseDir);

Env::load($baseDir . '/.env');

date_default_timezone_set('Asia/Jakarta');

View::setViewsDirectory($baseDir . '/views');

require_once $baseDir . '/src/helpers.php';

Router::reset();
require $baseDir . '/src/routes.php';
