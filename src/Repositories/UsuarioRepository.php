<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Usuario;
use DateTimeImmutable;

/// Acceso a usuarios y a los intentos fallidos de inicio de sesión.
/// La implementación real está en PdoUsuarioRepository.
interface UsuarioRepository
{
    public function buscarPorEmail(string $email): ?Usuario;

    public function buscar(string $id): ?Usuario;

    /** @return list<Usuario> */
    public function todos(): array;

    public function guardar(Usuario $usuario): void;

    /** Invalida todos los tokens emitidos al usuario. */
    public function invalidarSesiones(string $id): void;

    public function registrarIntentoFallido(string $correo, string $ip): void;

    public function intentosFallidosDesde(string $correo, DateTimeImmutable $desde): int;

    public function intentosFallidosDesdeIp(string $ip, DateTimeImmutable $desde): int;

    public function borrarIntentosFallidos(string $correo): void;
}
