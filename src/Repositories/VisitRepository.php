<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Visit;

/// Acceso a visitas con sus detalles. `guardar` reemplaza la visita completa.
interface VisitRepository
{
    public function buscar(string $id): ?Visit;

    /** @return list<Visit> visitas de la farmacia, de la más reciente a la más antigua */
    public function deFarmacia(string $farmaciaId): array;

    public function guardar(Visit $visita): void;
}
