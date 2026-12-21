<?php

declare(strict_types=1);

// Point d'entrée unique de l'API : toutes les requêtes arrivent ici
// (voir la commande « php -S … index.php » dans docker/php/Dockerfile).
// Les services et les routes sont déclarés dans game/api/src/App.php.

use Framework\Error\ErrorHandler;
use Framework\Http\Request;
use Game\App;

require __DIR__ . '/../autoload.php';

$container = App::container(debug: getenv('APP_ENV') === 'dev');
// Avertissements PHP → exceptions, erreurs fatales → JSON 500.
$container->get(ErrorHandler::class)->register();

App::kernel($container)->handle(Request::fromGlobals())->send();
