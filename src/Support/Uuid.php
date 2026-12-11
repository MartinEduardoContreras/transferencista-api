<?php

declare(strict_types=1);

namespace App\Support;

/// Genera UUID versión 4 sin depender de extensiones de PostgreSQL.
final class Uuid
{
    public static function nuevo(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /// Acepta solo UUID con formato estándar (8-4-4-4-12 hexadecimales), sin importar mayúsculas.
    public static function esValido(string $valor): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $valor) === 1;
    }
}
