<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Slim\Factory\AppFactory;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

$app = AppFactory::create();

// Ruta base del servidor: si la API vive en /api, Slim necesita saberlo.
$app->addRoutingMiddleware();
$app->addErrorMiddleware(false, true, true);

$app->get('/api/salud', function (Request $request, Response $response): Response {
    $response->getBody()->write(json_encode([
        'estado' => 'ok',
        'version_php' => PHP_VERSION,
    ], JSON_UNESCAPED_UNICODE));

    return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
});

$app->run();
