<?php

declare(strict_types=1);

namespace Framework\Routing;

use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;

/**
 * Routeur : associe chaque requête (méthode + chemin) à la fonction qui la traite.
 *
 * Il ne connaît rien du jeu : l'application déclare ses routes, le routeur
 * se contente de trouver la bonne et de gérer les cas 404 et 405.
 *
 *   $router->get('/rooms/{id:int}', fn (Request $r) => Response::json([...]));
 *   $router->group('/api', function (Router $r) { $r->post('/rooms', ...); });
 */
final class Router
{
    /** @var list<Route> */
    private array $routes = [];

    /** Préfixe en cours, utilisé pendant un appel à group(). */
    private string $prefix = '';

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function put(string $pattern, callable $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    public function patch(string $pattern, callable $handler): void
    {
        $this->add('PATCH', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    public function add(string $method, string $pattern, callable $handler): void
    {
        $this->routes[] = new Route(strtoupper($method), $this->prefix . $pattern, $handler);
    }

    /**
     * Déclare plusieurs routes sous un même préfixe (ex. /api).
     * Les groupes peuvent s'imbriquer : /api puis /rooms donne /api/rooms.
     *
     * @param callable(Router): void $define
     */
    public function group(string $prefix, callable $define): void
    {
        $previous = $this->prefix;
        $this->prefix = $previous . $prefix;

        try {
            $define($this);
        } finally {
            // finally : le préfixe est restauré même si $define lance une exception.
            $this->prefix = $previous;
        }
    }

    /**
     * Trouve la route et l'exécute.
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

            $response = ($route->handler)($request->withParams($params));
            if (!$response instanceof Response) {
                throw new \LogicException("La route {$route->method} {$route->pattern} doit renvoyer une Response");
            }

            return $response;
        }

        if ($allowed !== []) {
            $allowed = array_values(array_unique($allowed));
            throw new HttpException(405, 'METHOD_NOT_ALLOWED', 'Méthode non autorisée pour cette adresse', [
                'allowed' => $allowed,
            ]);
        }

        throw new HttpException(404, 'NOT_FOUND', 'Adresse inconnue');
    }
}
