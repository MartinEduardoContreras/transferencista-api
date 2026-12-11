<?php

declare(strict_types=1);

namespace App\Auth;

use App\Repositories\UsuarioRepository;
use DateTimeImmutable;

/// Limita los intentos fallidos de inicio de sesión en una ventana de VENTANA_MINUTOS:
/// - por correo: MAX_FALLOS_CORREO fallos bloquean ese correo, aunque la contraseña sea correcta.
/// - por IP: MAX_FALLOS_IP fallos bloquean esa IP. El umbral es más alto para no castigar a
///   varias personas detrás de la misma conexión (oficina, datos móviles compartidos).
/// Una IP vacía (sin dato del servidor) no se limita por IP.
final class LimiteLogin
{
    public const MAX_FALLOS_CORREO = 5;
    public const MAX_FALLOS_IP = 20;
    public const VENTANA_MINUTOS = 15;

    public function __construct(private readonly UsuarioRepository $usuarios)
    {
    }

    public function bloqueado(string $correo, string $ip): bool
    {
        $desde = new DateTimeImmutable('-' . self::VENTANA_MINUTOS . ' minutes');

        if ($this->usuarios->intentosFallidosDesde($correo, $desde) >= self::MAX_FALLOS_CORREO) {
            return true;
        }

        return $ip !== '' && $this->usuarios->intentosFallidosDesdeIp($ip, $desde) >= self::MAX_FALLOS_IP;
    }

    public function registrarFallo(string $correo, string $ip): void
    {
        $this->usuarios->registrarIntentoFallido($correo, $ip);
    }

    /** Limpia los fallos del correo. Los de la IP se mantienen: un acierto no borra el abuso. */
    public function registrarExito(string $correo): void
    {
        $this->usuarios->borrarIntentosFallidos($correo);
    }
}
