<?php

declare(strict_types=1);

namespace Framework\Auth;

use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Middleware\Middleware;

/**
 * Protège une route ou un groupe de routes : sans jeton valide, 401.
 *
 * Avec un jeton valide, l'identifiant de l'utilisateur est ajouté à la requête :
 *   $userId = $request->attribute(AuthMiddleware::USER_ID);
 * Le contrôleur n'a donc jamais à relire l'en-tête ni à interroger les jetons.
 *
 * Pourquoi pas de protection CSRF ? Une attaque CSRF repose sur le fait que le
 * navigateur envoie AUTOMATIQUEMENT les cookies vers le site visé. Ici le jeton
 * voyage dans l'en-tête Authorization, que le navigateur n'ajoute jamais tout seul :
 * un site malveillant ne peut pas le joindre à sa requête. La contrepartie : le
 * jeton est lisible par le JavaScript du front, d'où l'importance d'empêcher toute
 * faille XSS (échappement systématique, pas d'innerHTML).
 */
final class AuthMiddleware implements Middleware
{
    public const USER_ID = 'auth.user_id';
    public const TOKEN = 'auth.token';

    public function __construct(private readonly TokenService $tokens)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        $header = $request->header('Authorization') ?? '';
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $m) !== 1) {
            throw new HttpException(401, 'UNAUTHENTICATED', 'Authentification requise');
        }

        $userId = $this->tokens->resolve($m[1]);
        if ($userId === null) {
            // Même code pour un jeton inconnu, expiré ou révoqué : le front se contente
            // de renvoyer vers la page de connexion.
            throw new HttpException(401, 'UNAUTHENTICATED', 'Session expirée ou invalide');
        }

        return $next($request
            ->withAttribute(self::USER_ID, $userId)
            ->withAttribute(self::TOKEN, $m[1]));
    }
}
