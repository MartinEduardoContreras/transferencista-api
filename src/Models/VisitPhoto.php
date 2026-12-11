<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

/// Foto de exhibición (antes o después). `storageKey` es la ubicación del archivo
/// en el almacenamiento del servidor; se llena cuando la foto se sube.
final readonly class VisitPhoto
{
    public function __construct(
        public string $id,
        public string $kind,
        public DateTimeImmutable $takenAt,
        public ?string $storageKey,
    ) {
    }
}
