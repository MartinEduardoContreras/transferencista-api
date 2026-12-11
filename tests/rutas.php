<?php

declare(strict_types=1);

// Prueba de las rutas HTTP contra la base de .env. Todo corre dentro de una transacción
// que se deshace al final: no deja datos.
// Uso: php tests/rutas.php

require __DIR__ . '/../vendor/autoload.php';

use App\Database\Connection;
use App\Database\Migrator;
use App\Http\Aplicacion;
use App\Support\Env;
use App\Support\Uuid;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

Env::cargar(__DIR__ . '/../.env');

function afirmar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException("FALLÓ: $mensaje");
    }
    echo "  ok - $mensaje\n";
}

/** @return array{0: int, 1: mixed} código HTTP y cuerpo JSON decodificado */
function llamar(App $app, string $metodo, string $ruta, ?array $cuerpo = null, ?string $clave = null): array
{
    $solicitud = (new ServerRequestFactory())->createServerRequest($metodo, $ruta)
        ->withHeader('Accept', 'application/json');

    if ($clave !== null) {
        $solicitud = $solicitud->withHeader('X-Api-Key', $clave);
    }
    if ($cuerpo !== null) {
        $solicitud = $solicitud
            ->withHeader('Content-Type', 'application/json')
            ->withBody((new StreamFactory())->createStream(json_encode($cuerpo, JSON_THROW_ON_ERROR)));
    }

    $respuesta = $app->handle($solicitud);

    return [$respuesta->getStatusCode(), json_decode((string) $respuesta->getBody(), true)];
}

$clave = Env::get('API_CLAVE');
if ($clave === '') {
    fwrite(STDERR, "Falta API_CLAVE en .env\n");
    exit(1);
}

$pdo = Connection::desdeEntorno();
(new Migrator($pdo, __DIR__ . '/../migrations'))->migrar();

$app = Aplicacion::crear($pdo, $clave);

$pdo->beginTransaction();
try {
    echo "Rutas públicas:\n";
    [$codigo] = llamar($app, 'GET', '/api/salud');
    afirmar($codigo === 200, 'GET /api/salud responde 200');

    $farmaciaId = Uuid::nuevo();
    $farmacia = [
        'id' => $farmaciaId,
        'name' => 'Farmacia de prueba',
        'chain' => 'Independiente',
        'zone' => 'norte',
        'address' => 'Calle 1',
        'manager' => 'Responsable',
        'priority' => 2,
    ];

    echo "Protección por clave:\n";
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", $farmacia);
    afirmar($codigo === 401, 'PUT sin X-Api-Key responde 401');
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", $farmacia, 'clave-equivocada');
    afirmar($codigo === 401, 'PUT con clave incorrecta responde 401');

    echo "Farmacias:\n";
    [$codigo, $cuerpo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", $farmacia, $clave);
    afirmar($codigo === 200 && $cuerpo['name'] === 'Farmacia de prueba', 'PUT farmacia con clave guarda y responde 200');
    [$codigo, $lista] = llamar($app, 'GET', '/api/farmacias', null, $clave);
    afirmar($codigo === 200 && in_array($farmaciaId, array_column($lista, 'id'), true), 'GET farmacias incluye la nueva');
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", array_diff_key($farmacia, ['name' => true]), $clave);
    afirmar($codigo === 422, 'farmacia sin nombre responde 422');
    [$codigo] = llamar($app, 'PUT', '/api/farmacias/' . Uuid::nuevo(), $farmacia, $clave);
    afirmar($codigo === 422, 'id de ruta distinto al del cuerpo responde 422');

    echo "Visitas:\n";
    $visitaId = Uuid::nuevo();
    $visita = [
        'id' => $visitaId,
        'pharmacy_id' => $farmaciaId,
        'arrival_at' => '2026-12-04T15:30:00Z',
        'departure_at' => '2026-12-04T16:15:00Z',
        'finalized' => true,
        'competitors' => '',
        'notes' => 'Todo bien',
        'training_notes' => '',
        'check_in' => ['lat' => 4.6, 'lng' => -74.1, 'acc' => 8.5],
        'check_out' => null,
        'tracking_consent' => true,
        'signer_name' => 'Ana',
        'signature_key' => null,
        'products' => [[
            'product' => 'ALGINA',
            'displayed' => true,
            'price_visible' => true,
            'product_visible' => false,
            'units' => 12,
            'competition' => false,
            'pop' => true,
            'out_of_stock' => false,
            'photo_key' => null,
        ]],
        'transfers' => [['id' => Uuid::nuevo(), 'product' => 'ALGINA', 'distributor' => 'Distribuidor A', 'quantity' => 5]],
        'promotions' => [['id' => Uuid::nuevo(), 'kind' => 'bonificacion', 'description' => 'Compra 10, bonifica 2', 'product' => 'ALGINA', 'quantity' => 10, 'bonus_quantity' => 2]],
        'photos' => [['id' => Uuid::nuevo(), 'kind' => 'before', 'taken_at' => '2026-12-04T15:31:00Z', 'storage_key' => null]],
        'track' => [['id' => Uuid::nuevo(), 'time_at' => '2026-12-04T15:35:00Z', 'lat' => 4.6, 'lng' => -74.1, 'acc' => 9.0, 'distance_m' => 12.5]],
    ];

    [$codigo] = llamar($app, 'PUT', "/api/visitas/$visitaId", $visita, $clave);
    afirmar($codigo === 200, 'PUT visita válida responde 200');

    [$codigo, $leida] = llamar($app, 'GET', "/api/visitas/$visitaId", null, $clave);
    afirmar($codigo === 200 && count($leida['products']) === 1 && $leida['products'][0]['units'] === 12, 'GET visita devuelve los productos');
    afirmar($leida['arrival_at'] === '2026-12-04T15:30:00.000Z', 'la fecha de llegada viaja en UTC con milisegundos');
    afirmar($leida['check_in']['lat'] === 4.6 && $leida['check_out'] === null, 'GPS de entrada y salida correctos');

    [$codigo, $delaFarmacia] = llamar($app, 'GET', "/api/farmacias/$farmaciaId/visitas", null, $clave);
    afirmar($codigo === 200 && count($delaFarmacia) === 1, 'GET visitas de la farmacia lista la visita');

    $conUnidadesMalas = $visita;
    $conUnidadesMalas['products'][0]['units'] = 1000000;
    [$codigo, $error] = llamar($app, 'PUT', "/api/visitas/$visitaId", $conUnidadesMalas, $clave);
    afirmar($codigo === 422 && str_contains($error['error'], 'units'), 'unidades fuera de rango responden 422');

    $conFarmaciaInexistente = $visita;
    $conFarmaciaInexistente['pharmacy_id'] = Uuid::nuevo();
    $conFarmaciaInexistente['id'] = Uuid::nuevo();
    [$codigo] = llamar($app, 'PUT', '/api/visitas/' . $conFarmaciaInexistente['id'], $conFarmaciaInexistente, $clave);
    afirmar($codigo === 422, 'visita con farmacia inexistente responde 422');

    $promocionInvalida = $visita;
    $promocionInvalida['promotions'][0]['kind'] = 'devolucion';
    [$codigo] = llamar($app, 'PUT', "/api/visitas/$visitaId", $promocionInvalida, $clave);
    afirmar($codigo === 422, 'tipo de promoción desconocido responde 422');

    [$codigo] = llamar($app, 'GET', '/api/visitas/no-es-uuid', null, $clave);
    afirmar($codigo === 422, 'id que no es UUID responde 422 en GET');
    [$codigo] = llamar($app, 'GET', '/api/visitas/' . Uuid::nuevo(), null, $clave);
    afirmar($codigo === 404, 'visita inexistente responde 404');

    $pdo->rollBack();
    echo "Todas las pruebas de rutas pasaron. Datos de prueba revertidos.\n";
} catch (Throwable $error) {
    $pdo->rollBack();
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
