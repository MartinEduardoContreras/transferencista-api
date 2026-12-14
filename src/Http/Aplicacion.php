<?php

declare(strict_types=1);

namespace App\Http;

use App\Admin\Panel;
use App\Auth\LimiteLogin;
use App\Auth\Permisos;
use App\Auth\Tokens;
use App\Models\Pharmacy;
use App\Models\Visit;
use App\Repositories\PdoPharmacyRepository;
use App\Repositories\PdoUsuarioRepository;
use App\Repositories\PdoVisitRepository;
use App\Repositories\PharmacyRepository;
use App\Repositories\UsuarioRepository;
use App\Repositories\VisitRepository;
use App\Support\Uuid;
use InvalidArgumentException;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;

/// Arma la aplicación HTTP con sus rutas. Lo usan public/index.php y las pruebas.
final class Aplicacion
{
    public static function crear(PDO $pdo, string $secretoJwt): App
    {
        return self::montar(
            new PdoPharmacyRepository($pdo),
            new PdoVisitRepository($pdo),
            new PdoUsuarioRepository($pdo),
            new Tokens($secretoJwt),
        );
    }

    public static function montar(
        PharmacyRepository $farmacias,
        VisitRepository $visitas,
        UsuarioRepository $usuarios,
        Tokens $tokens,
    ): App {
        $app = AppFactory::create();
        $app->addBodyParsingMiddleware();
        $app->addRoutingMiddleware();
        $app->addErrorMiddleware(false, true, true);

        // Públicas: comprobar que la API responde y obtener un token.
        $app->get('/api/salud', static function (Request $solicitud, Response $respuesta): Response {
            return Respuesta::json($respuesta, ['estado' => 'ok', 'version_php' => PHP_VERSION]);
        });

        $limite = new LimiteLogin($usuarios);

        $app->post('/api/sesion', static function (Request $s, Response $r) use ($usuarios, $tokens, $limite): Response {
            try {
                $datos = self::cuerpo($s);
                $correo = is_string($datos['email'] ?? null) ? $datos['email'] : '';
                $clave = is_string($datos['password'] ?? null) ? $datos['password'] : '';

                $ip = (string) ($s->getServerParams()['REMOTE_ADDR'] ?? '');
                if ($limite->bloqueado($correo, $ip)) {
                    return Respuesta::error($r, 'Demasiados intentos fallidos. Espera unos minutos e inténtalo de nuevo.', 429);
                }

                $usuario = $usuarios->buscarPorEmail($correo);

                // Mismo mensaje para correo inexistente y contraseña incorrecta.
                if ($usuario === null || !$usuario->activo || !password_verify($clave, $usuario->passwordHash)) {
                    $limite->registrarFallo($correo, $ip);

                    return Respuesta::error($r, 'Correo o contraseña incorrectos.', 401);
                }

                $limite->registrarExito($correo);

                return Respuesta::json($r, [
                    'token' => $tokens->emitir($usuario),
                    'expira_en' => $tokens->duracionSegundos(),
                    'usuario' => Mapeo::usuarioA($usuario),
                ]);
            } catch (InvalidArgumentException $error) {
                return Respuesta::error($r, $error->getMessage(), 422);
            }
        });

        $app->group('/api', function (RouteCollectorProxy $api) use ($farmacias, $visitas): void {
            $api->get('/farmacias', static function (Request $s, Response $r) use ($farmacias): Response {
                $usuario = self::usuarioDe($s);
                $visibles = array_filter(
                    $farmacias->todas(),
                    static fn (Pharmacy $f): bool => Permisos::puedeVerFarmacia($usuario, $f),
                );

                return Respuesta::json($r, array_map(Mapeo::farmaciaA(...), array_values($visibles)));
            });

            $api->put('/farmacias/{id}', static function (Request $s, Response $r, array $args) use ($farmacias): Response {
                $usuario = self::usuarioDe($s);
                try {
                    $farmacia = Mapeo::farmaciaDesde(self::cuerpo($s));
                    self::coincideId($farmacia->id, $args['id']);

                    $existente = $farmacias->buscar($farmacia->id);
                    if (($existente !== null && !Permisos::puedeEditarFarmacia($usuario, $existente))
                        || !Permisos::puedeEditarFarmacia($usuario, $farmacia)) {
                        return Respuesta::error($r, 'No tienes permiso para editar farmacias de esa zona.', 403);
                    }

                    $farmacias->guardar($farmacia);

                    return Respuesta::json($r, Mapeo::farmaciaA($farmacia));
                } catch (InvalidArgumentException $error) {
                    return Respuesta::error($r, $error->getMessage(), 422);
                }
            });

            $api->get('/farmacias/{id}/visitas', static function (Request $s, Response $r, array $args) use ($farmacias, $visitas): Response {
                if (!Uuid::esValido($args['id'])) {
                    return Respuesta::error($r, 'El id no es un UUID válido.', 422);
                }
                $usuario = self::usuarioDe($s);
                $farmacia = $farmacias->buscar($args['id']);
                if ($farmacia === null || !Permisos::puedeVerFarmacia($usuario, $farmacia)) {
                    return Respuesta::error($r, 'La farmacia no existe.', 404);
                }

                $visibles = array_filter(
                    $visitas->deFarmacia($args['id']),
                    static fn (Visit $v): bool => Permisos::puedeVerVisita($usuario, $v, $farmacia),
                );

                return Respuesta::json($r, array_map(Mapeo::visitaA(...), array_values($visibles)));
            });

            // Visitas que el usuario puede ver (sus visitas, o las de su zona si es supervisor).
            $api->get('/visitas', static function (Request $s, Response $r) use ($farmacias, $visitas): Response {
                $usuario = self::usuarioDe($s);
                $visibles = [];
                foreach ($visitas->todas() as $visita) {
                    $farmacia = $farmacias->buscar($visita->pharmacyId);
                    if (Permisos::puedeVerVisita($usuario, $visita, $farmacia)) {
                        $visibles[] = Mapeo::visitaA($visita);
                    }
                }

                return Respuesta::json($r, $visibles);
            });

            $api->get('/visitas/{id}', static function (Request $s, Response $r, array $args) use ($farmacias, $visitas): Response {
                if (!Uuid::esValido($args['id'])) {
                    return Respuesta::error($r, 'El id no es un UUID válido.', 422);
                }
                $usuario = self::usuarioDe($s);
                $visita = $visitas->buscar($args['id']);
                if ($visita === null || !Permisos::puedeVerVisita($usuario, $visita, $farmacias->buscar($visita->pharmacyId))) {
                    return Respuesta::error($r, 'La visita no existe.', 404);
                }

                return Respuesta::json($r, Mapeo::visitaA($visita));
            });

            $api->put('/visitas/{id}', static function (Request $s, Response $r, array $args) use ($farmacias, $visitas): Response {
                $usuario = self::usuarioDe($s);
                try {
                    $existente = $visitas->buscar($args['id']);
                    // El dueño de una visita existente no cambia; una visita nueva es de quien la registra.
                    $visita = Mapeo::visitaDesde(self::cuerpo($s), $existente?->userId ?? $usuario['id']);
                    self::coincideId($visita->id, $args['id']);

                    $farmacia = $farmacias->buscar($visita->pharmacyId);
                    if ($farmacia === null) {
                        throw new InvalidArgumentException('La farmacia de la visita no existe.');
                    }

                    $visitaVisible = $existente === null
                        || Permisos::puedeVerVisita($usuario, $existente, $farmacias->buscar($existente->pharmacyId));
                    if (!$visitaVisible) {
                        return Respuesta::error($r, 'La visita no existe.', 404);
                    }
                    if (!Permisos::puedeEditarVisita($usuario, $existente, $farmacia)) {
                        return Respuesta::error($r, 'No tienes permiso para editar esta visita.', 403);
                    }

                    $visitas->guardar($visita);

                    return Respuesta::json($r, Mapeo::visitaA($visita));
                } catch (InvalidArgumentException $error) {
                    return Respuesta::error($r, $error->getMessage(), 422);
                }
            });
        })->add(new AutenticacionMiddleware($tokens, $usuarios, $app->getResponseFactory()));

        // Panel de administración en HTML (/admin), con su propia sesión por cookie.
        Panel::registrar($app, $farmacias, $usuarios, $tokens);

        return $app;
    }

    /** @return array{id: string, rol: string, zona: ?string} */
    private static function usuarioDe(Request $solicitud): array
    {
        /** @var array{id: string, rol: string, zona: ?string} $usuario */
        $usuario = $solicitud->getAttribute(AutenticacionMiddleware::ATRIBUTO);

        return $usuario;
    }

    /** @return array<string, mixed> */
    private static function cuerpo(Request $solicitud): array
    {
        $datos = $solicitud->getParsedBody();
        if (!is_array($datos) || array_is_list($datos)) {
            throw new InvalidArgumentException('Se esperaba un objeto JSON en el cuerpo de la petición.');
        }

        return $datos;
    }

    private static function coincideId(string $idCuerpo, string $idRuta): void
    {
        if (strtolower($idCuerpo) !== strtolower($idRuta)) {
            throw new InvalidArgumentException('El id de la ruta no coincide con el id del cuerpo.');
        }
    }
}
