<?php

declare(strict_types=1);

// Point d'entrée unique de l'API : toutes les requêtes arrivent ici
// (voir la commande « php -S … index.php » dans docker/php/Dockerfile).

use Framework\Container\Container;
use Framework\Database\Database;
use Framework\Error\ErrorHandler;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Kernel;
use Framework\Middleware\CorsMiddleware;
use Framework\Middleware\FileRateLimitStore;
use Framework\Middleware\JsonBodyMiddleware;
use Framework\Middleware\RateLimitMiddleware;
use Framework\Middleware\RateLimitStore;
use Framework\Routing\Router;

require __DIR__ . '/../../../frameworks/php/autoload.php';

$debug = getenv('APP_ENV') === 'dev';
$errors = new ErrorHandler($debug);
$errors->register(); // avertissements PHP → exceptions, erreurs fatales → JSON 500

// Services : le conteneur construit le reste par autowiring.
$container = new Container();
$container->instance(ErrorHandler::class, $errors);
$container->set(Database::class, fn () => Database::fromEnvironment());
$container->bind(RateLimitStore::class, FileRateLimitStore::class);
// 300 requêtes par minute et par IP : l'interrogation courte (1 par seconde) reste largement en dessous.
$container->set(RateLimitMiddleware::class, fn (Container $c) => new RateLimitMiddleware(
    $c->get(RateLimitStore::class),
    limit: 300,
    windowSeconds: 60,
));
$container->set(CorsMiddleware::class, fn () => new CorsMiddleware(
    array_filter(array_map('trim', explode(',', (string) getenv('CORS_ALLOWED_ORIGINS')))),
));

$router = new Router($container);

$router->group('/api', function (Router $r) use ($container): void {
    // Vérifie que l'API répond et qu'elle joint la base.
    $r->get('/health', function () use ($container): Response {
        try {
            $version = $container->get(Database::class)->fetchOne('SHOW server_version')['server_version'] ?? null;
        } catch (PDOException|RuntimeException) {
            // Ne jamais renvoyer le message brut : il peut contenir l'hôte ou l'utilisateur.
            return Response::error(503, 'DB_UNAVAILABLE', 'Base de données injoignable');
        }

        return Response::json(['status' => 'ok', 'php' => PHP_VERSION, 'postgres' => $version]);
    });
});

// Ordre des middlewares globaux : CORS d'abord, pour que même un 429 ou un 415
// porte les en-têtes CORS et reste lisible par le front.
$kernel = new Kernel($router, middleware: [
    CorsMiddleware::class,
    RateLimitMiddleware::class,
    JsonBodyMiddleware::class,
], container: $container, errors: $errors);

$kernel->handle(Request::fromGlobals())->send();
