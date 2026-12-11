<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\Tokens;
use App\Repositories\UsuarioRepository;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use UnexpectedValueException;

/// Exige el encabezado `Authorization: Bearer <token>`. El token debe ser válido, el usuario
/// debe seguir activo y la versión de sesión debe coincidir (si no, el token fue revocado).
/// Deja en el atributo `usuario` el id, rol y zona actuales de la base de datos.
final class AutenticacionMiddleware implements MiddlewareInterface
{
    public const ATRIBUTO = 'usuario';

    public function __construct(
        private readonly Tokens $tokens,
        private readonly UsuarioRepository $usuarios,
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
            $datos = $this->tokens->verificar(substr($encabezado, 7));
        } catch (UnexpectedValueException) {
            return $this->noAutorizado();
        }

        $usuario = $this->usuarios->buscar($datos['id']);
        if ($usuario === null || !$usuario->activo || $usuario->sesionVersion !== $datos['version']) {
            return $this->noAutorizado();
        }

        $actual = ['id' => $usuario->id, 'rol' => $usuario->rol, 'zona' => $usuario->zona];

        return $siguiente->handle($solicitud->withAttribute(self::ATRIBUTO, $actual));
    }

    private function noAutorizado(): ResponseInterface
    {
        return Respuesta::error($this->fabrica->createResponse(), 'No autorizado.', 401);
    }
}
