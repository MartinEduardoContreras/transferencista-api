<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

/// Registro de archivos sobre PostgreSQL con PDO.
final class PdoArchivoRepository implements ArchivoRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function buscar(string $clave): ?array
    {
        $consulta = $this->pdo->prepare(
            'SELECT clave, user_id, tipo, mime, tamano FROM archivos WHERE clave = :clave',
        );
        $consulta->execute(['clave' => $clave]);
        $fila = $consulta->fetch();

        if ($fila === false) {
            return null;
        }

        return [
            'clave' => (string) $fila['clave'],
            'usuario_id' => (string) $fila['user_id'],
            'tipo' => (string) $fila['tipo'],
            'mime' => (string) $fila['mime'],
            'tamano' => (int) $fila['tamano'],
        ];
    }

    public function registrar(string $clave, string $usuarioId, string $tipo, string $mime, int $tamano): void
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO archivos (clave, user_id, tipo, mime, tamano)
             VALUES (:clave, :usuario, :tipo, :mime, :tamano)',
        );
        $consulta->execute([
            'clave' => $clave,
            'usuario' => $usuarioId,
            'tipo' => $tipo,
            'mime' => $mime,
            'tamano' => $tamano,
        ]);
    }
}
