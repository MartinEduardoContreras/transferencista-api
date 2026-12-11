<?php

declare(strict_types=1);

namespace App\Models;

/// Transferencia (pedido) de un producto a un distribuidor durante la visita.
final readonly class VisitTransfer
{
    public function __construct(
        public string $id,
        public string $product,
        public string $distributor,
        public int $quantity,
    ) {
    }
}
