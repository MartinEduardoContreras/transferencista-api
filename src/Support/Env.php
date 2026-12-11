<?php

declare(strict_types=1);

namespace App\Support;

/// Lee el archivo .env (clave=valor, una por línea). No sobrescribe variables ya definidas.
final class Env
{
    /** @var array<string, string> */
    private static array $valores = [];

    public static function cargar(string $archivo): void
    {
        if (!is_file($archivo)) {
            return;
        }

        foreach (file($archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linea) {
            $linea = trim($linea);
            if ($linea === '' || str_starts_with($linea, '#') || !str_contains($linea, '=')) {
                continue;
            }
            [$clave, $valor] = array_map('trim', explode('=', $linea, 2));
            self::$valores[$clave] ??= $valor;
        }
    }

    public static function get(string $clave, string $porDefecto = ''): string
    {
        return self::$valores[$clave] ?? $porDefecto;
    }
}
