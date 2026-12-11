<?php

declare(strict_types=1);

namespace App\Http;

use App\Repositories\PdoPharmacyRepository;
use App\Repositories\PdoVisitRepository;
use App\Repositories\PharmacyRepository;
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
    public static function crear(PDO $pdo, string $claveApi): App
    {
        return self::montar(
            new PdoPharmacyRepository($pdo),
            new PdoVisitRepository($pdo),
            $claveApi,
        );
    }

    public static function montar(
        PharmacyRepository $farmacias,
        VisitRepository $visitas,
        string $claveApi,
    ): App {
        $app = AppFactory::create();
        $app->addBodyParsingMiddleware();
        $app->addRoutingMiddleware();
        $app->addErrorMiddleware(false, true, true);

        // Pública: sirve para comprobar que la API responde.
        $app->get('/api/salud', static function (Request $solicitud, Response $respuesta): Response {
            return Respuesta::json($respuesta, ['estado' => 'ok', 'version_php' => PHP_VERSION]);
        });

        $app->group('/api', function (RouteCollectorProxy $api) use ($farmacias, $visitas): void {
            $api->get('/farmacias', static function (Request $s, Response $r) use ($farmacias): Response {
                return Respuesta::json($r, array_map(Mapeo::farmaciaA(...), $farmacias->todas()));
            });

            $api->put('/farmacias/{id}', static function (Request $s, Response $r, array $args) use ($farmacias): Response {
                try {
                    $farmacia = Mapeo::farmaciaDesde(self::cuerpo($s));
                    self::coincideId($farmacia->id, $args['id']);
                    $farmacias->guardar($farmacia);

                    return Respuesta::json($r, Mapeo::farmaciaA($farmacia));
                } catch (InvalidArgumentException $error) {
                    return Respuesta::error($r, $error->getMessage(), 422);
                }
            });

            $api->get('/farmacias/{id}/visitas', static function (Request $s, Response $r, array $args) use ($visitas): Response {
                if (!Uuid::esValido($args['id'])) {
                    return Respuesta::error($r, 'El id no es un UUID válido.', 422);
                }

                return Respuesta::json($r, array_map(Mapeo::visitaA(...), $visitas->deFarmacia($args['id'])));
            });

            $api->get('/visitas/{id}', static function (Request $s, Response $r, array $args) use ($visitas): Response {
                if (!Uuid::esValido($args['id'])) {
                    return Respuesta::error($r, 'El id no es un UUID válido.', 422);
                }
                $visita = $visitas->buscar($args['id']);
                if ($visita === null) {
                    return Respuesta::error($r, 'La visita no existe.', 404);
                }

                return Respuesta::json($r, Mapeo::visitaA($visita));
            });

            $api->put('/visitas/{id}', static function (Request $s, Response $r, array $args) use ($farmacias, $visitas): Response {
                try {
                    $visita = Mapeo::visitaDesde(self::cuerpo($s));
                    self::coincideId($visita->id, $args['id']);
                    if ($farmacias->buscar($visita->pharmacyId) === null) {
                        throw new InvalidArgumentException('La farmacia de la visita no existe.');
                    }
                    $visitas->guardar($visita);

                    return Respuesta::json($r, Mapeo::visitaA($visita));
                } catch (InvalidArgumentException $error) {
                    return Respuesta::error($r, $error->getMessage(), 422);
                }
            });
        })->add(new ClaveApiMiddleware($claveApi, $app->getResponseFactory()));

        return $app;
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
