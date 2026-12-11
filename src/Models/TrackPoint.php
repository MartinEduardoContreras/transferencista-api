<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

/// Punto del registro de trayecto durante la visita.
final readonly class TrackPoint
{
    public function __construct(
        public string $id,
        public DateTimeImmutable $timeAt,
        public GeoPoint $point,
        public float $distanceMeters,
    ) {
    }
}
