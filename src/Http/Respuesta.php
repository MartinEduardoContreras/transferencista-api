<?php

declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ResponseInterface;

/// Respuestas JSON con el mismo formato para éxitos y errores.
final class Respuesta
{
    public static function json(ResponseInterface $respuesta, mixed $datos, int $estado = 200): ResponseInterface
    {
        $respuesta->getBody()->write(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $respuesta
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($estado);
    }

    public static function error(ResponseInterface $respuesta, string $mensaje, int $estado): ResponseInterface
    {
        return self::json($respuesta, ['error' => $mensaje], $estado);
    }
}
