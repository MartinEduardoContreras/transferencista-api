<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Pharmacy;
use PDO;

/// Implementación de farmacias sobre PostgreSQL con PDO.
final class PdoPharmacyRepository implements PharmacyRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function todas(): array
    {
        $filas = $this->pdo->query(
            'SELECT id, name, chain, zone, address, manager, priority FROM pharmacies ORDER BY priority, name'
        )->fetchAll();

        return array_map(self::desdeFila(...), $filas);
    }

    public function buscar(string $id): ?Pharmacy
    {
        $consulta = $this->pdo->prepare(
            'SELECT id, name, chain, zone, address, manager, priority FROM pharmacies WHERE id = :id'
        );
        $consulta->execute(['id' => $id]);
        $fila = $consulta->fetch();

        return $fila === false ? null : self::desdeFila($fila);
    }

    public function guardar(Pharmacy $farmacia): void
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO pharmacies (id, name, chain, zone, address, manager, priority, updated_at)
             VALUES (:id, :name, :chain, :zone, :address, :manager, :priority, now())
             ON CONFLICT (id) DO UPDATE SET
                name = EXCLUDED.name,
                chain = EXCLUDED.chain,
                zone = EXCLUDED.zone,
                address = EXCLUDED.address,
                manager = EXCLUDED.manager,
                priority = EXCLUDED.priority,
                updated_at = now()'
        );
        $consulta->execute([
            'id' => $farmacia->id,
            'name' => $farmacia->name,
            'chain' => $farmacia->chain,
            'zone' => $farmacia->zone,
            'address' => $farmacia->address,
            'manager' => $farmacia->manager,
            'priority' => $farmacia->priority,
        ]);
    }

    /** @param array<string, mixed> $fila */
    private static function desdeFila(array $fila): Pharmacy
    {
        return new Pharmacy(
            id: (string) $fila['id'],
            name: (string) $fila['name'],
            chain: (string) $fila['chain'],
            zone: (string) $fila['zone'],
            address: (string) $fila['address'],
            manager: (string) $fila['manager'],
            priority: (int) $fila['priority'],
        );
    }
}
