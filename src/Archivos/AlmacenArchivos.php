<?php

declare(strict_types=1);

namespace App\Archivos;

use App\Support\Uuid;
use RuntimeException;

/// Guarda y lee el contenido de los archivos en una carpeta del servidor, fuera de public/.
/// La carpeta sale de ARCHIVOS_DIR en .env; por defecto es ./almacen/archivos.
final class AlmacenArchivos
{
    public const TAMANO_MAXIMO = 5 * 1024 * 1024;

    /** @var array<string, string> mime => extensión */
    public const TIPOS_PERMITIDOS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public function __construct(private readonly string $directorio)
    {
    }

    /** Guarda el contenido y devuelve la clave con la que se referencia. */
    public function guardar(string $contenido, string $mime): string
    {
        $extension = self::TIPOS_PERMITIDOS[$mime] ?? throw new RuntimeException('Tipo de archivo no permitido.');

        if (!is_dir($this->directorio) && !mkdir($this->directorio, 0770, true) && !is_dir($this->directorio)) {
            throw new RuntimeException('No se pudo crear la carpeta de archivos.');
        }

        $clave = Uuid::nuevo() . '.' . $extension;
        if (file_put_contents($this->ruta($clave), $contenido, LOCK_EX) === false) {
            throw new RuntimeException('No se pudo guardar el archivo.');
        }

        return $clave;
    }

    public function leer(string $clave): ?string
    {
        if (!self::claveValida($clave) || !is_file($this->ruta($clave))) {
            return null;
        }

        $contenido = file_get_contents($this->ruta($clave));

        return $contenido === false ? null : $contenido;
    }

    /** Las claves son UUID v4 con extensión conocida; así no hay rutas que recorrer. */
    public static function claveValida(string $clave): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.(jpg|png)$/', $clave) === 1;
    }

    private function ruta(string $clave): string
    {
        return rtrim($this->directorio, '/\\') . DIRECTORY_SEPARATOR . $clave;
    }
}
