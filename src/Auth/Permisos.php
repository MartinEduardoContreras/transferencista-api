<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\Pharmacy;
use App\Models\Visit;

/// Reglas de acceso por rol y zona. Todas las rutas consultan aquí antes de leer o escribir.
///
/// - administrador: ve y edita todo.
/// - supervisor: ve farmacias y visitas de su zona. No edita visitas.
/// - transferencista: ve y edita farmacias de su zona; ve y edita solo sus visitas.
///
/// Las visitas sin dueño (anteriores a la migración 0003) solo las ve el administrador.
/// Un usuario sin zona no ve farmacias ni visitas de zona.
final class Permisos
{
    /** @param array{id: string, rol: string, zona: ?string} $usuario */
    public static function puedeVerFarmacia(array $usuario, Pharmacy $farmacia): bool
    {
        return $usuario['rol'] === 'administrador' || self::enMiZona($usuario, $farmacia->zone);
    }

    /** @param array{id: string, rol: string, zona: ?string} $usuario */
    public static function puedeEditarFarmacia(array $usuario, Pharmacy $farmacia): bool
    {
        return $usuario['rol'] === 'administrador'
            || ($usuario['rol'] === 'transferencista' && self::enMiZona($usuario, $farmacia->zone));
    }

    /**
     * @param array{id: string, rol: string, zona: ?string} $usuario
     * @param Pharmacy|null $farmaciaDeLaVisita farmacia de la visita, o null si no existe
     */
    public static function puedeVerVisita(array $usuario, Visit $visita, ?Pharmacy $farmaciaDeLaVisita): bool
    {
        return match ($usuario['rol']) {
            'administrador' => true,
            'supervisor' => $farmaciaDeLaVisita !== null && self::enMiZona($usuario, $farmaciaDeLaVisita->zone),
            'transferencista' => $visita->userId === $usuario['id'],
            default => false,
        };
    }

    /**
     * Permiso para guardar una visita.
     *
     * @param array{id: string, rol: string, zona: ?string} $usuario
     * @param Visit|null $existente visita actual en la base, o null si se crea
     * @param Pharmacy $farmacia farmacia a la que pertenecerá la visita al guardarla
     */
    public static function puedeEditarVisita(array $usuario, ?Visit $existente, Pharmacy $farmacia): bool
    {
        if ($usuario['rol'] === 'administrador') {
            return true;
        }
        if ($usuario['rol'] !== 'transferencista' || !self::enMiZona($usuario, $farmacia->zone)) {
            return false;
        }

        // Una visita existente solo la modifica su dueño; una nueva se registra a nombre de quien la crea.
        return $existente === null || $existente->userId === $usuario['id'];
    }

    /** @param array{id: string, rol: string, zona: ?string} $usuario */
    private static function enMiZona(array $usuario, string $zona): bool
    {
        return $usuario['zona'] !== null && $usuario['zona'] === $zona;
    }
}
