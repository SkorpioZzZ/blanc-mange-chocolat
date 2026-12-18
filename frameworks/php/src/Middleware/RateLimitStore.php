<?php

declare(strict_types=1);

namespace Framework\Middleware;

/**
 * Stockage des compteurs de la limitation du débit.
 *
 * Interface séparée (patron « Strategy ») : on peut passer d'un stockage en fichiers
 * à un stockage en base ou en mémoire partagée sans toucher au middleware.
 */
interface RateLimitStore
{
    /**
     * Ajoute une requête au compteur de $key pour la fenêtre en cours.
     *
     * @return array{count: int, reset_at: int} nombre de requêtes dans la fenêtre,
     *         et date (timestamp) de fin de la fenêtre
     */
    public function hit(string $key, int $windowSeconds, int $now): array;
}
