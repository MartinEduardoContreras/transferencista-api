<?php

declare(strict_types=1);

namespace App\Http;

use App\Admin\Panel;
use App\Archivos\AlmacenArchivos;
use App\Auth\LimiteLogin;
use App\Auth\Permisos;
use App\Auth\Tokens;
use App\Models\Pharmacy;
use App\Models\Visit;
use App\Repositories\ArchivoRepository;
use App\Repositories\PdoArchivoRepository;
use App\Repositories\PdoPharmacyRepository;
use App\Repositories\PdoUsuarioRepository;
use App\Repositories\PdoVisitRepository;
use App\Repositories\PharmacyRepository;
use App\Repositories\UsuarioRepository;
use App\Repositories\VisitRepository;
use App\Support\Env;
use App\Support\Uuid;
use finfo;
use InvalidArgumentException;
use PDO;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\UploadedFileInterface;
use Slim\App;
use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;

/// Arma la aplicación HTTP con sus rutas. Lo usan public/index.php y las pruebas.
final class Aplicacion
{
    public static function crear(PDO $pdo, string $secretoJwt): App
    {
        $directorio = Env::get('ARCHIVOS_DIR', dirname(__DIR__, 2) . '/almacen/archivos');

        return self::montar(
            new PdoPharmacyRepository($pdo),
            new PdoVisitRepository($pdo),
            new PdoUsuarioRepository($pdo),
            new Tokens($secretoJwt),
            new PdoArchivoRepository($pdo),
            new AlmacenArchivos($directorio),
        );
    }

    public static function montar(
        PharmacyRepository $farmacias,
        VisitRepository $visitas,
        UsuarioRepository $usuarios,
        Tokens $tokens,
        ArchivoRepository $archivos,
        AlmacenArchivos $almacen,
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

        $app->group('/api', function (RouteCollectorProxy $api) use ($farmacias, $visitas, $archivos, $almacen): void {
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

            $api->put('/visitas/{id}', static function (Request $s, Response $r, array $args) use ($farmacias, $visitas, $archivos): Response {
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

                    self::verificarArchivos($visita, $usuario, $archivos);

                    $visitas->guardar($visita);

                    return Respuesta::json($r, Mapeo::visitaA($visita));
                } catch (InvalidArgumentException $error) {
                    return Respuesta::error($r, $error->getMessage(), 422);
                }
            });

            // Sube una foto (JPG o PNG) o una firma. Devuelve la clave que la visita debe referenciar.
            $api->post('/archivos', static function (Request $s, Response $r) use ($archivos, $almacen): Response {
                $usuario = self::usuarioDe($s);
                $datos = $s->getParsedBody();
                $tipo = is_array($datos) && is_string($datos['tipo'] ?? null) ? $datos['tipo'] : '';
                if (!in_array($tipo, ['foto', 'firma'], true)) {
                    return Respuesta::error($r, 'El tipo debe ser foto o firma.', 422);
                }

                $archivo = $s->getUploadedFiles()['archivo'] ?? null;
                if (!$archivo instanceof UploadedFileInterface || $archivo->getError() !== UPLOAD_ERR_OK) {
                    return Respuesta::error($r, 'Falta el archivo.', 422);
                }

                $contenido = (string) $archivo->getStream();
                if (strlen($contenido) === 0 || strlen($contenido) > AlmacenArchivos::TAMANO_MAXIMO) {
                    return Respuesta::error($r, 'El archivo debe pesar entre 1 byte y 5 MB.', 422);
                }

                $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contenido) ?: '';
                if (!isset(AlmacenArchivos::TIPOS_PERMITIDOS[$mime])) {
                    return Respuesta::error($r, 'Solo se permiten archivos JPG o PNG.', 422);
                }

                $clave = $almacen->guardar($contenido, $mime);
                $archivos->registrar($clave, $usuario['id'], $tipo, $mime, strlen($contenido));

                return Respuesta::json($r, ['clave' => $clave, 'tipo' => $tipo, 'mime' => $mime], 201);
            });

            // Devuelve el contenido de un archivo: solo a quien lo subió o a un administrador.
            $api->get('/archivos/{clave}', static function (Request $s, Response $r, array $args) use ($archivos, $almacen): Response {
                $usuario = self::usuarioDe($s);
                $registro = AlmacenArchivos::claveValida($args['clave']) ? $archivos->buscar($args['clave']) : null;
                $contenido = $registro === null ? null : $almacen->leer($args['clave']);

                $puedeLeer = $registro !== null
                    && (strtolower($registro['usuario_id']) === strtolower($usuario['id']) || $usuario['rol'] === 'administrador');
                if (!$puedeLeer || $contenido === null) {
                    return Respuesta::error($r, 'El archivo no existe.', 404);
                }

                $r->getBody()->write($contenido);

                return $r->withHeader('Content-Type', $registro['mime'])
                    ->withHeader('Cache-Control', 'private, max-age=3600')
                    ->withStatus(200);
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

    /**
     * Cada foto y firma de la visita debe ser un archivo ya subido por este usuario, del tipo correcto.
     *
     * @param array{id: string, rol: string, zona: ?string} $usuario
     */
    private static function verificarArchivos(Visit $visita, array $usuario, ArchivoRepository $archivos): void
    {
        foreach ($visita->photos as $foto) {
            if ($foto->storageKey !== null) {
                self::verificarArchivo($foto->storageKey, 'foto', $usuario, $archivos);
            }
        }

        if ($visita->signatureKey !== null) {
            self::verificarArchivo($visita->signatureKey, 'firma', $usuario, $archivos);
        }
    }

    /** @param array{id: string, rol: string, zona: ?string} $usuario */
    private static function verificarArchivo(string $clave, string $tipo, array $usuario, ArchivoRepository $archivos): void
    {
        $registro = AlmacenArchivos::claveValida($clave) ? $archivos->buscar($clave) : null;
        if ($registro === null || $registro['tipo'] !== $tipo
            || strtolower($registro['usuario_id']) !== strtolower($usuario['id'])) {
            throw new InvalidArgumentException("El archivo de $tipo no existe o no fue subido por este usuario.");
        }
    }

    private static function coincideId(string $idCuerpo, string $idRuta): void
    {
        if (strtolower($idCuerpo) !== strtolower($idRuta)) {
            throw new InvalidArgumentException('El id de la ruta no coincide con el id del cuerpo.');
        }
    }
}
