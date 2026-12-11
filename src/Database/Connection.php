<?php

declare(strict_types=1);

namespace App\Database;

use App\Support\Env;
use PDO;

/// Crea la conexión PDO a PostgreSQL con los datos del .env.
final class Connection
{
    public static function desdeEntorno(): PDO
    {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            Env::get('DB_HOST', 'localhost'),
            Env::get('DB_PORT', '5432'),
            Env::get('DB_NAME', 'transferencista_dev'),
        );

        $pdo = new PDO($dsn, Env::get('DB_USER', 'postgres'), Env::get('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        // Todas las fechas se guardan en UTC; la app las muestra en hora local.
        $pdo->exec("SET TIME ZONE 'UTC'");

        return $pdo;
    }
}
