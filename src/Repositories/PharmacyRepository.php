<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Pharmacy;

/// Acceso a farmacias. Las rutas y servicios dependen de esta interfaz, no de PDO.
interface PharmacyRepository
{
    /** @return list<Pharmacy> */
    public function todas(): array;

    public function buscar(string $id): ?Pharmacy;

    public function guardar(Pharmacy $farmacia): void;
}
