<?php

declare(strict_types=1);

namespace App\Admin;

use Psr\Http\Message\ResponseInterface as Response;

/// Renderiza plantillas PHP simples. Toda salida se escapa con `$e`.
final class Vista
{
    public function __construct(private readonly string $directorio)
    {
    }

    /** @param array<string, mixed> $datos */
    public function render(Response $respuesta, string $plantilla, array $datos = [], int $estado = 200): Response
    {
        $datos['e'] = self::escapar(...);
        $contenido = $this->incluir($plantilla, $datos);
        $html = $this->incluir('diseno', [
            'e' => self::escapar(...),
            'titulo' => $datos['titulo'] ?? 'Administración',
            'admin' => $datos['admin'] ?? null,
            'csrf' => $datos['csrf'] ?? '',
            'contenido' => $contenido,
        ]);

        $respuesta->getBody()->write($html);

        return $respuesta
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withStatus($estado);
    }

    public static function escapar(mixed $valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string, mixed> $datos */
    private function incluir(string $nombre, array $datos): string
    {
        $archivo = $this->directorio . '/' . $nombre . '.php';

        ob_start();
        (static function (string $archivo, array $datos): void {
            extract($datos, EXTR_SKIP);
            require $archivo;
        })($archivo, $datos);

        return (string) ob_get_clean();
    }
}
