<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\Tokens;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use UnexpectedValueException;

/// Exige el encabezado `Authorization: Bearer <token>`. Si el token es válido, deja los
/// datos del usuario en el atributo `usuario` de la petición (id, rol y zona).
final class AutenticacionMiddleware implements MiddlewareInterface
{
    public const ATRIBUTO = 'usuario';

    public function __construct(
        private readonly Tokens $tokens,
        private readonly ResponseFactoryInterface $fabrica,
    ) {
    }

    public function process(ServerRequestInterface $solicitud, RequestHandlerInterface $siguiente): ResponseInterface
    {
        $encabezado = $solicitud->getHeaderLine('Authorization');
        if (!str_starts_with($encabezado, 'Bearer ')) {
            return $this->noAutorizado();
        }

        try {
            $usuario = $this->tokens->verificar(substr($encabezado, 7));
        } catch (UnexpectedValueException) {
            return $this->noAutorizado();
        }

        return $siguiente->handle($solicitud->withAttribute(self::ATRIBUTO, $usuario));
    }

    private function noAutorizado(): ResponseInterface
    {
        return Respuesta::error($this->fabrica->createResponse(), 'No autorizado.', 401);
    }
}
