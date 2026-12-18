<?php

declare(strict_types=1);

namespace Framework\Middleware;

use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;

/**
 * Limitation du débit : au plus $limit requêtes par fenêtre de $windowSeconds,
 * par client. Au-delà : 429 Too Many Requests avec l'en-tête Retry-After.
 *
 * Algorithme « fenêtre fixe » : simple à expliquer et à tester. Sa limite connue :
 * un client peut envoyer jusqu'à 2 × $limit requêtes à cheval sur deux fenêtres.
 * Une fenêtre glissante corrigerait cela, au prix d'un stockage plus lourd.
 *
 * Le client est identifié par son IP, ou par l'utilisateur authentifié si un
 * middleware d'authentification est passé avant (voir $keyAttribute).
 */
final class RateLimitMiddleware implements Middleware
{
    /** @var callable(): int */
    private $clock;

    /**
     * @param string       $name         nom de la règle (ex. « connexion »), pour avoir des compteurs séparés
     * @param string|null  $keyAttribute attribut de requête à utiliser comme clé à la place de l'IP
     * @param (callable(): int)|null $clock heure courante (remplaçable dans les tests)
     */
    public function __construct(
        private readonly RateLimitStore $store,
        private readonly int $limit = 60,
        private readonly int $windowSeconds = 60,
        private readonly string $name = 'global',
        private readonly ?string $keyAttribute = null,
        ?callable $clock = null,
    ) {
        $this->clock = $clock ?? time(...);
    }

    public function process(Request $request, callable $next): Response
    {
        $client = $this->keyAttribute !== null ? $request->attribute($this->keyAttribute) : null;
        $key = $this->name . '|' . ($client !== null ? 'id:' . $client : 'ip:' . $request->ip);

        $now = ($this->clock)();
        $hit = $this->store->hit($key, $this->windowSeconds, $now);

        if ($hit['count'] > $this->limit) {
            throw new HttpException(429, 'TOO_MANY_REQUESTS', 'Trop de requêtes, réessayez plus tard', [
                'retry_after' => max(1, $hit['reset_at'] - $now),
            ]);
        }

        return $next($request)
            ->withHeader('X-RateLimit-Limit', (string) $this->limit)
            ->withHeader('X-RateLimit-Remaining', (string) ($this->limit - $hit['count']));
    }
}
