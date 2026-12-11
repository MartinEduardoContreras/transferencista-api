<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Database\Connection;
use App\Http\Aplicacion;
use App\Support\Env;

Env::cargar(__DIR__ . '/../.env');

Aplicacion::crear(Connection::desdeEntorno(), Env::get('JWT_SECRETO'))->run();
