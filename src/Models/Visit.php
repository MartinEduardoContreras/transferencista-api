<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

/// Visita a una farmacia con todos sus detalles.
final readonly class Visit
{
    /**
     * @param list<VisitProduct>   $products
     * @param list<VisitTransfer>  $transfers
     * @param list<VisitPromotion> $promotions
     * @param list<VisitPhoto>     $photos
     * @param list<TrackPoint>     $track
     */
    public function __construct(
        public string $id,
        public string $pharmacyId,
        public DateTimeImmutable $arrivalAt,
        public ?DateTimeImmutable $departureAt,
        public bool $finalized,
        public string $competitors,
        public string $notes,
        public string $trainingNotes,
        public ?GeoPoint $checkIn,
        public ?GeoPoint $checkOut,
        public bool $trackingConsent,
        public string $signerName,
        public ?string $signatureKey,
        public ?string $userId = null,
        public array $products = [],
        public array $transfers = [],
        public array $promotions = [],
        public array $photos = [],
        public array $track = [],
    ) {
    }
}
