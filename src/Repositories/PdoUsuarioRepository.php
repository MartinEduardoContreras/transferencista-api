<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Usuario;
use PDO;

/// Implementación de usuarios sobre PostgreSQL con PDO.
final class PdoUsuarioRepository implements UsuarioRepository
{
    private const COLUMNAS = 'id, email, name, password_hash, role, zone, active';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function buscarPorEmail(string $email): ?Usuario
    {
        $consulta = $this->pdo->prepare('SELECT ' . self::COLUMNAS . ' FROM users WHERE email = :email');
        $consulta->execute(['email' => mb_strtolower(trim($email))]);
        $fila = $consulta->fetch();

        return $fila === false ? null : self::desdeFila($fila);
    }

    public function buscar(string $id): ?Usuario
    {
        $consulta = $this->pdo->prepare('SELECT ' . self::COLUMNAS . ' FROM users WHERE id = :id');
        $consulta->execute(['id' => $id]);
        $fila = $consulta->fetch();

        return $fila === false ? null : self::desdeFila($fila);
    }

    public function todos(): array
    {
        $filas = $this->pdo->query('SELECT ' . self::COLUMNAS . ' FROM users ORDER BY name')->fetchAll();

        return array_map(self::desdeFila(...), $filas);
    }

    public function guardar(Usuario $usuario): void
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO users (id, email, name, password_hash, role, zone, active)
             VALUES (:id, :email, :name, :password_hash, :role, :zone, :active)
             ON CONFLICT (id) DO UPDATE SET
                email = EXCLUDED.email,
                name = EXCLUDED.name,
                password_hash = EXCLUDED.password_hash,
                role = EXCLUDED.role,
                zone = EXCLUDED.zone,
                active = EXCLUDED.active'
        );
        $consulta->execute([
            'id' => $usuario->id,
            'email' => mb_strtolower(trim($usuario->email)),
            'name' => $usuario->nombre,
            'password_hash' => $usuario->passwordHash,
            'role' => $usuario->rol,
            'zone' => $usuario->zona,
            // PDO envía booleanos como '' o '1' en PostgreSQL; usamos texto explícito.
            'active' => $usuario->activo ? 'true' : 'false',
        ]);
    }

    /** @param array<string, mixed> $fila */
    private static function desdeFila(array $fila): Usuario
    {
        return new Usuario(
            id: (string) $fila['id'],
            email: (string) $fila['email'],
            nombre: (string) $fila['name'],
            passwordHash: (string) $fila['password_hash'],
            rol: (string) $fila['role'],
            zona: $fila['zone'] === null ? null : (string) $fila['zone'],
            activo: $fila['active'] === true || $fila['active'] === 't' || $fila['active'] === 'true' || $fila['active'] === '1',
        );
    }
}
