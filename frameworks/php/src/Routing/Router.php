<?php

declare(strict_types=1);

namespace Framework\Routing;

use Framework\Container\Container;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Middleware\Middleware;
use Framework\Middleware\Pipeline;

/**
 * Routeur : associe chaque requête (méthode + chemin) à la fonction qui la traite.
 *
 * Il ne connaît rien de l'application : elle déclare ses routes, le routeur
 * se contente de trouver la bonne et de gérer les cas 404 et 405.
 *
 *   $router->get('/articles/{id:int}', fn (Request $r) => Response::json([...]));
 *   $router->post('/articles', [ArticleController::class, 'create'])->middleware(AuthMiddleware::class);
 *   $router->group('/api', function (Router $r) { ... }, middleware: [AuthMiddleware::class]);
 *
 * Avec un Container, un contrôleur [Classe::class, 'méthode'] et un middleware donné
 * par son nom de classe sont construits à la demande, avec leurs dépendances.
 */
final class Router
{
    /** @var list<Route> */
    private array $routes = [];

    /** Préfixe en cours, utilisé pendant un appel à group(). */
    private string $prefix = '';

    /** @var list<Middleware|class-string> middlewares des groupes en cours */
    private array $groupMiddleware = [];

    public function __construct(private readonly ?Container $container = null)
    {
    }

    public function get(string $pattern, callable|array $handler): Route
    {
        return $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable|array $handler): Route
    {
        return $this->add('POST', $pattern, $handler);
    }

    public function put(string $pattern, callable|array $handler): Route
    {
        return $this->add('PUT', $pattern, $handler);
    }

    public function patch(string $pattern, callable|array $handler): Route
    {
        return $this->add('PATCH', $pattern, $handler);
    }

    public function delete(string $pattern, callable|array $handler): Route
    {
        return $this->add('DELETE', $pattern, $handler);
    }

    public function add(string $method, string $pattern, callable|array $handler): Route
    {
        $route = new Route(strtoupper($method), $this->prefix . $pattern, $handler);
        // La route hérite des middlewares des groupes qui l'entourent.
        $route->middleware(...$this->groupMiddleware);
        $this->routes[] = $route;

        return $route;
    }

    /**
     * Déclare plusieurs routes sous un même préfixe (ex. /api), avec éventuellement
     * des middlewares communs. Les groupes peuvent s'imbriquer : /api puis /articles
     * donne /api/articles, et les middlewares s'additionnent.
     *
     * @param callable(Router): void          $define
     * @param list<Middleware|class-string>   $middleware
     */
    public function group(string $prefix, callable $define, array $middleware = []): void
    {
        $previousPrefix = $this->prefix;
        $previousMiddleware = $this->groupMiddleware;
        $this->prefix = $previousPrefix . $prefix;
        $this->groupMiddleware = [...$previousMiddleware, ...$middleware];

        try {
            $define($this);
        } finally {
            // finally : l'état est restauré même si $define lance une exception.
            $this->prefix = $previousPrefix;
            $this->groupMiddleware = $previousMiddleware;
        }
    }

    /** @return list<Route> toutes les routes déclarées (utile pour une commande « lister les routes »). */
    public function routes(): array
    {
        return $this->routes;
    }

    /**
     * Trouve la route et l'exécute (avec ses middlewares).
     *
     * - aucune route pour ce chemin            → 404 Not Found
     * - le chemin existe, mais pas la méthode   → 405 Method Not Allowed + en-tête Allow
     *
     * @throws HttpException
     */
    public function dispatch(Request $request): Response
    {
        $allowed = [];

        foreach ($this->routes as $route) {
            $params = $route->match($request->path);
            if ($params === null) {
                continue;
            }

            if ($route->method !== $request->method) {
                // Le chemin est connu : on retient la méthode pour un éventuel 405.
                $allowed[] = $route->method;
                continue;
            }

            return $this->run($route, $request->withParams($params));
        }

        if ($allowed !== []) {
            $allowed = array_values(array_unique($allowed));
            throw new HttpException(405, 'METHOD_NOT_ALLOWED', 'Méthode non autorisée pour cette adresse', [
                'allowed' => $allowed,
            ]);
        }

        throw new HttpException(404, 'NOT_FOUND', 'Adresse inconnue');
    }

    private function run(Route $route, Request $request): Response
    {
        $handler = $this->resolveHandler($route->handler);
        $middlewares = array_map(fn ($m) => $this->resolveMiddleware($m), $route->middlewares());

        $core = static function (Request $r) use ($handler, $route): Response {
            $response = $handler($r);
            if (!$response instanceof Response) {
                throw new \LogicException("La route {$route->method} {$route->pattern} doit renvoyer une Response");
            }

            return $response;
        };

        // Pas d'ErrorHandler ici : les exceptions remontent jusqu'au Kernel, qui s'en charge.
        return (new Pipeline($middlewares, $core))->handle($request);
    }

    /** [Classe::class, 'méthode'] → l'objet est construit par le conteneur. */
    private function resolveHandler(callable|array $handler): callable
    {
        if (is_array($handler) && is_string($handler[0] ?? null)) {
            [$class, $method] = $handler;
            $object = $this->container?->get($class)
                ?? throw new \LogicException("Contrôleur {$class} : il faut passer un Container au Router");

            return [$object, $method];
        }

        return $handler;
    }

    private function resolveMiddleware(Middleware|string $middleware): Middleware
    {
        if ($middleware instanceof Middleware) {
            return $middleware;
        }

        return $this->container?->get($middleware)
            ?? throw new \LogicException("Middleware {$middleware} : il faut passer un Container au Router");
    }
}
