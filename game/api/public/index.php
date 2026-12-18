<?php

declare(strict_types=1);

// Point d'entrée unique de l'API : toutes les requêtes arrivent ici
// (voir la commande « php -S … index.php » dans docker/php/Dockerfile).

use Framework\Database\Database;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Kernel;
use Framework\Routing\Router;

require __DIR__ . '/../../../frameworks/php/autoload.php';

$db = Database::fromEnvironment();
$router = new Router();

$router->group('/api', function (Router $r) use ($db): void {
    // Vérifie que l'API répond et qu'elle joint la base.
    $r->get('/health', function () use ($db): Response {
        try {
            $version = $db->fetchOne('SHOW server_version')['server_version'] ?? null;
        } catch (PDOException) {
            // Ne jamais renvoyer le message brut : il peut contenir l'hôte ou l'utilisateur.
            return Response::error(503, 'DB_UNAVAILABLE', 'Base de données injoignable');
        }

        return Response::json(['status' => 'ok', 'php' => PHP_VERSION, 'postgres' => $version]);
    });
});

$kernel = new Kernel($router, debug: getenv('APP_ENV') === 'dev');
$kernel->handle(Request::fromGlobals())->send();
