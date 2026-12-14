<?php

declare(strict_types=1);

// Prueba de las rutas HTTP contra la base de .env. Todo corre dentro de una transacción
// que se deshace al final: no deja datos, ni siquiera los usuarios de prueba.
// Uso: php tests/rutas.php

require __DIR__ . '/../vendor/autoload.php';

use App\Archivos\AlmacenArchivos;
use App\Auth\LimiteLogin;
use App\Auth\Tokens;
use App\Database\Connection;
use App\Database\Migrator;
use App\Http\Aplicacion;
use App\Models\Usuario;
use App\Repositories\PdoUsuarioRepository;
use App\Support\Env;
use App\Support\Uuid;
use Firebase\JWT\JWT;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\UploadedFile;

Env::cargar(__DIR__ . '/../.env');

function afirmar(bool $condicion, string $mensaje): void
{
    if (!$condicion) {
        throw new RuntimeException("FALLÓ: $mensaje");
    }
    echo "  ok - $mensaje\n";
}

/** Inicia sesión y devuelve el token. */
function iniciar(App $app, string $correo, string $clave): string
{
    [$codigo, $sesion] = llamar($app, 'POST', '/api/sesion', ['email' => $correo, 'password' => $clave]);
    if ($codigo !== 200) {
        throw new RuntimeException("No se pudo iniciar sesión con $correo");
    }

    return $sesion['token'];
}

/** @return array{0: int, 1: mixed} código HTTP y cuerpo JSON decodificado */
function llamar(App $app, string $metodo, string $ruta, ?array $cuerpo = null, ?string $token = null, ?string $ip = null): array
{
    $solicitud = (new ServerRequestFactory())->createServerRequest($metodo, $ruta, ['REMOTE_ADDR' => $ip ?? ''])
        ->withHeader('Accept', 'application/json');

    if ($token !== null) {
        $solicitud = $solicitud->withHeader('Authorization', 'Bearer ' . $token);
    }
    if ($cuerpo !== null) {
        $solicitud = $solicitud
            ->withHeader('Content-Type', 'application/json')
            ->withBody((new StreamFactory())->createStream(json_encode($cuerpo, JSON_THROW_ON_ERROR)));
    }

    $respuesta = $app->handle($solicitud);

    return [$respuesta->getStatusCode(), json_decode((string) $respuesta->getBody(), true)];
}

/** Sube un archivo en multipart y devuelve código, cuerpo JSON y la respuesta. */
function subir(App $app, string $contenido, string $tipo, ?string $token): array
{
    $archivo = new UploadedFile((new StreamFactory())->createStream($contenido), 'archivo.png', 'image/png', strlen($contenido), UPLOAD_ERR_OK);
    $solicitud = (new ServerRequestFactory())->createServerRequest('POST', '/api/archivos', ['REMOTE_ADDR' => ''])
        ->withHeader('Accept', 'application/json')
        ->withUploadedFiles(['archivo' => $archivo])
        ->withParsedBody(['tipo' => $tipo]);

    if ($token !== null) {
        $solicitud = $solicitud->withHeader('Authorization', 'Bearer ' . $token);
    }

    $respuesta = $app->handle($solicitud);

    return [$respuesta->getStatusCode(), json_decode((string) $respuesta->getBody(), true)];
}

$archivosCreados = [];
$secreto = Env::get('JWT_SECRETO');
if (strlen($secreto) < 32) {
    fwrite(STDERR, "Falta JWT_SECRETO (mínimo 32 caracteres) en .env\n");
    exit(1);
}

$pdo = Connection::desdeEntorno();
(new Migrator($pdo, __DIR__ . '/../migrations'))->migrar();

$app = Aplicacion::crear($pdo, $secreto);
$usuarios = new PdoUsuarioRepository($pdo);
$tokens = new Tokens($secreto);

$pdo->beginTransaction();
try {
    echo "Rutas públicas:\n";
    [$codigo] = llamar($app, 'GET', '/api/salud');
    afirmar($codigo === 200, 'GET /api/salud responde 200');

    echo "Usuarios e inicio de sesión:\n";
    $clavePrueba = 'clave-de-prueba-123';
    $admin = new Usuario(Uuid::nuevo(), 'admin-' . Uuid::nuevo() . '@ejemplo.test', 'Admin de prueba', password_hash($clavePrueba, PASSWORD_BCRYPT), 'administrador', null, true);
    $inactivo = new Usuario(Uuid::nuevo(), 'inactivo-' . Uuid::nuevo() . '@ejemplo.test', 'Inactivo', password_hash($clavePrueba, PASSWORD_BCRYPT), 'transferencista', 'norte', false);
    $usuarios->guardar($admin);
    $usuarios->guardar($inactivo);

    [$codigo, $sesion] = llamar($app, 'POST', '/api/sesion', ['email' => strtoupper($admin->email), 'password' => $clavePrueba]);
    afirmar($codigo === 200 && isset($sesion['token']), 'inicio de sesión correcto devuelve token (correo sin importar mayúsculas)');
    afirmar(!isset($sesion['usuario']['password_hash']) && $sesion['usuario']['rol'] === 'administrador', 'la respuesta no expone el hash y trae el rol');
    $token = $sesion['token'];

    [$codigo] = llamar($app, 'POST', '/api/sesion', ['email' => $admin->email, 'password' => 'mala-clave']);
    afirmar($codigo === 401, 'contraseña incorrecta responde 401');
    [$codigo] = llamar($app, 'POST', '/api/sesion', ['email' => 'no-existe@ejemplo.test', 'password' => $clavePrueba]);
    afirmar($codigo === 401, 'correo inexistente responde 401');
    [$codigo] = llamar($app, 'POST', '/api/sesion', ['email' => $inactivo->email, 'password' => $clavePrueba]);
    afirmar($codigo === 401, 'usuario desactivado no puede iniciar sesión');
    [$codigo] = llamar($app, 'POST', '/api/sesion', ['email' => $admin->email]);
    afirmar($codigo === 401, 'sesión sin contraseña responde 401');

    echo "Protección por token:\n";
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
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", $farmacia);
    afirmar($codigo === 401, 'PUT sin token responde 401');
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", $farmacia, 'token-inventado');
    afirmar($codigo === 401, 'PUT con token inválido responde 401');

    $firmadoConOtraClave = JWT::encode(['sub' => $admin->id, 'rol' => 'administrador', 'exp' => time() + 60], str_repeat('x', 32), 'HS256');
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", $farmacia, $firmadoConOtraClave);
    afirmar($codigo === 401, 'token firmado con otra clave responde 401');

    $vencido = JWT::encode(['sub' => $admin->id, 'rol' => 'administrador', 'exp' => time() - 60], $secreto, 'HS256');
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", $farmacia, $vencido);
    afirmar($codigo === 401, 'token vencido responde 401');

    echo "Farmacias:\n";
    [$codigo, $cuerpo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", $farmacia, $token);
    afirmar($codigo === 200 && $cuerpo['name'] === 'Farmacia de prueba', 'PUT farmacia con token guarda y responde 200');
    [$codigo, $lista] = llamar($app, 'GET', '/api/farmacias', null, $token);
    afirmar($codigo === 200 && in_array($farmaciaId, array_column($lista, 'id'), true), 'GET farmacias incluye la nueva');
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", array_diff_key($farmacia, ['name' => true]), $token);
    afirmar($codigo === 422, 'farmacia sin nombre responde 422');
    [$codigo] = llamar($app, 'PUT', '/api/farmacias/' . Uuid::nuevo(), $farmacia, $token);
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

    [$codigo] = llamar($app, 'PUT', "/api/visitas/$visitaId", $visita, $token);
    afirmar($codigo === 200, 'PUT visita válida responde 200');

    [$codigo, $leida] = llamar($app, 'GET', "/api/visitas/$visitaId", null, $token);
    afirmar($codigo === 200 && count($leida['products']) === 1 && $leida['products'][0]['units'] === 12, 'GET visita devuelve los productos');
    afirmar($leida['arrival_at'] === '2026-12-04T15:30:00.000Z', 'la fecha de llegada viaja en UTC con milisegundos');
    afirmar($leida['check_in']['lat'] === 4.6 && $leida['check_out'] === null, 'GPS de entrada y salida correctos');

    [$codigo, $delaFarmacia] = llamar($app, 'GET', "/api/farmacias/$farmaciaId/visitas", null, $token);
    afirmar($codigo === 200 && count($delaFarmacia) === 1, 'GET visitas de la farmacia lista la visita');

    $conUnidadesMalas = $visita;
    $conUnidadesMalas['products'][0]['units'] = 1000000;
    [$codigo, $error] = llamar($app, 'PUT', "/api/visitas/$visitaId", $conUnidadesMalas, $token);
    afirmar($codigo === 422 && str_contains($error['error'], 'units'), 'unidades fuera de rango responden 422');

    $conFarmaciaInexistente = $visita;
    $conFarmaciaInexistente['pharmacy_id'] = Uuid::nuevo();
    $conFarmaciaInexistente['id'] = Uuid::nuevo();
    [$codigo] = llamar($app, 'PUT', '/api/visitas/' . $conFarmaciaInexistente['id'], $conFarmaciaInexistente, $token);
    afirmar($codigo === 422, 'visita con farmacia inexistente responde 422');

    $promocionInvalida = $visita;
    $promocionInvalida['promotions'][0]['kind'] = 'devolucion';
    [$codigo] = llamar($app, 'PUT', "/api/visitas/$visitaId", $promocionInvalida, $token);
    afirmar($codigo === 422, 'tipo de promoción desconocido responde 422');

    [$codigo] = llamar($app, 'GET', '/api/visitas/no-es-uuid', null, $token);
    afirmar($codigo === 422, 'id que no es UUID responde 422 en GET');
    [$codigo] = llamar($app, 'GET', '/api/visitas/' . Uuid::nuevo(), null, $token);
    afirmar($codigo === 404, 'visita inexistente responde 404');

    echo "Permisos por rol y zona:\n";
    $farmaciaSur = [
        'id' => Uuid::nuevo(),
        'name' => 'Farmacia del sur',
        'chain' => 'Independiente',
        'zone' => 'sur',
        'address' => '',
        'manager' => '',
        'priority' => 3,
    ];
    [$codigo] = llamar($app, 'PUT', '/api/farmacias/' . $farmaciaSur['id'], $farmaciaSur, $token);
    afirmar($codigo === 200, 'administrador crea una farmacia de otra zona');

    $transNorte = new Usuario(Uuid::nuevo(), 'tn-' . Uuid::nuevo() . '@ejemplo.test', 'Transferencista norte', password_hash($clavePrueba, PASSWORD_BCRYPT), 'transferencista', 'norte', true);
    $transSur = new Usuario(Uuid::nuevo(), 'ts-' . Uuid::nuevo() . '@ejemplo.test', 'Transferencista sur', password_hash($clavePrueba, PASSWORD_BCRYPT), 'transferencista', 'sur', true);
    $supNorte = new Usuario(Uuid::nuevo(), 'sn-' . Uuid::nuevo() . '@ejemplo.test', 'Supervisor norte', password_hash($clavePrueba, PASSWORD_BCRYPT), 'supervisor', 'norte', true);
    foreach ([$transNorte, $transSur, $supNorte] as $otro) {
        $usuarios->guardar($otro);
    }
    $tn = iniciar($app, $transNorte->email, $clavePrueba);
    $ts = iniciar($app, $transSur->email, $clavePrueba);
    $sn = iniciar($app, $supNorte->email, $clavePrueba);

    [$codigo, $listaTn] = llamar($app, 'GET', '/api/farmacias', null, $tn);
    $idsTn = array_column($listaTn, 'id');
    afirmar($codigo === 200 && in_array($farmaciaId, $idsTn, true) && !in_array($farmaciaSur['id'], $idsTn, true), 'transferencista norte solo ve farmacias de norte');
    [, $listaTs] = llamar($app, 'GET', '/api/farmacias', null, $ts);
    afirmar(!in_array($farmaciaId, array_column($listaTs, 'id'), true), 'transferencista sur no ve farmacias de norte');
    [, $listaSn] = llamar($app, 'GET', '/api/farmacias', null, $sn);
    afirmar(in_array($farmaciaId, array_column($listaSn, 'id'), true) && !in_array($farmaciaSur['id'], array_column($listaSn, 'id'), true), 'supervisor norte ve solo su zona');

    [$codigo] = llamar($app, 'PUT', '/api/farmacias/' . $farmaciaSur['id'], $farmaciaSur, $tn);
    afirmar($codigo === 403, 'transferencista no edita farmacias de otra zona');
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", array_merge($farmacia, ['zone' => 'sur']), $tn);
    afirmar($codigo === 403, 'transferencista no puede mover una farmacia a otra zona');
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", array_merge($farmacia, ['zone' => 'norte']), $tn);
    afirmar($codigo === 200, 'transferencista edita farmacias de su zona');
    [$codigo] = llamar($app, 'PUT', "/api/farmacias/$farmaciaId", array_merge($farmacia, ['zone' => 'norte']), $sn);
    afirmar($codigo === 403, 'supervisor no edita farmacias');

    $visitaTn = [
        'id' => Uuid::nuevo(),
        'pharmacy_id' => $farmaciaId,
        'arrival_at' => '2026-12-05T13:00:00Z',
        'departure_at' => null,
        'finalized' => false,
        'competitors' => '',
        'notes' => '',
        'training_notes' => '',
        'check_in' => null,
        'check_out' => null,
        'tracking_consent' => false,
        'signer_name' => '',
        'signature_key' => null,
        'products' => [],
        'transfers' => [],
        'promotions' => [],
        'photos' => [],
        'track' => [],
    ];
    [$codigo] = llamar($app, 'PUT', '/api/visitas/' . $visitaTn['id'], $visitaTn, $tn);
    afirmar($codigo === 200, 'transferencista norte registra una visita en su zona');

    $visitaTs = $visitaTn;
    $visitaTs['id'] = Uuid::nuevo();
    [$codigo] = llamar($app, 'PUT', '/api/visitas/' . $visitaTs['id'], $visitaTs, $ts);
    afirmar($codigo === 403, 'transferencista sur no registra visitas en una farmacia de norte');

    [$codigo] = llamar($app, 'GET', '/api/visitas/' . $visitaTn['id'], null, $tn);
    afirmar($codigo === 200, 'el dueño ve su visita');
    [$codigo] = llamar($app, 'GET', '/api/visitas/' . $visitaTn['id'], null, $ts);
    afirmar($codigo === 404, 'otro transferencista no ve la visita ajena (404)');
    [$codigo] = llamar($app, 'GET', '/api/visitas/' . $visitaTn['id'], null, $sn);
    afirmar($codigo === 200, 'supervisor de la zona ve la visita');
    [$codigo] = llamar($app, 'PUT', '/api/visitas/' . $visitaTn['id'], $visitaTn, $sn);
    afirmar($codigo === 403, 'supervisor no edita visitas');
    [$codigo] = llamar($app, 'PUT', '/api/visitas/' . $visitaTn['id'], array_merge($visitaTn, ['notes' => 'Intento ajeno']), $ts);
    afirmar($codigo === 404, 'otro transferencista no edita la visita ajena (404)');

    [$codigo] = llamar($app, 'PUT', "/api/visitas/$visitaId", $visita, $tn);
    afirmar($codigo === 404, 'transferencista no ve ni edita visitas creadas por otro (404)');
    [$codigo, $visitasTn] = llamar($app, 'GET', "/api/farmacias/$farmaciaId/visitas", null, $tn);
    afirmar($codigo === 200 && array_column($visitasTn, 'id') === [$visitaTn['id']], 'lista de visitas del transferencista solo trae las suyas');
    [$codigo, $visitasSn] = llamar($app, 'GET', "/api/farmacias/$farmaciaId/visitas", null, $sn);
    afirmar($codigo === 200 && count($visitasSn) === 2, 'lista del supervisor trae todas las visitas de su zona');
    [$codigo] = llamar($app, 'GET', "/api/farmacias/$farmaciaId/visitas", null, $ts);
    afirmar($codigo === 404, 'farmacia de otra zona no se lista para el transferencista sur (404)');

    [$codigo] = llamar($app, 'PUT', '/api/visitas/' . $visitaTn['id'], array_merge($visitaTn, ['notes' => 'Actualizada']), $tn);
    afirmar($codigo === 200, 'el dueño actualiza su visita');
    [$codigo] = llamar($app, 'GET', '/api/visitas/' . $visitaTn['id'], null, $ts);
    afirmar($codigo === 404, 'tras actualizar, la visita sigue siendo del mismo dueño');

    [$codigo] = llamar($app, 'GET', '/api/farmacias', null, 'token-inventado');
    afirmar($codigo === 401, 'sin token válido no se listan farmacias');

    echo "Sincronización:\n";
    $visitaSinIds = $visitaTn;
    $visitaSinIds['id'] = Uuid::nuevo();
    $visitaSinIds['transfers'] = [['product' => 'ALGINA', 'distributor' => 'Distribuidor B', 'quantity' => 3]];
    $visitaSinIds['photos'] = [['kind' => 'before', 'taken_at' => '2026-12-05T13:10:00Z', 'storage_key' => null]];
    [$codigo, $guardadaSinIds] = llamar($app, 'PUT', '/api/visitas/' . $visitaSinIds['id'], $visitaSinIds, $tn);
    afirmar($codigo === 200 && Uuid::esValido($guardadaSinIds['transfers'][0]['id']), 'los detalles sin id reciben un id generado por el servidor');

    [$codigo, $listaVisitasTn] = llamar($app, 'GET', '/api/visitas', null, $tn);
    $idsTn = array_column($listaVisitasTn, 'id');
    afirmar($codigo === 200 && in_array($visitaSinIds['id'], $idsTn, true) && !in_array($visitaId, $idsTn, true), 'GET /api/visitas del transferencista trae solo sus visitas');
    [$codigo, $listaVisitasSn] = llamar($app, 'GET', '/api/visitas', null, $sn);
    afirmar($codigo === 200 && in_array($visitaSinIds['id'], array_column($listaVisitasSn, 'id'), true), 'GET /api/visitas del supervisor trae las visitas de su zona');
    [$codigo, $listaVisitasTs] = llamar($app, 'GET', '/api/visitas', null, $ts);
    afirmar($codigo === 200 && !in_array($visitaSinIds['id'], array_column($listaVisitasTs, 'id'), true), 'el transferencista sur no ve visitas de norte');

    echo "Revocación y límite de intentos:\n";
    $correoRev = 'rev-' . Uuid::nuevo() . '@ejemplo.test';
    $usuarios->guardar(new Usuario(Uuid::nuevo(), $correoRev, 'Revocable', password_hash($clavePrueba, PASSWORD_BCRYPT), 'transferencista', 'norte', true));
    [, $sesionRev] = llamar($app, 'POST', '/api/sesion', ['email' => $correoRev, 'password' => $clavePrueba]);
    $tokenRev = $sesionRev['token'];
    [$codigo] = llamar($app, 'GET', '/api/farmacias', null, $tokenRev);
    afirmar($codigo === 200, 'el token recién emitido funciona');

    $revisado = $usuarios->buscarPorEmail($correoRev);
    $usuarios->guardar(new Usuario($revisado->id, $correoRev, 'Revocable', $revisado->passwordHash, 'transferencista', 'norte', false));
    [$codigo] = llamar($app, 'GET', '/api/farmacias', null, $tokenRev);
    afirmar($codigo === 401, 'desactivar al usuario invalida su token vigente');

    $correoCierre = 'cierre-' . Uuid::nuevo() . '@ejemplo.test';
    $cierre = new Usuario(Uuid::nuevo(), $correoCierre, 'Cierre', password_hash($clavePrueba, PASSWORD_BCRYPT), 'transferencista', 'norte', true);
    $usuarios->guardar($cierre);
    [, $sesionCierre] = llamar($app, 'POST', '/api/sesion', ['email' => $correoCierre, 'password' => $clavePrueba]);
    $usuarios->invalidarSesiones($cierre->id);
    [$codigo] = llamar($app, 'GET', '/api/farmacias', null, $sesionCierre['token']);
    afirmar($codigo === 401, 'invalidar sesiones revoca los tokens emitidos antes');

    $correoBloq = 'bloq-' . Uuid::nuevo() . '@ejemplo.test';
    $usuarios->guardar(new Usuario(Uuid::nuevo(), $correoBloq, 'Bloqueable', password_hash($clavePrueba, PASSWORD_BCRYPT), 'transferencista', 'norte', true));
    for ($intento = 1; $intento <= LimiteLogin::MAX_FALLOS_CORREO; $intento++) {
        llamar($app, 'POST', '/api/sesion', ['email' => $correoBloq, 'password' => 'mala-clave']);
    }
    [$codigo] = llamar($app, 'POST', '/api/sesion', ['email' => $correoBloq, 'password' => $clavePrueba]);
    afirmar($codigo === 429, 'tras los intentos fallidos, ni la contraseña correcta entra (429)');

    $ipAtacante = '10.99.1.' . random_int(1, 200);
    for ($intento = 1; $intento <= LimiteLogin::MAX_FALLOS_IP; $intento++) {
        llamar($app, 'POST', '/api/sesion', ['email' => "atacante$intento-" . Uuid::nuevo() . '@ejemplo.test', 'password' => 'x'], null, $ipAtacante);
    }
    $correoIp = 'ip-' . Uuid::nuevo() . '@ejemplo.test';
    $usuarios->guardar(new Usuario(Uuid::nuevo(), $correoIp, 'Por IP', password_hash($clavePrueba, PASSWORD_BCRYPT), 'transferencista', 'norte', true));
    [$codigo] = llamar($app, 'POST', '/api/sesion', ['email' => $correoIp, 'password' => $clavePrueba], null, $ipAtacante);
    afirmar($codigo === 429, 'tras muchos fallos desde una IP, esa IP queda bloqueada aunque el correo sea válido');
    [$codigo] = llamar($app, 'POST', '/api/sesion', ['email' => $correoIp, 'password' => $clavePrueba], null, '10.98.1.1');
    afirmar($codigo === 200, 'otra IP sigue pudiendo entrar con el mismo correo');

    echo "Archivos (fotos y firmas):\n";
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    [$codigo, $subida] = subir($app, $png, 'foto', $token);
    afirmar($codigo === 201 && AlmacenArchivos::claveValida($subida['clave']) && $subida['mime'] === 'image/png', 'subir PNG responde 201 con la clave');
    $clavePng = $subida['clave'];
    $archivosCreados[] = $clavePng;

    [$codigo, $subida] = subir($app, $png, 'firma', $token);
    $claveFirma = $subida['clave'];
    $archivosCreados[] = $claveFirma;
    afirmar($codigo === 201, 'subir firma responde 201');

    [$codigo] = subir($app, 'texto plano, no es imagen', 'foto', $token);
    afirmar($codigo === 422, 'un archivo que no es JPG ni PNG responde 422');
    [$codigo] = subir($app, $png, 'otro', $token);
    afirmar($codigo === 422, 'tipo distinto de foto o firma responde 422');
    [$codigo] = subir($app, $png, 'foto', null);
    afirmar($codigo === 401, 'subir sin token responde 401');

    /** Copia de la visita de prueba con ids propios en sus detalles (los ids no pueden repetirse entre visitas). */
    $copiaDeVisita = static function () use ($visita): array {
        $copia = $visita;
        $copia['id'] = Uuid::nuevo();
        $copia['transfers'][0]['id'] = Uuid::nuevo();
        $copia['promotions'][0]['id'] = Uuid::nuevo();
        $copia['photos'][0]['id'] = Uuid::nuevo();
        $copia['track'][0]['id'] = Uuid::nuevo();

        return $copia;
    };

    $visitaConArchivos = $copiaDeVisita();
    $visitaConArchivos['photos'][0]['storage_key'] = $clavePng;
    $visitaConArchivos['signature_key'] = $claveFirma;
    [$codigo, $guardada] = llamar($app, 'PUT', '/api/visitas/' . $visitaConArchivos['id'], $visitaConArchivos, $token);
    afirmar($codigo === 200 && $guardada['signature_key'] === $claveFirma, 'visita con foto y firma subidas se guarda');

    $conClaveInexistente = $visitaConArchivos;
    $conClaveInexistente['photos'][0]['storage_key'] = Uuid::nuevo() . '.png';
    [$codigo] = llamar($app, 'PUT', '/api/visitas/' . $visitaConArchivos['id'], $conClaveInexistente, $token);
    afirmar($codigo === 422, 'una visita que referencia una foto inexistente responde 422');

    $firmaComoFoto = $visitaConArchivos;
    $firmaComoFoto['photos'][0]['storage_key'] = $claveFirma;
    [$codigo] = llamar($app, 'PUT', '/api/visitas/' . $visitaConArchivos['id'], $firmaComoFoto, $token);
    afirmar($codigo === 422, 'usar una firma como foto responde 422');

    [$codigo] = llamar($app, 'GET', "/api/archivos/$clavePng", null, $token);
    afirmar($codigo === 200, 'descargar el archivo propio responde 200');

    $correoOtro = 'otro-' . Uuid::nuevo() . '@ejemplo.test';
    $usuarios->guardar(new Usuario(Uuid::nuevo(), $correoOtro, 'Otro', password_hash($clavePrueba, PASSWORD_BCRYPT), 'transferencista', 'norte', true));
    $tokenOtro = iniciar($app, $correoOtro, $clavePrueba);
    [$codigo] = llamar($app, 'GET', "/api/archivos/$clavePng", null, $tokenOtro);
    afirmar($codigo === 404, 'otro usuario no puede descargar un archivo ajeno');
    $visitaOtro = $copiaDeVisita();
    $visitaOtro['photos'][0]['storage_key'] = $clavePng;
    $visitaOtro['signature_key'] = $claveFirma;
    [$codigo] = llamar($app, 'PUT', '/api/visitas/' . $visitaOtro['id'], $visitaOtro, $tokenOtro);
    afirmar($codigo === 422, 'otro usuario no puede referenciar archivos ajenos en una visita');
    [$codigo] = llamar($app, 'GET', '/api/archivos/secreto.png', null, $token);
    afirmar($codigo === 404, 'una clave que no tiene el formato del almacenamiento responde 404');

    $pdo->rollBack();
    foreach ($archivosCreados as $clave) {
        @unlink(dirname(__DIR__) . '/almacen/archivos/' . $clave);
    }
    echo "Todas las pruebas de rutas pasaron. Datos de prueba revertidos.\n";
} catch (Throwable $error) {
    $pdo->rollBack();
    foreach ($archivosCreados as $clave) {
        @unlink(dirname(__DIR__) . '/almacen/archivos/' . $clave);
    }
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
