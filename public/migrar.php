<?php

declare(strict_types=1);

// Aplica las migraciones pendientes desde el navegador, para servidores sin terminal (cPanel).
// Está desactivado mientras MIGRACION_TOKEN no esté en .env. Uso:
//   1. Pon en .env: MIGRACION_TOKEN=<cadena aleatoria de 32 o más caracteres>
//   2. Sube la API y abre esta página con un formulario POST que envíe el campo `token`.
//   3. Cuando termine, borra MIGRACION_TOKEN de .env y elimina este archivo del servidor.
// El token va en el cuerpo del formulario, no en la URL, para que no quede en los registros.

require __DIR__ . '/../vendor/autoload.php';

use App\Database\Connection;
use App\Database\Migrator;
use App\Support\Env;

Env::cargar(__DIR__ . '/../.env');

function responder(int $codigo, string $mensaje): void
{
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex');
    echo $mensaje . "\n";
    exit;
}

$esperado = Env::get('MIGRACION_TOKEN');
if (strlen($esperado) < 32) {
    responder(404, 'No encontrado.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, 'Usa un formulario POST con el campo token.');
}

$enviado = $_POST['token'] ?? '';
if (!is_string($enviado) || !hash_equals($esperado, $enviado)) {
    responder(403, 'Token no válido.');
}

try {
    $aplicadas = (new Migrator(Connection::desdeEntorno(), __DIR__ . '/../migrations'))->migrar();
    responder(200, $aplicadas === []
        ? 'Sin migraciones pendientes. Quita MIGRACION_TOKEN de .env y borra este archivo.'
        : 'Aplicadas: ' . implode(', ', $aplicadas) . '. Quita MIGRACION_TOKEN de .env y borra este archivo.');
} catch (Throwable $error) {
    // No se muestra el detalle del error: podría revelar datos de conexión o de la base.
    error_log('Migración fallida: ' . $error->getMessage());
    responder(500, 'La migración falló. Revisa el registro de errores del servidor.');
}
