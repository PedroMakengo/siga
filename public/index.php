<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Config;
use App\Core\Kernel;
use App\Core\Request;

// Com `php -S`, os ficheiros estáticos são servidos directamente.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require dirname(__DIR__) . '/vendor/autoload.php';

$contentor = App::arrancar(dirname(__DIR__));
$pedido = Request::capturar((string) $contentor->get(Config::class)->get('app.base'));
$contentor->get(Kernel::class)->tratar($pedido)->enviar();
