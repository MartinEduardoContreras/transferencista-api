<?php

declare(strict_types=1);

namespace App\Repositories;

/// Registro de archivos subidos (fotos y firmas). El contenido está en el almacenamiento.
/// La implementación real está en PdoArchivoRepository.
interface ArchivoRepository
{
    /** @return array{clave: string, usuario_id: string, tipo: string, mime: string, tamano: int}|null */
    public function buscar(string $clave): ?array;

    public function registrar(string $clave, string $usuarioId, string $tipo, string $mime, int $tamano): void;
}
