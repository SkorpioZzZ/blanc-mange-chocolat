<?php

declare(strict_types=1);

namespace Framework\Middleware;

use Framework\Http\Request;
use Framework\Http\Response;

/**
 * Un middleware est une étape traversée par la requête avant le contrôleur,
 * puis par la réponse au retour (patron « Chaîne de responsabilité »).
 *
 *   requête → [CORS] → [débit] → [corps JSON] → [auth] → contrôleur
 *   réponse ← [CORS] ← [débit] ← [corps JSON] ← [auth] ←
 *
 * Chaque middleware peut :
 * - laisser passer : return $next($request);
 * - enrichir la requête : return $next($request->withAttribute('x', …));
 * - arrêter la chaîne : return Response::error(…) ou throw new HttpException(…);
 * - modifier la réponse au retour : return $next($request)->withHeader(…);
 *
 * Interface inspirée de la norme PSR-15, simplifiée (pas de dépendance externe).
 */
interface Middleware
{
    /**
     * @param callable(Request): Response $next la suite de la chaîne
     */
    public function process(Request $request, callable $next): Response;
}
