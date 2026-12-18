<?php

declare(strict_types=1);

namespace Framework;

use Framework\Container\Container;
use Framework\Error\ErrorHandler;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Middleware\Middleware;
use Framework\Middleware\Pipeline;
use Framework\Routing\Router;

/**
 * Cœur du cycle de requête (patron « Front Controller » : une seule porte d'entrée).
 *
 *   index.php → Request::fromGlobals() → Kernel::handle()
 *             → middlewares globaux (CORS, débit, corps JSON…)
 *             → Router::dispatch() → middlewares de la route → contrôleur
 *             → Response → Response::send()
 *
 * Le Kernel garantit qu'une requête produit TOUJOURS une réponse JSON,
 * même en cas d'erreur, et qu'aucun détail interne ne fuit vers le client :
 * c'est l'ErrorHandler qui transforme les exceptions en réponses.
 */
final class Kernel
{
    private readonly ErrorHandler $errors;

    /**
     * @param list<Middleware|class-string<Middleware>> $middleware middlewares globaux, dans l'ordre
     *        de passage. Un nom de classe est construit par le conteneur.
     */
    public function __construct(
        private readonly Router $router,
        bool $debug = false,
        private readonly array $middleware = [],
        private readonly ?Container $container = null,
        ?ErrorHandler $errors = null,
    ) {
        $this->errors = $errors ?? new ErrorHandler($debug);
    }

    public function handle(Request $request): Response
    {
        try {
            $middlewares = array_map(fn ($m) => $this->resolve($m), $this->middleware);
            $pipeline = new Pipeline($middlewares, $this->router->dispatch(...), $this->errors);

            return $pipeline->handle($request);
        } catch (\Throwable $e) {
            // Dernier filet : une erreur pendant la construction des middlewares eux-mêmes.
            return $this->errors->toResponse($e);
        }
    }

    private function resolve(Middleware|string $middleware): Middleware
    {
        if ($middleware instanceof Middleware) {
            return $middleware;
        }
        if ($this->container === null) {
            throw new \LogicException("Middleware « {$middleware} » donné par son nom : il faut passer un Container au Kernel");
        }

        return $this->container->get($middleware);
    }
}
