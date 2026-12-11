<?php

declare(strict_types=1);

namespace App\Models;

/// Coordenada GPS con su precisión en metros.
final readonly class GeoPoint
{
    public function __construct(
        public float $lat,
        public float $lng,
        public float $acc,
    ) {
    }
}
