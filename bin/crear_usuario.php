<?php

declare(strict_types=1);

// Crea un usuario en la base configurada en .env.
// Uso: php bin/crear_usuario.php <correo> <nombre> <rol> [zona]
// Roles: transferencista, supervisor, administrador.
// Si no defines la variable de entorno PASSWORD, se genera una contraseña aleatoria
// y se muestra una sola vez.

require __DIR__ . '/../vendor/autoload.php';

use App\Database\Connection;
use App\Database\Migrator;
use App\Models\Usuario;
use App\Repositories\PdoUsuarioRepository;
use App\Support\Env;
use App\Support\Uuid;

Env::cargar(__DIR__ . '/../.env');

[, $correo, $nombre, $rol] = array_pad($argv, 5, null);
$zona = $argv[5] ?? null;

if ($correo === null || $nombre === null || $rol === null) {
    fwrite(STDERR, "Uso: php bin/crear_usuario.php <correo> <nombre> <rol> [zona]\n");
    exit(1);
}
if (!in_array($rol, Usuario::ROLES, true)) {
    fwrite(STDERR, 'Rol no válido. Usa: ' . implode(', ', Usuario::ROLES) . "\n");
    exit(1);
}
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "El correo no es válido.\n");
    exit(1);
}

$pdo = Connection::desdeEntorno();
(new Migrator($pdo, __DIR__ . '/../migrations'))->migrar();

$contrasena = Env::get('PASSWORD');
$generada = $contrasena === '';
if ($generada) {
    $contrasena = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
}
if (strlen($contrasena) < 10) {
    fwrite(STDERR, "La contraseña debe tener al menos 10 caracteres.\n");
    exit(1);
}

$usuario = new Usuario(
    id: Uuid::nuevo(),
    email: $correo,
    nombre: $nombre,
    passwordHash: password_hash($contrasena, PASSWORD_BCRYPT),
    rol: $rol,
    zona: $zona,
    activo: true,
);
(new PdoUsuarioRepository($pdo))->guardar($usuario);

echo "Usuario creado: $correo ($rol)\n";
if ($generada) {
    echo "Contraseña generada (guárdala ahora, no se vuelve a mostrar): $contrasena\n";
}
