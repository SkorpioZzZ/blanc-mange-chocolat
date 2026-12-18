<?php

declare(strict_types=1);

namespace Framework\Middleware;

use Framework\Http\Request;
use Framework\Http\Response;

/**
 * En-têtes CORS (Cross-Origin Resource Sharing).
 *
 * Problème : le front (ex. http://localhost:8080) et l'API (http://localhost:8000)
 * n'ont pas la même « origine » (schéma + hôte + port). Par sécurité, le navigateur
 * empêche le JavaScript de lire la réponse d'une autre origine… sauf si l'API
 * l'autorise explicitement avec Access-Control-Allow-Origin.
 *
 * Pour une requête « non simple » (PUT, DELETE, en-tête Authorization, corps JSON),
 * le navigateur envoie d'abord une requête OPTIONS de pré-vérification (« preflight ») :
 * ce middleware y répond directement par 204, sans passer par le routeur.
 *
 * Seules les origines de la liste blanche sont autorisées : jamais « * », qui
 * permettrait à n'importe quel site d'appeler l'API depuis le navigateur d'un utilisateur.
 */
final class CorsMiddleware implements Middleware
{
    /**
     * @param list<string> $allowedOrigins ex. ['http://localhost:8080']
     * @param list<string> $allowedMethods
     * @param list<string> $allowedHeaders en-têtes que le front a le droit d'envoyer
     * @param int          $maxAge         durée (s) pendant laquelle le navigateur garde la pré-vérification en cache
     */
    public function __construct(
        private readonly array $allowedOrigins,
        private readonly array $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
        private readonly array $allowedHeaders = ['Content-Type', 'Authorization', 'If-Match'],
        private readonly int $maxAge = 600,
    ) {
    }

    public function process(Request $request, callable $next): Response
    {
        $origin = $request->header('Origin');
        $allowed = $origin !== null && in_array($origin, $this->allowedOrigins, true);

        // Pré-vérification : réponse immédiate, la chaîne s'arrête ici.
        if ($request->method === 'OPTIONS' && $request->header('Access-Control-Request-Method') !== null) {
            $response = new Response(204, '');
            if ($allowed) {
                $response = $this->withCorsHeaders($response, $origin)
                    ->withHeader('Access-Control-Allow-Methods', implode(', ', $this->allowedMethods))
                    ->withHeader('Access-Control-Allow-Headers', implode(', ', $this->allowedHeaders))
                    ->withHeader('Access-Control-Max-Age', (string) $this->maxAge);
            }

            return $response;
        }

        $response = $next($request);

        return $allowed ? $this->withCorsHeaders($response, $origin) : $response;
    }

    private function withCorsHeaders(Response $response, string $origin): Response
    {
        return $response
            ->withHeader('Access-Control-Allow-Origin', $origin)
            // Vary : la réponse dépend de l'origine, un cache ne doit pas la resservir à une autre.
            ->withHeader('Vary', 'Origin');
    }
}
