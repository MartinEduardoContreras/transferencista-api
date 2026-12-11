<?php

declare(strict_types=1);

// Prueba del panel de administración (/admin) contra la base de .env. Todo corre dentro de una
// transacción que se deshace al final.
// Uso: php tests/admin.php

require __DIR__ . '/../vendor/autoload.php';

use App\Admin\Panel;
use App\Auth\Tokens;
use App\Database\Connection;
use App\Database\Migrator;
use App\Http\Aplicacion;
use App\Models\Usuario;
use App\Repositories\PdoUsuarioRepository;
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

/**
 * @param array<string, string> $formulario
 * @param array<string, string> $cookies
 * @return array{0: int, 1: array<string, string>, 2: string} código, cabeceras y cuerpo
 */
function pedir(App $app, string $metodo, string $ruta, array $formulario = [], array $cookies = [], ?string $json = null, ?string $bearer = null): array
{
    $solicitud = (new ServerRequestFactory())->createServerRequest($metodo, $ruta)
        ->withCookieParams($cookies);
    if ($bearer !== null) {
        $solicitud = $solicitud->withHeader('Authorization', 'Bearer ' . $bearer);
    }

    if ($json !== null) {
        $solicitud = $solicitud->withHeader('Content-Type', 'application/json')
            ->withBody((new StreamFactory())->createStream($json));
    } elseif ($metodo === 'POST') {
        $solicitud = $solicitud->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody((new StreamFactory())->createStream(http_build_query($formulario)));
    }

    $respuesta = $app->handle($solicitud);
    $cabeceras = [];
    foreach ($respuesta->getHeaders() as $nombre => $valores) {
        $cabeceras[strtolower($nombre)] = implode(', ', $valores);
    }

    return [$respuesta->getStatusCode(), $cabeceras, (string) $respuesta->getBody()];
}

/** Valor de la cookie de sesión que devuelve la respuesta de login. */
function valorCookie(array $cabeceras): string
{
    preg_match('/admin_sesion=([^;]+)/', $cabeceras['set-cookie'] ?? '', $coincidencias);

    return $coincidencias[1] ?? '';
}

$secreto = Env::get('JWT_SECRETO');
$pdo = Connection::desdeEntorno();
(new Migrator($pdo, __DIR__ . '/../migrations'))->migrar();

$usuarios = new PdoUsuarioRepository($pdo);
$app = Aplicacion::crear($pdo, $secreto);

$pdo->beginTransaction();
try {
    echo "Inicio de sesión:\n";
    $clave = 'clave-de-prueba-123';
    $admin = new Usuario(Uuid::nuevo(), 'admin-' . Uuid::nuevo() . '@ejemplo.test', 'Admin de prueba', password_hash($clave, PASSWORD_BCRYPT), 'administrador', null, true);
    $trans = new Usuario(Uuid::nuevo(), 'trans-' . Uuid::nuevo() . '@ejemplo.test', 'Transferencista de prueba', password_hash($clave, PASSWORD_BCRYPT), 'transferencista', 'norte', true);
    $usuarios->guardar($admin);
    $usuarios->guardar($trans);

    [$codigo, $cabeceras] = pedir($app, 'GET', '/admin/login');
    afirmar($codigo === 200, 'la página de entrada responde 200');
    [$codigo] = pedir($app, 'GET', '/admin');
    afirmar($codigo === 303, 'sin sesión, /admin redirige a la entrada');

    [$codigo] = pedir($app, 'POST', '/admin/login', ['email' => $trans->email, 'password' => $clave]);
    afirmar($codigo === 401, 'un transferencista no puede entrar al panel');
    [$codigo] = pedir($app, 'POST', '/admin/login', ['email' => $admin->email, 'password' => 'mala']);
    afirmar($codigo === 401, 'contraseña incorrecta no entra al panel');

    [$codigo, $cabeceras] = pedir($app, 'POST', '/admin/login', ['email' => $admin->email, 'password' => $clave]);
    afirmar($codigo === 303 && str_contains($cabeceras['set-cookie'] ?? '', 'HttpOnly') && str_contains($cabeceras['set-cookie'] ?? '', 'SameSite=Strict'), 'el administrador entra y recibe cookie HttpOnly y SameSite=Strict');
    $sesion = valorCookie($cabeceras);
    $cookies = ['admin_sesion' => $sesion];
    $csrf = Panel::tokenCsrf($sesion);

    echo "Páginas protegidas:\n";
    [$codigo, , $cuerpo] = pedir($app, 'GET', '/admin', [], $cookies);
    afirmar($codigo === 200 && str_contains($cuerpo, 'Farmacias registradas'), 'el inicio muestra los contadores');
    [$codigo, , $cuerpo] = pedir($app, 'GET', '/admin/usuarios', [], $cookies);
    afirmar($codigo === 200 && str_contains($cuerpo, $admin->email), 'la lista de usuarios muestra los usuarios');

    [$codigo, , $cuerpo] = pedir($app, 'GET', '/admin/usuarios', [], ['admin_sesion' => valorCookie($cabeceras) . 'x']);
    afirmar($codigo === 303, 'una cookie alterada no da acceso');

    $tokenTrans = (new Tokens($secreto))->emitir($trans);
    [$codigo] = pedir($app, 'GET', '/admin', [], ['admin_sesion' => $tokenTrans]);
    afirmar($codigo === 303, 'un token de transferencista no da acceso al panel');

    echo "Formularios y CSRF:\n";
    [$codigo] = pedir($app, 'POST', '/admin/usuarios', ['email' => 'nuevo@ejemplo.test', 'nombre' => 'Nuevo', 'rol' => 'transferencista', 'zona' => 'norte'], $cookies);
    afirmar($codigo === 403, 'POST sin token CSRF responde 403');
    [$codigo] = pedir($app, 'POST', '/admin/usuarios', ['csrf' => 'otro', 'email' => 'nuevo@ejemplo.test', 'nombre' => 'Nuevo', 'rol' => 'transferencista', 'zona' => 'norte'], $cookies);
    afirmar($codigo === 403, 'POST con CSRF ajeno responde 403');

    echo "Usuarios:\n";
    $correoNuevo = 'nuevo-' . Uuid::nuevo() . '@ejemplo.test';
    [$codigo, , $cuerpo] = pedir($app, 'POST', '/admin/usuarios', [
        'csrf' => $csrf, 'email' => $correoNuevo, 'nombre' => 'Transferencista nueva', 'rol' => 'transferencista', 'zona' => 'sur',
    ], $cookies);
    afirmar($codigo === 200 && str_contains($cuerpo, 'Contraseña temporal'), 'crear usuario muestra la contraseña temporal una vez');
    preg_match('/<code>([^<]+)<\/code>/', $cuerpo, $coincidencias);
    $contrasenaNueva = html_entity_decode($coincidencias[1] ?? '');
    [$codigo] = pedir($app, 'POST', '/api/sesion', [], [], json_encode(['email' => $correoNuevo, 'password' => $contrasenaNueva], JSON_THROW_ON_ERROR));
    afirmar($codigo === 200, 'el usuario nuevo inicia sesión en la API con la contraseña temporal');

    [$codigo, , $cuerpo] = pedir($app, 'POST', '/admin/usuarios', [
        'csrf' => $csrf, 'email' => $correoNuevo, 'nombre' => 'Repetida', 'rol' => 'transferencista', 'zona' => 'sur',
    ], $cookies);
    afirmar($codigo === 422 && str_contains($cuerpo, 'Ya existe'), 'correo repetido responde 422');
    [$codigo] = pedir($app, 'POST', '/admin/usuarios', [
        'csrf' => $csrf, 'email' => 'sinzona-' . Uuid::nuevo() . '@ejemplo.test', 'nombre' => 'Sin zona', 'rol' => 'supervisor', 'zona' => '',
    ], $cookies);
    afirmar($codigo === 422, 'supervisor sin zona responde 422');

    $idNuevo = null;
    foreach ($usuarios->todos() as $u) {
        if ($u->email === $correoNuevo) {
            $idNuevo = $u->id;
        }
    }
    afirmar($idNuevo !== null, 'el usuario nuevo quedó guardado');
    [$codigo] = pedir($app, 'POST', "/admin/usuarios/$idNuevo/activo", ['csrf' => $csrf, 'activo' => '0'], $cookies);
    afirmar($codigo === 303, 'desactivar usuario redirige a la lista');
    [$codigo] = pedir($app, 'POST', '/api/sesion', [], [], json_encode(['email' => $correoNuevo, 'password' => $contrasenaNueva], JSON_THROW_ON_ERROR));
    afirmar($codigo === 401, 'un usuario desactivado ya no puede iniciar sesión en la API');

    [$codigo] = pedir($app, 'POST', "/admin/usuarios/{$admin->id}/activo", ['csrf' => $csrf, 'activo' => '0'], $cookies);
    afirmar($codigo === 422, 'el administrador no puede desactivarse a sí mismo');

    echo "Farmacias:\n";
    $farmaciaId = Uuid::nuevo();
    [$codigo] = pedir($app, 'POST', '/admin/farmacias', [
        'csrf' => $csrf, 'id' => $farmaciaId, 'name' => 'Farmacia admin', 'chain' => 'Cadena X', 'zone' => 'norte',
        'address' => 'Calle 9', 'manager' => 'Ana', 'priority' => '2',
    ], $cookies);
    afirmar($codigo === 303, 'crear farmacia redirige a la lista');
    [$codigo, , $cuerpo] = pedir($app, 'GET', '/admin/farmacias', [], $cookies);
    afirmar($codigo === 200 && str_contains($cuerpo, 'Farmacia admin'), 'la farmacia nueva aparece en la lista');

    [$codigo, , $cuerpo] = pedir($app, 'POST', '/admin/farmacias', [
        'csrf' => $csrf, 'id' => $farmaciaId, 'name' => 'Farmacia admin', 'chain' => 'Cadena X', 'zone' => 'norte',
        'address' => '', 'manager' => '', 'priority' => 'abc',
    ], $cookies);
    afirmar($codigo === 422, 'prioridad no numérica responde 422');

    [$codigo, , $cuerpo] = pedir($app, 'GET', "/admin/farmacias/$farmaciaId", [], $cookies);
    afirmar($codigo === 200 && str_contains($cuerpo, 'value="Farmacia admin"'), 'el formulario de edición trae los datos');
    [$codigo] = pedir($app, 'GET', '/admin/farmacias/' . Uuid::nuevo(), [], $cookies);
    afirmar($codigo === 404, 'farmacia inexistente responde 404');

    echo "Cierre de sesión:\n";
    [, , $cuerpoApi] = pedir($app, 'POST', '/api/sesion', [], [], json_encode(['email' => $admin->email, 'password' => $clave], JSON_THROW_ON_ERROR));
    $tokenApi = json_decode($cuerpoApi, true)['token'];
    [$codigo] = pedir($app, 'GET', '/api/farmacias', [], [], null, $tokenApi);
    afirmar($codigo === 200, 'el token de la API del administrador funciona antes de salir');

    [$codigo, $cabecerasSalida] = pedir($app, 'POST', '/admin/salir', ['csrf' => $csrf], $cookies);
    afirmar($codigo === 303 && str_contains($cabecerasSalida['set-cookie'] ?? '', 'Max-Age=0'), 'salir borra la cookie de sesión');
    [$codigo] = pedir($app, 'GET', '/admin', [], $cookies);
    afirmar($codigo === 303, 'la cookie de la sesión cerrada ya no da acceso al panel');
    [$codigo] = pedir($app, 'GET', '/api/farmacias', [], [], null, $tokenApi);
    afirmar($codigo === 401, 'cerrar sesión en el panel también invalida los tokens de la API');

    $pdo->rollBack();
    echo "Todas las pruebas del panel pasaron. Datos de prueba revertidos.\n";
} catch (Throwable $error) {
    $pdo->rollBack();
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
