<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Usuario;

/// Acceso a usuarios. La implementación real está en PdoUsuarioRepository.
interface UsuarioRepository
{
    public function buscarPorEmail(string $email): ?Usuario;

    public function buscar(string $id): ?Usuario;

    /** @return list<Usuario> */
    public function todos(): array;

    public function guardar(Usuario $usuario): void;
}
