<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Transaccion;
use App\Models\GeoPoint;
use App\Models\TrackPoint;
use App\Models\Visit;
use App\Models\VisitPhoto;
use App\Models\VisitProduct;
use App\Models\VisitPromotion;
use App\Models\VisitTransfer;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/// Implementación de visitas sobre PostgreSQL con PDO.
/// Los booleanos se envían como 'true'/'false' y las fechas en UTC para no depender
/// de cómo PDO convierte cada tipo.
final class PdoVisitRepository implements VisitRepository
{
    private const ZONA_UTC = 'UTC';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function buscar(string $id): ?Visit
    {
        $consulta = $this->pdo->prepare('SELECT * FROM visits WHERE id = :id');
        $consulta->execute(['id' => $id]);
        $fila = $consulta->fetch();

        return $fila === false ? null : $this->hidratar($fila);
    }

    public function todas(): array
    {
        $ids = $this->pdo->query('SELECT id FROM visits ORDER BY arrival_at DESC')->fetchAll(PDO::FETCH_COLUMN);

        $visitas = [];
        foreach ($ids as $id) {
            $visita = $this->buscar((string) $id);
            if ($visita !== null) {
                $visitas[] = $visita;
            }
        }

        return $visitas;
    }

    public function deFarmacia(string $farmaciaId): array
    {
        $consulta = $this->pdo->prepare(
            'SELECT id FROM visits WHERE pharmacy_id = :farmacia ORDER BY arrival_at DESC'
        );
        $consulta->execute(['farmacia' => $farmaciaId]);

        $visitas = [];
        foreach ($consulta->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $visita = $this->buscar((string) $id);
            if ($visita !== null) {
                $visitas[] = $visita;
            }
        }

        return $visitas;
    }

    public function guardar(Visit $visita): void
    {
        Transaccion::ejecutar($this->pdo, function () use ($visita): void {
            $this->guardarCabecera($visita);

            // La visita se reemplaza completa: se borran los detalles y se insertan de nuevo.
            foreach (['visit_products', 'visit_transfers', 'visit_promotions', 'visit_photos', 'track_points'] as $tabla) {
                $borrar = $this->pdo->prepare("DELETE FROM $tabla WHERE visit_id = :visita");
                $borrar->execute(['visita' => $visita->id]);
            }

            $this->guardarProductos($visita);
            $this->guardarTransferencias($visita);
            $this->guardarPromociones($visita);
            $this->guardarFotos($visita);
            $this->guardarTrayecto($visita);
        });
    }

    private function guardarCabecera(Visit $visita): void
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO visits (
                id, user_id, pharmacy_id, arrival_at, departure_at, finalized, competitors, notes, training_notes,
                check_in_lat, check_in_lng, check_in_acc, check_out_lat, check_out_lng, check_out_acc,
                tracking_consent, signer_name, signature_key, updated_at
            ) VALUES (
                :id, :user_id, :pharmacy_id, :arrival_at, :departure_at, :finalized, :competitors, :notes, :training_notes,
                :in_lat, :in_lng, :in_acc, :out_lat, :out_lng, :out_acc,
                :tracking_consent, :signer_name, :signature_key, now()
            )
            -- El dueño no cambia al actualizar: user_id no aparece en el UPDATE.
            ON CONFLICT (id) DO UPDATE SET
                pharmacy_id = EXCLUDED.pharmacy_id,
                arrival_at = EXCLUDED.arrival_at,
                departure_at = EXCLUDED.departure_at,
                finalized = EXCLUDED.finalized,
                competitors = EXCLUDED.competitors,
                notes = EXCLUDED.notes,
                training_notes = EXCLUDED.training_notes,
                check_in_lat = EXCLUDED.check_in_lat,
                check_in_lng = EXCLUDED.check_in_lng,
                check_in_acc = EXCLUDED.check_in_acc,
                check_out_lat = EXCLUDED.check_out_lat,
                check_out_lng = EXCLUDED.check_out_lng,
                check_out_acc = EXCLUDED.check_out_acc,
                tracking_consent = EXCLUDED.tracking_consent,
                signer_name = EXCLUDED.signer_name,
                signature_key = EXCLUDED.signature_key,
                updated_at = now()'
        );
        $consulta->execute([
            'id' => $visita->id,
            'user_id' => $visita->userId,
            'pharmacy_id' => $visita->pharmacyId,
            'arrival_at' => self::fecha($visita->arrivalAt),
            'departure_at' => self::fechaONull($visita->departureAt),
            'finalized' => self::bool($visita->finalized),
            'competitors' => $visita->competitors,
            'notes' => $visita->notes,
            'training_notes' => $visita->trainingNotes,
            'in_lat' => $visita->checkIn?->lat,
            'in_lng' => $visita->checkIn?->lng,
            'in_acc' => $visita->checkIn?->acc,
            'out_lat' => $visita->checkOut?->lat,
            'out_lng' => $visita->checkOut?->lng,
            'out_acc' => $visita->checkOut?->acc,
            'tracking_consent' => self::bool($visita->trackingConsent),
            'signer_name' => $visita->signerName,
            'signature_key' => $visita->signatureKey,
        ]);
    }

    private function guardarProductos(Visit $visita): void
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO visit_products (visit_id, product, displayed, price_visible, product_visible,
                units, competition, pop, out_of_stock, photo_key)
             VALUES (:visita, :product, :displayed, :price_visible, :product_visible,
                :units, :competition, :pop, :out_of_stock, :photo_key)'
        );
        foreach ($visita->products as $producto) {
            /** @var VisitProduct $producto */
            $consulta->execute([
                'visita' => $visita->id,
                'product' => $producto->product,
                'displayed' => self::bool($producto->displayed),
                'price_visible' => self::bool($producto->priceVisible),
                'product_visible' => self::bool($producto->productVisible),
                'units' => $producto->units,
                'competition' => self::bool($producto->competition),
                'pop' => self::bool($producto->pop),
                'out_of_stock' => self::bool($producto->outOfStock),
                'photo_key' => $producto->photoKey,
            ]);
        }
    }

    private function guardarTransferencias(Visit $visita): void
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO visit_transfers (id, visit_id, product, distributor, quantity)
             VALUES (:id, :visita, :product, :distributor, :quantity)'
        );
        foreach ($visita->transfers as $transferencia) {
            /** @var VisitTransfer $transferencia */
            $consulta->execute([
                'id' => $transferencia->id,
                'visita' => $visita->id,
                'product' => $transferencia->product,
                'distributor' => $transferencia->distributor,
                'quantity' => $transferencia->quantity,
            ]);
        }
    }

    private function guardarPromociones(Visit $visita): void
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO visit_promotions (id, visit_id, kind, description, product, quantity, bonus_quantity)
             VALUES (:id, :visita, :kind, :description, :product, :quantity, :bonus_quantity)'
        );
        foreach ($visita->promotions as $promocion) {
            /** @var VisitPromotion $promocion */
            $consulta->execute([
                'id' => $promocion->id,
                'visita' => $visita->id,
                'kind' => $promocion->kind,
                'description' => $promocion->description,
                'product' => $promocion->product,
                'quantity' => $promocion->quantity,
                'bonus_quantity' => $promocion->bonusQuantity,
            ]);
        }
    }

    private function guardarFotos(Visit $visita): void
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO visit_photos (id, visit_id, kind, taken_at, storage_key)
             VALUES (:id, :visita, :kind, :taken_at, :storage_key)'
        );
        foreach ($visita->photos as $foto) {
            /** @var VisitPhoto $foto */
            $consulta->execute([
                'id' => $foto->id,
                'visita' => $visita->id,
                'kind' => $foto->kind,
                'taken_at' => self::fecha($foto->takenAt),
                'storage_key' => $foto->storageKey,
            ]);
        }
    }

    private function guardarTrayecto(Visit $visita): void
    {
        $consulta = $this->pdo->prepare(
            'INSERT INTO track_points (id, visit_id, time_at, lat, lng, acc, distance_m)
             VALUES (:id, :visita, :time_at, :lat, :lng, :acc, :distance_m)'
        );
        foreach ($visita->track as $punto) {
            /** @var TrackPoint $punto */
            $consulta->execute([
                'id' => $punto->id,
                'visita' => $visita->id,
                'time_at' => self::fecha($punto->timeAt),
                'lat' => $punto->point->lat,
                'lng' => $punto->point->lng,
                'acc' => $punto->point->acc,
                'distance_m' => $punto->distanceMeters,
            ]);
        }
    }

    /** @param array<string, mixed> $fila */
    private function hidratar(array $fila): Visit
    {
        $id = (string) $fila['id'];

        return new Visit(
            id: $id,
            pharmacyId: (string) $fila['pharmacy_id'],
            arrivalAt: self::leerFecha((string) $fila['arrival_at']),
            departureAt: self::leerFechaONull($fila['departure_at']),
            finalized: self::leerBool($fila['finalized']),
            competitors: (string) $fila['competitors'],
            notes: (string) $fila['notes'],
            trainingNotes: (string) $fila['training_notes'],
            checkIn: self::leerGps($fila['check_in_lat'], $fila['check_in_lng'], $fila['check_in_acc']),
            checkOut: self::leerGps($fila['check_out_lat'], $fila['check_out_lng'], $fila['check_out_acc']),
            trackingConsent: self::leerBool($fila['tracking_consent']),
            signerName: (string) $fila['signer_name'],
            signatureKey: $fila['signature_key'] === null ? null : (string) $fila['signature_key'],
            userId: $fila['user_id'] === null ? null : (string) $fila['user_id'],
            products: $this->productos($id),
            transfers: $this->transferencias($id),
            promotions: $this->promociones($id),
            photos: $this->fotos($id),
            track: $this->trayecto($id),
        );
    }

    /** @return list<VisitProduct> */
    private function productos(string $visitaId): array
    {
        $consulta = $this->pdo->prepare('SELECT * FROM visit_products WHERE visit_id = :visita ORDER BY product');
        $consulta->execute(['visita' => $visitaId]);

        return array_map(
            static fn (array $f): VisitProduct => new VisitProduct(
                product: (string) $f['product'],
                displayed: self::leerBool($f['displayed']),
                priceVisible: self::leerBool($f['price_visible']),
                productVisible: self::leerBool($f['product_visible']),
                units: (int) $f['units'],
                competition: self::leerBool($f['competition']),
                pop: self::leerBool($f['pop']),
                outOfStock: self::leerBool($f['out_of_stock']),
                photoKey: $f['photo_key'] === null ? null : (string) $f['photo_key'],
            ),
            $consulta->fetchAll(),
        );
    }

    /** @return list<VisitTransfer> */
    private function transferencias(string $visitaId): array
    {
        $consulta = $this->pdo->prepare(
            'SELECT * FROM visit_transfers WHERE visit_id = :visita ORDER BY product, distributor'
        );
        $consulta->execute(['visita' => $visitaId]);

        return array_map(
            static fn (array $f): VisitTransfer => new VisitTransfer(
                id: (string) $f['id'],
                product: (string) $f['product'],
                distributor: (string) $f['distributor'],
                quantity: (int) $f['quantity'],
            ),
            $consulta->fetchAll(),
        );
    }

    /** @return list<VisitPromotion> */
    private function promociones(string $visitaId): array
    {
        $consulta = $this->pdo->prepare(
            'SELECT * FROM visit_promotions WHERE visit_id = :visita ORDER BY description'
        );
        $consulta->execute(['visita' => $visitaId]);

        return array_map(
            static fn (array $f): VisitPromotion => new VisitPromotion(
                id: (string) $f['id'],
                kind: (string) $f['kind'],
                description: (string) $f['description'],
                product: $f['product'] === null ? null : (string) $f['product'],
                quantity: $f['quantity'] === null ? null : (int) $f['quantity'],
                bonusQuantity: $f['bonus_quantity'] === null ? null : (int) $f['bonus_quantity'],
            ),
            $consulta->fetchAll(),
        );
    }

    /** @return list<VisitPhoto> */
    private function fotos(string $visitaId): array
    {
        $consulta = $this->pdo->prepare('SELECT * FROM visit_photos WHERE visit_id = :visita ORDER BY taken_at');
        $consulta->execute(['visita' => $visitaId]);

        return array_map(
            static fn (array $f): VisitPhoto => new VisitPhoto(
                id: (string) $f['id'],
                kind: (string) $f['kind'],
                takenAt: self::leerFecha((string) $f['taken_at']),
                storageKey: $f['storage_key'] === null ? null : (string) $f['storage_key'],
            ),
            $consulta->fetchAll(),
        );
    }

    /** @return list<TrackPoint> */
    private function trayecto(string $visitaId): array
    {
        $consulta = $this->pdo->prepare('SELECT * FROM track_points WHERE visit_id = :visita ORDER BY time_at');
        $consulta->execute(['visita' => $visitaId]);

        return array_map(
            static fn (array $f): TrackPoint => new TrackPoint(
                id: (string) $f['id'],
                timeAt: self::leerFecha((string) $f['time_at']),
                point: new GeoPoint((float) $f['lat'], (float) $f['lng'], (float) $f['acc']),
                distanceMeters: (float) $f['distance_m'],
            ),
            $consulta->fetchAll(),
        );
    }

    private static function bool(bool $valor): string
    {
        return $valor ? 'true' : 'false';
    }

    private static function leerBool(mixed $valor): bool
    {
        return $valor === true || $valor === 't' || $valor === '1' || $valor === 1;
    }

    private static function fecha(DateTimeImmutable $fecha): string
    {
        return $fecha->setTimezone(new DateTimeZone(self::ZONA_UTC))->format('Y-m-d H:i:s.uP');
    }

    private static function fechaONull(?DateTimeImmutable $fecha): ?string
    {
        return $fecha === null ? null : self::fecha($fecha);
    }

    private static function leerFecha(string $valor): DateTimeImmutable
    {
        return new DateTimeImmutable($valor, new DateTimeZone(self::ZONA_UTC));
    }

    private static function leerFechaONull(mixed $valor): ?DateTimeImmutable
    {
        return $valor === null ? null : self::leerFecha((string) $valor);
    }

    private static function leerGps(mixed $lat, mixed $lng, mixed $acc): ?GeoPoint
    {
        if ($lat === null || $lng === null || $acc === null) {
            return null;
        }

        return new GeoPoint((float) $lat, (float) $lng, (float) $acc);
    }
}
