<?php

declare(strict_types=1);

namespace App\Models;

/// Revisión de un producto dentro de una visita (exhibición, inventario, etc.).
final readonly class VisitProduct
{
    public function __construct(
        public string $product,
        public bool $displayed,
        public bool $priceVisible,
        public bool $productVisible,
        public int $units,
        public bool $competition,
        public bool $pop,
        public bool $outOfStock,
        public ?string $photoKey,
    ) {
    }
}
