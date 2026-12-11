<?php

declare(strict_types=1);

namespace App\Models;

/// Promoción, bonificación u obsequio registrado en la visita.
final readonly class VisitPromotion
{
    public const TIPOS = ['promocion', 'bonificacion', 'obsequio'];

    public function __construct(
        public string $id,
        public string $kind,
        public string $description,
        public ?string $product,
        public ?int $quantity,
        public ?int $bonusQuantity,
    ) {
    }
}
