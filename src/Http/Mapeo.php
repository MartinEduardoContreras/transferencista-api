<?php

declare(strict_types=1);

namespace App\Http;

use App\Models\GeoPoint;
use App\Models\Pharmacy;
use App\Models\TrackPoint;
use App\Models\Usuario;
use App\Models\Visit;
use App\Models\VisitPhoto;
use App\Models\VisitProduct;
use App\Models\VisitPromotion;
use App\Models\VisitTransfer;
use App\Support\Uuid;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/// Convierte JSON de la app a modelos (validando cada campo) y modelos a JSON.
/// Los nombres de campo en JSON van en snake_case, igual que la base de datos.
/// Cualquier dato inválido lanza InvalidArgumentException con un mensaje en español.
final class Mapeo
{
    private const MAX_UNIDADES = 999999;
    private const MAX_TEXTO = 500;

    // ---------- Usuarios ----------

    /**
     * Datos públicos del usuario. Nunca incluye el hash de la contraseña.
     * @return array<string, mixed>
     */
    public static function usuarioA(Usuario $usuario): array
    {
        return [
            'id' => $usuario->id,
            'email' => $usuario->email,
            'nombre' => $usuario->nombre,
            'rol' => $usuario->rol,
            'zona' => $usuario->zona,
        ];
    }

    // ---------- Farmacias ----------

    /** @param array<string, mixed> $datos */
    public static function farmaciaDesde(array $datos): Pharmacy
    {
        return new Pharmacy(
            id: self::uuid($datos, 'id'),
            name: self::texto($datos, 'name', obligatorio: true),
            chain: self::texto($datos, 'chain', obligatorio: true),
            zone: self::texto($datos, 'zone', obligatorio: true),
            address: self::texto($datos, 'address'),
            manager: self::texto($datos, 'manager'),
            priority: self::entero($datos, 'priority', 0, 1000),
        );
    }

    /** @return array<string, mixed> */
    public static function farmaciaA(Pharmacy $farmacia): array
    {
        return [
            'id' => $farmacia->id,
            'name' => $farmacia->name,
            'chain' => $farmacia->chain,
            'zone' => $farmacia->zone,
            'address' => $farmacia->address,
            'manager' => $farmacia->manager,
            'priority' => $farmacia->priority,
        ];
    }

    // ---------- Visitas ----------

    /**
     * El dueño (`$usuarioId`) no viene del cuerpo: lo decide la ruta según el token y la visita existente.
     * @param array<string, mixed> $datos
     */
    public static function visitaDesde(array $datos, ?string $usuarioId): Visit
    {
        return new Visit(
            id: self::uuid($datos, 'id'),
            pharmacyId: self::uuid($datos, 'pharmacy_id'),
            arrivalAt: self::fecha($datos, 'arrival_at'),
            departureAt: self::fechaONull($datos, 'departure_at'),
            finalized: self::booleano($datos, 'finalized'),
            competitors: self::texto($datos, 'competitors'),
            notes: self::texto($datos, 'notes'),
            trainingNotes: self::texto($datos, 'training_notes'),
            checkIn: self::gps($datos, 'check_in'),
            checkOut: self::gps($datos, 'check_out'),
            trackingConsent: self::booleano($datos, 'tracking_consent'),
            signerName: self::texto($datos, 'signer_name'),
            signatureKey: self::textoONull($datos, 'signature_key'),
            userId: $usuarioId,
            products: array_map(self::productoDesde(...), self::lista($datos, 'products')),
            transfers: array_map(self::transferenciaDesde(...), self::lista($datos, 'transfers')),
            promotions: array_map(self::promocionDesde(...), self::lista($datos, 'promotions')),
            photos: array_map(self::fotoDesde(...), self::lista($datos, 'photos')),
            track: array_map(self::puntoDesde(...), self::lista($datos, 'track')),
        );
    }

    /** @return array<string, mixed> */
    public static function visitaA(Visit $visita): array
    {
        return [
            'id' => $visita->id,
            'pharmacy_id' => $visita->pharmacyId,
            'arrival_at' => self::fechaA($visita->arrivalAt),
            'departure_at' => $visita->departureAt === null ? null : self::fechaA($visita->departureAt),
            'finalized' => $visita->finalized,
            'competitors' => $visita->competitors,
            'notes' => $visita->notes,
            'training_notes' => $visita->trainingNotes,
            'check_in' => self::gpsA($visita->checkIn),
            'check_out' => self::gpsA($visita->checkOut),
            'tracking_consent' => $visita->trackingConsent,
            'signer_name' => $visita->signerName,
            'signature_key' => $visita->signatureKey,
            'products' => array_map(static fn (VisitProduct $p): array => [
                'product' => $p->product,
                'displayed' => $p->displayed,
                'price_visible' => $p->priceVisible,
                'product_visible' => $p->productVisible,
                'units' => $p->units,
                'competition' => $p->competition,
                'pop' => $p->pop,
                'out_of_stock' => $p->outOfStock,
                'photo_key' => $p->photoKey,
            ], $visita->products),
            'transfers' => array_map(static fn (VisitTransfer $t): array => [
                'id' => $t->id,
                'product' => $t->product,
                'distributor' => $t->distributor,
                'quantity' => $t->quantity,
            ], $visita->transfers),
            'promotions' => array_map(static fn (VisitPromotion $p): array => [
                'id' => $p->id,
                'kind' => $p->kind,
                'description' => $p->description,
                'product' => $p->product,
                'quantity' => $p->quantity,
                'bonus_quantity' => $p->bonusQuantity,
            ], $visita->promotions),
            'photos' => array_map(static fn (VisitPhoto $f): array => [
                'id' => $f->id,
                'kind' => $f->kind,
                'taken_at' => self::fechaA($f->takenAt),
                'storage_key' => $f->storageKey,
            ], $visita->photos),
            'track' => array_map(static fn (TrackPoint $t): array => [
                'id' => $t->id,
                'time_at' => self::fechaA($t->timeAt),
                'lat' => $t->point->lat,
                'lng' => $t->point->lng,
                'acc' => $t->point->acc,
                'distance_m' => $t->distanceMeters,
            ], $visita->track),
        ];
    }

    // ---------- Detalles de la visita ----------

    /**
     * Los detalles de la visita (transferencias, promociones, fotos, trayecto) no necesitan id
     * estable: la visita se reemplaza completa al guardarla. Si el cliente no envía id, el
     * servidor genera uno.
     * @param array<string, mixed> $d
     */
    private static function uuidOGenerado(array $d, string $campo): string
    {
        $valor = $d[$campo] ?? null;
        if ($valor === null || $valor === '') {
            return Uuid::nuevo();
        }

        return self::uuid($d, $campo);
    }

    /** @param mixed $dato */
    private static function productoDesde(mixed $dato): VisitProduct
    {
        $d = self::objeto($dato, 'products');

        return new VisitProduct(
            product: self::texto($d, 'product', obligatorio: true),
            displayed: self::booleano($d, 'displayed'),
            priceVisible: self::booleano($d, 'price_visible'),
            productVisible: self::booleano($d, 'product_visible'),
            units: self::entero($d, 'units', 0, self::MAX_UNIDADES),
            competition: self::booleano($d, 'competition'),
            pop: self::booleano($d, 'pop'),
            outOfStock: self::booleano($d, 'out_of_stock'),
            photoKey: self::textoONull($d, 'photo_key'),
        );
    }

    /** @param mixed $dato */
    private static function transferenciaDesde(mixed $dato): VisitTransfer
    {
        $d = self::objeto($dato, 'transfers');

        return new VisitTransfer(
            id: self::uuidOGenerado($d, 'id'),
            product: self::texto($d, 'product', obligatorio: true),
            distributor: self::texto($d, 'distributor', obligatorio: true),
            quantity: self::entero($d, 'quantity', 1, self::MAX_UNIDADES),
        );
    }

    /** @param mixed $dato */
    private static function promocionDesde(mixed $dato): VisitPromotion
    {
        $d = self::objeto($dato, 'promotions');
        $tipo = self::texto($d, 'kind', obligatorio: true);
        if (!in_array($tipo, VisitPromotion::TIPOS, true)) {
            throw new InvalidArgumentException('El tipo de promoción no es válido.');
        }

        return new VisitPromotion(
            id: self::uuidOGenerado($d, 'id'),
            kind: $tipo,
            // Opcional: una bonificación se describe con sus unidades y puede no tener texto.
            description: self::texto($d, 'description'),
            product: self::textoONull($d, 'product'),
            quantity: self::enteroONull($d, 'quantity'),
            bonusQuantity: self::enteroONull($d, 'bonus_quantity'),
        );
    }

    /** @param mixed $dato */
    private static function fotoDesde(mixed $dato): VisitPhoto
    {
        $d = self::objeto($dato, 'photos');
        $tipo = self::texto($d, 'kind', obligatorio: true);
        if (!in_array($tipo, ['before', 'after'], true)) {
            throw new InvalidArgumentException('El tipo de foto debe ser before o after.');
        }

        return new VisitPhoto(
            id: self::uuidOGenerado($d, 'id'),
            kind: $tipo,
            takenAt: self::fecha($d, 'taken_at'),
            storageKey: self::textoONull($d, 'storage_key'),
        );
    }

    /** @param mixed $dato */
    private static function puntoDesde(mixed $dato): TrackPoint
    {
        $d = self::objeto($dato, 'track');

        return new TrackPoint(
            id: self::uuidOGenerado($d, 'id'),
            timeAt: self::fecha($d, 'time_at'),
            point: new GeoPoint(
                self::latitud($d, 'lat'),
                self::longitud($d, 'lng'),
                self::precision($d, 'acc'),
            ),
            distanceMeters: self::decimal($d, 'distance_m', 0.0),
        );
    }

    // ---------- Auxiliares de validación ----------

    /** @param array<string, mixed> $d */
    private static function uuid(array $d, string $campo): string
    {
        $valor = self::texto($d, $campo, obligatorio: true);
        if (!Uuid::esValido($valor)) {
            throw new InvalidArgumentException("El campo $campo debe ser un UUID válido.");
        }

        return strtolower($valor);
    }

    /** @param array<string, mixed> $d */
    private static function texto(array $d, string $campo, bool $obligatorio = false): string
    {
        $valor = $d[$campo] ?? '';
        if (!is_string($valor)) {
            throw new InvalidArgumentException("El campo $campo debe ser texto.");
        }
        $valor = trim($valor);
        if ($obligatorio && $valor === '') {
            throw new InvalidArgumentException("El campo $campo es obligatorio.");
        }
        if (mb_strlen($valor) > self::MAX_TEXTO) {
            throw new InvalidArgumentException("El campo $campo supera los " . self::MAX_TEXTO . ' caracteres.');
        }

        return $valor;
    }

    /** @param array<string, mixed> $d */
    private static function textoONull(array $d, string $campo): ?string
    {
        if (!isset($d[$campo])) {
            return null;
        }

        return self::texto($d, $campo);
    }

    /** @param array<string, mixed> $d */
    private static function entero(array $d, string $campo, int $min, int $max): int
    {
        $valor = $d[$campo] ?? null;
        if (!is_int($valor)) {
            throw new InvalidArgumentException("El campo $campo debe ser un número entero.");
        }
        if ($valor < $min || $valor > $max) {
            throw new InvalidArgumentException("El campo $campo debe estar entre $min y $max.");
        }

        return $valor;
    }

    /** @param array<string, mixed> $d */
    private static function enteroONull(array $d, string $campo): ?int
    {
        if (!isset($d[$campo])) {
            return null;
        }

        return self::entero($d, $campo, 0, self::MAX_UNIDADES);
    }

    /** @param array<string, mixed> $d */
    private static function booleano(array $d, string $campo): bool
    {
        $valor = $d[$campo] ?? false;
        if (!is_bool($valor)) {
            throw new InvalidArgumentException("El campo $campo debe ser verdadero o falso.");
        }

        return $valor;
    }

    /** @param array<string, mixed> $d */
    private static function decimal(array $d, string $campo, float $minimo): float
    {
        $valor = $d[$campo] ?? null;
        if (!is_int($valor) && !is_float($valor)) {
            throw new InvalidArgumentException("El campo $campo debe ser un número.");
        }
        if ((float) $valor < $minimo) {
            throw new InvalidArgumentException("El campo $campo no puede ser menor que $minimo.");
        }

        return (float) $valor;
    }

    /** @param array<string, mixed> $d */
    private static function latitud(array $d, string $campo): float
    {
        $valor = self::decimal($d, $campo, -90.0);
        if ($valor > 90.0) {
            throw new InvalidArgumentException("El campo $campo debe estar entre -90 y 90.");
        }

        return $valor;
    }

    /** @param array<string, mixed> $d */
    private static function longitud(array $d, string $campo): float
    {
        $valor = self::decimal($d, $campo, -180.0);
        if ($valor > 180.0) {
            throw new InvalidArgumentException("El campo $campo debe estar entre -180 y 180.");
        }

        return $valor;
    }

    /** @param array<string, mixed> $d */
    private static function precision(array $d, string $campo): float
    {
        return self::decimal($d, $campo, 0.0);
    }

    /** @param array<string, mixed> $d */
    private static function fecha(array $d, string $campo): DateTimeImmutable
    {
        $valor = self::texto($d, $campo, obligatorio: true);
        try {
            return new DateTimeImmutable($valor, new DateTimeZone('UTC'));
        } catch (\Exception) {
            throw new InvalidArgumentException("El campo $campo no es una fecha válida.");
        }
    }

    /** @param array<string, mixed> $d */
    private static function fechaONull(array $d, string $campo): ?DateTimeImmutable
    {
        if (!isset($d[$campo])) {
            return null;
        }

        return self::fecha($d, $campo);
    }

    private static function fechaA(DateTimeImmutable $fecha): string
    {
        return $fecha->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    /** @param array<string, mixed> $d */
    private static function gps(array $d, string $campo): ?GeoPoint
    {
        if (!isset($d[$campo])) {
            return null;
        }
        $punto = self::objeto($d[$campo], $campo);

        return new GeoPoint(
            self::latitud($punto, 'lat'),
            self::longitud($punto, 'lng'),
            self::precision($punto, 'acc'),
        );
    }

    private static function gpsA(?GeoPoint $punto): ?array
    {
        if ($punto === null) {
            return null;
        }

        return ['lat' => $punto->lat, 'lng' => $punto->lng, 'acc' => $punto->acc];
    }

    /** @param array<string, mixed> $d @return list<mixed> */
    private static function lista(array $d, string $campo): array
    {
        $valor = $d[$campo] ?? [];
        if (!is_array($valor) || ($valor !== [] && !array_is_list($valor))) {
            throw new InvalidArgumentException("El campo $campo debe ser una lista.");
        }

        return $valor;
    }

    /** @return array<string, mixed> */
    private static function objeto(mixed $dato, string $contexto): array
    {
        if (!is_array($dato) || array_is_list($dato) && $dato !== []) {
            throw new InvalidArgumentException("Cada elemento de $contexto debe ser un objeto.");
        }

        return $dato;
    }
}
