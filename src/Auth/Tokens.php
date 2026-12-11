<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\Usuario;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use InvalidArgumentException;
use stdClass;
use UnexpectedValueException;

/// Emite y verifica tokens JWT (HS256). El secreto viene de JWT_SECRETO en el .env.
final class Tokens
{
    private const ALGORITMO = 'HS256';
    private const DURACION_SEGUNDOS = 43200; // 12 horas

    public function __construct(private readonly string $secreto)
    {
        if (strlen($secreto) < 32) {
            throw new InvalidArgumentException('JWT_SECRETO debe tener al menos 32 caracteres.');
        }
    }

    public function emitir(Usuario $usuario): string
    {
        $ahora = time();

        return JWT::encode([
            'sub' => $usuario->id,
            'rol' => $usuario->rol,
            'zona' => $usuario->zona,
            'ver' => $usuario->sesionVersion,
            'iat' => $ahora,
            'exp' => $ahora + self::DURACION_SEGUNDOS,
        ], $this->secreto, self::ALGORITMO);
    }

    public function duracionSegundos(): int
    {
        return self::DURACION_SEGUNDOS;
    }

    /**
     * @return array{id: string, rol: string, zona: ?string, version: int}
     * @throws UnexpectedValueException si el token no es válido o ya venció
     */
    public function verificar(string $token): array
    {
        /** @var stdClass $datos */
        $datos = JWT::decode($token, new Key($this->secreto, self::ALGORITMO));

        if (!isset($datos->sub, $datos->rol, $datos->ver) || !is_string($datos->sub) || !is_string($datos->rol) || !is_int($datos->ver)) {
            throw new UnexpectedValueException('El token no tiene los datos del usuario.');
        }

        return [
            'id' => $datos->sub,
            'rol' => $datos->rol,
            'zona' => isset($datos->zona) && is_string($datos->zona) ? $datos->zona : null,
            'version' => $datos->ver,
        ];
    }
}
