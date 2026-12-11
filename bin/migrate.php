<?php

declare(strict_types=1);

// Aplica las migraciones pendientes a la base configurada en .env.
// Uso: php bin/migrate.php

require __DIR__ . '/../vendor/autoload.php';

use App\Database\Connection;
use App\Database\Migrator;
use App\Support\Env;

Env::cargar(__DIR__ . '/../.env');

$aplicadas = (new Migrator(Connection::desdeEntorno(), __DIR__ . '/../migrations'))->migrar();

echo $aplicadas === []
    ? "Sin migraciones pendientes.\n"
    : 'Aplicadas: ' . implode(', ', $aplicadas) . "\n";
