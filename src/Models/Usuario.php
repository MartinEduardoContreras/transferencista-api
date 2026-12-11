<?php

declare(strict_types=1);

namespace App\Models;

/// Usuario de la API. `passwordHash` nunca se devuelve en las respuestas JSON.
/// `sesionVersion` se compara con el token: si no coincide, el token ya no vale.
final readonly class Usuario
{
    public const ROLES = ['transferencista', 'supervisor', 'administrador'];

    public function __construct(
        public string $id,
        public string $email,
        public string $nombre,
        public string $passwordHash,
        public string $rol,
        public ?string $zona,
        public bool $activo,
        public int $sesionVersion = 0,
    ) {
    }
}
