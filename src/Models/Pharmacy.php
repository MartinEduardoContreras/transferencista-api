<?php

declare(strict_types=1);

namespace App\Models;

/// Farmacia o punto de venta.
final readonly class Pharmacy
{
    public function __construct(
        public string $id,
        public string $name,
        public string $chain,
        public string $zone,
        public string $address,
        public string $manager,
        public int $priority,
    ) {
    }
}
