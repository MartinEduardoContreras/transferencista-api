<?php

declare(strict_types=1);

// Prueba de integración contra la base configurada en .env (PostgreSQL).
// Aplica las migraciones y luego prueba los repositorios dentro de una transacción
// que se deshace al final: no deja datos en la base.
// Uso: php tests/integracion.php

require __DIR__ . '/../vendor/autoload.php';

use App\Database\Connection;
use App\Database\Migrator;
use App\Models\GeoPoint;
use App\Models\Pharmacy;
use App\Models\TrackPoint;
use App\Models\Visit;
use App\Models\VisitPhoto;
use App\Models\VisitProduct;
use App\Models\VisitPromotion;
use App\Models\VisitTransfer;
use App\Repositories\PdoPharmacyRepository;
use App\Repositories\PdoVisitRepository;
use App\Support\Env;
use App\Support\Uuid;

Env::cargar(__DIR__ . '/../.env');

function afirmar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException("FALLÓ: $mensaje");
    }
    echo "  ok - $mensaje\n";
}

$pdo = Connection::desdeEntorno();

echo "Migraciones:\n";
$primera = (new Migrator($pdo, __DIR__ . '/../migrations'))->migrar();
$segunda = (new Migrator($pdo, __DIR__ . '/../migrations'))->migrar();
afirmar($segunda === [], 'migrar dos veces no vuelve a aplicar nada (primera vez: ' . count($primera) . ')');

echo "Repositorios:\n";
$pdo->beginTransaction();
try {
    $farmacias = new PdoPharmacyRepository($pdo);
    $visitas = new PdoVisitRepository($pdo);

    $farmacia = new Pharmacy(Uuid::nuevo(), 'Farmacia de prueba', 'Independiente', 'norte', 'Calle 1', 'Responsable', 1);
    $farmacias->guardar($farmacia);
    $leida = $farmacias->buscar($farmacia->id);
    afirmar($leida == $farmacia, 'farmacia guardada y leída igual');
    afirmar($farmacias->buscar(Uuid::nuevo()) === null, 'farmacia inexistente devuelve null');

    $fecha = new DateTimeImmutable('2026-12-04 15:30:00', new DateTimeZone('America/Bogota'));
    $visita = new Visit(
        id: Uuid::nuevo(),
        pharmacyId: $farmacia->id,
        arrivalAt: $fecha,
        departureAt: $fecha->modify('+45 minutes'),
        finalized: true,
        competitors: 'Competencia X',
        notes: 'Todo bien',
        trainingNotes: '',
        checkIn: new GeoPoint(4.6, -74.1, 8.5),
        checkOut: null,
        trackingConsent: true,
        signerName: 'Ana',
        signatureKey: 'firmas/prueba.png',
        products: [
            new VisitProduct('ALGINA', true, true, false, 12, false, true, false, null),
        ],
        transfers: [new VisitTransfer(Uuid::nuevo(), 'ALGINA', 'Distribuidor A', 5)],
        promotions: [new VisitPromotion(Uuid::nuevo(), 'bonificacion', 'Compra 10, bonifica 2', 'ALGINA', 10, 2)],
        photos: [new VisitPhoto(Uuid::nuevo(), 'before', $fecha, null)],
        track: [new TrackPoint(Uuid::nuevo(), $fecha, new GeoPoint(4.6, -74.1, 9.0), 12.5)],
    );
    $visitas->guardar($visita);

    $leida = $visitas->buscar($visita->id);
    afirmar($leida !== null, 'visita guardada y encontrada');
    afirmar($leida->arrivalAt->getTimestamp() === $fecha->getTimestamp(), 'la hora de llegada se conserva');
    afirmar($leida->checkIn == $visita->checkIn && $leida->checkOut === null, 'GPS de entrada y salida correctos');
    afirmar($leida->trackingConsent === true && $leida->finalized === true, 'booleanos de la visita correctos');
    afirmar($leida->products == $visita->products, 'productos conservados');
    afirmar($leida->transfers == $visita->transfers, 'transferencias conservadas');
    afirmar($leida->promotions == $visita->promotions, 'promociones conservadas');
    afirmar($leida->photos == $visita->photos, 'fotos conservadas');
    afirmar(count($leida->track) === 1 && $leida->track[0]->distanceMeters === 12.5, 'trayecto conservado');

    $visitasFarmacia = $visitas->deFarmacia($farmacia->id);
    afirmar(count($visitasFarmacia) === 1, 'deFarmacia lista la visita');

    $sinProductos = new Visit(
        id: $visita->id,
        pharmacyId: $farmacia->id,
        arrivalAt: $fecha,
        departureAt: null,
        finalized: false,
        competitors: '',
        notes: '',
        trainingNotes: '',
        checkIn: null,
        checkOut: null,
        trackingConsent: false,
        signerName: '',
        signatureKey: null,
    );
    $visitas->guardar($sinProductos);
    $actualizada = $visitas->buscar($visita->id);
    afirmar($actualizada->products === [] && $actualizada->transfers === [], 'guardar reemplaza los detalles de la visita');
    afirmar($actualizada->departureAt === null && $actualizada->finalized === false, 'visita no finalizada sin salida');

    $pdo->rollBack();
    echo "Todas las pruebas pasaron. Datos de prueba revertidos.\n";
} catch (Throwable $error) {
    $pdo->rollBack();
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
