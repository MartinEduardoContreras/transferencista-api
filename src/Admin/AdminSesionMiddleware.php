<?php

declare(strict_types=1);

namespace App\Admin;

use App\Auth\Tokens;
use App\Repositories\UsuarioRepository;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use UnexpectedValueException;

/// Protege el panel: exige una sesión de administrador activa y, en los formularios (POST),
/// un token CSRF válido. Deja en la petición los atributos `admin` (Usuario) y `csrf`.
///
/// La sesión es el token JWT en la cookie `admin_sesion`. El estado del usuario se revisa
/// en cada petición, así que desactivar a alguien le quita el acceso de inmediato.
final class AdminSesionMiddleware implements MiddlewareInterface
{
    public const ATRIBUTO_ADMIN = 'admin';
    public const ATRIBUTO_CSRF = 'csrf';

    public function __construct(
        private readonly Tokens $tokens,
        private readonly UsuarioRepository $usuarios,
        private readonly ResponseFactoryInterface $fabrica,
    ) {
    }

    public function process(ServerRequestInterface $solicitud, RequestHandlerInterface $siguiente): ResponseInterface
    {
        $cookie = $solicitud->getCookieParams()[Panel::COOKIE] ?? '';
        if (!is_string($cookie) || $cookie === '') {
            return $this->redirigirALogin();
        }

        try {
            $datos = $this->tokens->verificar($cookie);
        } catch (UnexpectedValueException) {
            return $this->redirigirALogin();
        }

        $usuario = $this->usuarios->buscar($datos['id']);
        if ($usuario === null || !$usuario->activo || $usuario->rol !== 'administrador'
            || $usuario->sesionVersion !== $datos['version']) {
            return $this->redirigirALogin();
        }

        $csrf = Panel::tokenCsrf($cookie);
        if ($solicitud->getMethod() === 'POST') {
            $enviado = $solicitud->getParsedBody()['csrf'] ?? '';
            if (!is_string($enviado) || !hash_equals($csrf, $enviado)) {
                return $this->fabrica->createResponse(403)->withBody(
                    (new \Slim\Psr7\Factory\StreamFactory())->createStream('Formulario no válido. Recarga la página e inténtalo de nuevo.')
                );
            }
        }

        $solicitud = $solicitud
            ->withAttribute(self::ATRIBUTO_ADMIN, $usuario)
            ->withAttribute(self::ATRIBUTO_CSRF, $csrf);

        return $siguiente->handle($solicitud);
    }

    private function redirigirALogin(): ResponseInterface
    {
        return $this->fabrica->createResponse(303)->withHeader('Location', '/admin/login');
    }
}
