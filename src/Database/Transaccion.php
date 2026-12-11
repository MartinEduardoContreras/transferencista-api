<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use Throwable;

/// Ejecuta una operación en una transacción. Si ya hay una transacción abierta
/// (por ejemplo, la prueba de integración), reutiliza esa en lugar de abrir otra.
final class Transaccion
{
    public static function ejecutar(PDO $pdo, callable $operacion): mixed
    {
        if ($pdo->inTransaction()) {
            return $operacion();
        }

        $pdo->beginTransaction();
        try {
            $resultado = $operacion();
            $pdo->commit();

            return $resultado;
        } catch (Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }
}
