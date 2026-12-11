<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/// Protección temporal de las rutas: exige el encabezado `X-Api-Key` con la clave del .env.
/// Se reemplazará por autenticación con usuarios y roles en el siguiente paso de la fase 4.
final class ClaveApiMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly string $claveEsperada,
        private readonly ResponseFactoryInterface $fabrica,
    ) {
    }

    public function process(ServerRequestInterface $solicitud, RequestHandlerInterface $siguiente): ResponseInterface
    {
        $claveEnviada = $solicitud->getHeaderLine('X-Api-Key');

        if ($this->claveEsperada === '' || !hash_equals($this->claveEsperada, $claveEnviada)) {
            return Respuesta::error($this->fabrica->createResponse(), 'No autorizado.', 401);
        }

        return $siguiente->handle($solicitud);
    }
}
