<?php

declare(strict_types=1);

namespace App\Admin;

use App\Auth\LimiteLogin;
use App\Auth\Tokens;
use App\Http\Mapeo;
use App\Models\Usuario;
use App\Repositories\PharmacyRepository;
use App\Repositories\UsuarioRepository;
use App\Support\Uuid;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;

/// Panel de administración en PHP y HTML, para gestionar usuarios y farmacias.
/// Solo entra el rol `administrador`. Las rutas de gestión van detrás de AdminSesionMiddleware.
final class Panel
{
    public const COOKIE = 'admin_sesion';

    /// Token CSRF derivado de la cookie de sesión: un sitio ajeno no puede leer la cookie
    /// (HttpOnly) y por lo tanto no puede construir un formulario válido.
    public static function tokenCsrf(string $sesion): string
    {
        return hash('sha256', 'csrf|' . $sesion);
    }

    public static function registrar(
        App $app,
        PharmacyRepository $farmacias,
        UsuarioRepository $usuarios,
        Tokens $tokens,
    ): void {
        $vista = new Vista(__DIR__ . '/plantillas');
        $proteger = new AdminSesionMiddleware($tokens, $usuarios, $app->getResponseFactory());

        // ---------- Pública: inicio de sesión ----------

        $app->get('/admin/login', static function (Request $s, Response $r) use ($vista): Response {
            return $vista->render($r, 'login', ['titulo' => 'Entrar', 'error' => null]);
        });

        $limite = new LimiteLogin($usuarios);

        $app->post('/admin/login', static function (Request $s, Response $r) use ($vista, $usuarios, $tokens, $limite): Response {
            $datos = (array) $s->getParsedBody();
            $correo = is_string($datos['email'] ?? null) ? $datos['email'] : '';
            $clave = is_string($datos['password'] ?? null) ? $datos['password'] : '';

            $ip = (string) ($s->getServerParams()['REMOTE_ADDR'] ?? '');
            if ($limite->bloqueado($correo, $ip)) {
                return $vista->render($r, 'login', [
                    'titulo' => 'Entrar',
                    'error' => 'Demasiados intentos fallidos. Espera unos minutos e inténtalo de nuevo.',
                ], 429);
            }

            $usuario = $usuarios->buscarPorEmail($correo);
            if ($usuario === null || !$usuario->activo || $usuario->rol !== 'administrador'
                || !password_verify($clave, $usuario->passwordHash)) {
                $limite->registrarFallo($correo, $ip);

                return $vista->render($r, 'login', [
                    'titulo' => 'Entrar',
                    'error' => 'Correo o contraseña incorrectos, o la cuenta no es de administrador.',
                ], 401);
            }

            $limite->registrarExito($correo);

            return $r->withHeader('Set-Cookie', self::cookie($tokens->emitir($usuario), $tokens->duracionSegundos(), $s))
                ->withHeader('Location', '/admin')
                ->withStatus(303);
        });

        // ---------- Protegidas ----------

        // Invalida todos los tokens del administrador (también los de la app), no solo la cookie.
        $app->post('/admin/salir', static function (Request $s, Response $r) use ($usuarios): Response {
            $admin = $s->getAttribute(AdminSesionMiddleware::ATRIBUTO_ADMIN);
            $usuarios->invalidarSesiones($admin->id);

            return $r->withHeader('Set-Cookie', self::cookie('', 0, $s))
                ->withHeader('Location', '/admin/login')
                ->withStatus(303);
        })->add($proteger);

        $app->get('/admin', static function (Request $s, Response $r) use ($vista, $farmacias, $usuarios): Response {
            $activos = array_filter($usuarios->todos(), static fn (Usuario $u): bool => $u->activo);

            return $vista->render($r, 'inicio', self::base($s, [
                'titulo' => 'Inicio',
                'farmacias' => count($farmacias->todas()),
                'usuarios_activos' => count($activos),
            ]));
        })->add($proteger);

        $app->get('/admin/usuarios', static function (Request $s, Response $r) use ($vista, $usuarios): Response {
            return $vista->render($r, 'usuarios', self::base($s, [
                'titulo' => 'Usuarios',
                'usuarios' => $usuarios->todos(),
                'roles' => Usuario::ROLES,
                'generada' => null,
                'error' => null,
                'valores' => [],
            ]));
        })->add($proteger);

        $app->post('/admin/usuarios', static function (Request $s, Response $r) use ($vista, $usuarios): Response {
            $datos = (array) $s->getParsedBody();
            $valores = [
                'email' => self::campo($datos, 'email'),
                'nombre' => self::campo($datos, 'nombre'),
                'rol' => self::campo($datos, 'rol'),
                'zona' => self::campo($datos, 'zona'),
            ];

            $error = self::errorUsuario($valores, $usuarios);
            if ($error !== null) {
                return $vista->render($r, 'usuarios', self::base($s, [
                    'titulo' => 'Usuarios',
                    'usuarios' => $usuarios->todos(),
                    'roles' => Usuario::ROLES,
                    'generada' => null,
                    'error' => $error,
                    'valores' => $valores,
                ]), 422);
            }

            $contrasena = self::contrasenaAleatoria();
            $usuario = new Usuario(
                id: Uuid::nuevo(),
                email: $valores['email'],
                nombre: $valores['nombre'],
                passwordHash: password_hash($contrasena, PASSWORD_BCRYPT),
                rol: $valores['rol'],
                zona: $valores['rol'] === 'administrador' ? null : $valores['zona'],
                activo: true,
            );
            $usuarios->guardar($usuario);

            return $vista->render($r, 'usuarios', self::base($s, [
                'titulo' => 'Usuarios',
                'usuarios' => $usuarios->todos(),
                'roles' => Usuario::ROLES,
                'generada' => ['correo' => $usuario->email, 'contrasena' => $contrasena],
                'error' => null,
                'valores' => [],
            ]));
        })->add($proteger);

        $app->post('/admin/usuarios/{id}/activo', static function (Request $s, Response $r, array $args) use ($vista, $usuarios): Response {
            $admin = $s->getAttribute(AdminSesionMiddleware::ATRIBUTO_ADMIN);
            $objetivo = Uuid::esValido($args['id']) ? $usuarios->buscar($args['id']) : null;
            if ($objetivo === null) {
                return $vista->render($r, 'error', self::base($s, ['titulo' => 'No encontrado', 'mensaje' => 'El usuario no existe.']), 404);
            }

            $activo = (((array) $s->getParsedBody())['activo'] ?? '') === '1';
            if ($objetivo->id === $admin->id && !$activo) {
                return $vista->render($r, 'error', self::base($s, [
                    'titulo' => 'No permitido',
                    'mensaje' => 'No puedes desactivar tu propia cuenta.',
                ]), 422);
            }

            $usuarios->guardar(new Usuario(
                $objetivo->id, $objetivo->email, $objetivo->nombre, $objetivo->passwordHash,
                $objetivo->rol, $objetivo->zona, $activo,
            ));

            return $r->withHeader('Location', '/admin/usuarios')->withStatus(303);
        })->add($proteger);

        $app->get('/admin/farmacias', static function (Request $s, Response $r) use ($vista, $farmacias): Response {
            return $vista->render($r, 'farmacias', self::base($s, [
                'titulo' => 'Farmacias',
                'farmacias' => $farmacias->todas(),
            ]));
        })->add($proteger);

        $app->get('/admin/farmacias/nueva', static function (Request $s, Response $r) use ($vista): Response {
            return $vista->render($r, 'farmacia', self::base($s, [
                'titulo' => 'Nueva farmacia',
                'error' => null,
                'valores' => ['id' => Uuid::nuevo(), 'priority' => '1'],
            ]));
        })->add($proteger);

        $app->get('/admin/farmacias/{id}', static function (Request $s, Response $r, array $args) use ($vista, $farmacias): Response {
            $farmacia = Uuid::esValido($args['id']) ? $farmacias->buscar($args['id']) : null;
            if ($farmacia === null) {
                return $vista->render($r, 'error', self::base($s, ['titulo' => 'No encontrado', 'mensaje' => 'La farmacia no existe.']), 404);
            }

            return $vista->render($r, 'farmacia', self::base($s, [
                'titulo' => 'Editar farmacia',
                'error' => null,
                'valores' => (array) Mapeo::farmaciaA($farmacia),
            ]));
        })->add($proteger);

        $app->post('/admin/farmacias', static function (Request $s, Response $r) use ($vista, $farmacias): Response {
            $datos = (array) $s->getParsedBody();
            $prioridad = filter_var($datos['priority'] ?? '', FILTER_VALIDATE_INT);
            $valores = [
                'id' => self::campo($datos, 'id') ?: Uuid::nuevo(),
                'name' => self::campo($datos, 'name'),
                'chain' => self::campo($datos, 'chain'),
                'zone' => self::campo($datos, 'zone'),
                'address' => self::campo($datos, 'address'),
                'manager' => self::campo($datos, 'manager'),
                'priority' => $prioridad === false ? self::campo($datos, 'priority') : (string) $prioridad,
            ];

            try {
                $farmacia = Mapeo::farmaciaDesde([
                    ...$valores,
                    'priority' => $prioridad === false ? -1 : $prioridad,
                ]);
            } catch (InvalidArgumentException $error) {
                return $vista->render($r, 'farmacia', self::base($s, [
                    'titulo' => $valores['id'] === '' ? 'Nueva farmacia' : 'Editar farmacia',
                    'error' => $error->getMessage(),
                    'valores' => $valores,
                ]), 422);
            }

            $farmacias->guardar($farmacia);

            return $r->withHeader('Location', '/admin/farmacias')->withStatus(303);
        })->add($proteger);
    }

    /**
     * Datos comunes de cada página: quién está logueado y el token CSRF de sus formularios.
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private static function base(Request $s, array $datos): array
    {
        return $datos + [
            'admin' => $s->getAttribute(AdminSesionMiddleware::ATRIBUTO_ADMIN),
            'csrf' => $s->getAttribute(AdminSesionMiddleware::ATRIBUTO_CSRF) ?? '',
        ];
    }

    /** @param array<string, mixed> $datos */
    private static function campo(array $datos, string $clave): string
    {
        $valor = $datos[$clave] ?? '';

        return is_string($valor) ? trim($valor) : '';
    }

    /** @param array<string, string> $valores */
    private static function errorUsuario(array $valores, UsuarioRepository $usuarios): ?string
    {
        if (filter_var($valores['email'], FILTER_VALIDATE_EMAIL) === false) {
            return 'El correo no es válido.';
        }
        if ($valores['nombre'] === '' || mb_strlen($valores['nombre']) > 120) {
            return 'El nombre es obligatorio y no puede tener más de 120 caracteres.';
        }
        if (!in_array($valores['rol'], Usuario::ROLES, true)) {
            return 'Elige un rol válido.';
        }
        if ($valores['rol'] !== 'administrador' && $valores['zona'] === '') {
            return 'La zona es obligatoria para transferencistas y supervisores.';
        }
        if ($usuarios->buscarPorEmail($valores['email']) !== null) {
            return 'Ya existe un usuario con ese correo.';
        }

        return null;
    }

    private static function contrasenaAleatoria(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
    }

    private static function cookie(string $valor, int $segundos, Request $s): string
    {
        $partes = [
            self::COOKIE . '=' . $valor,
            'Path=/admin',
            'Max-Age=' . $segundos,
            'HttpOnly',
            'SameSite=Strict',
        ];
        if ($s->getUri()->getScheme() === 'https') {
            $partes[] = 'Secure';
        }

        return implode('; ', $partes);
    }
}
