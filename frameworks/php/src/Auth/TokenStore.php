<?php

declare(strict_types=1);

namespace Framework\Auth;

/**
 * Stockage des jetons d'authentification. Ne reçoit JAMAIS le jeton en clair,
 * seulement son empreinte SHA-256 (voir TokenService).
 */
interface TokenStore
{
    /** Enregistre un jeton valable jusqu'à $expiresAt (timestamp Unix). */
    public function save(string $tokenHash, int|string $userId, int $expiresAt): void;

    /** Identifiant de l'utilisateur si le jeton existe et n'a pas expiré à $now, sinon null. */
    public function find(string $tokenHash, int $now): int|string|null;

    /** Supprime un jeton (déconnexion). */
    public function delete(string $tokenHash): void;

    /** Supprime les jetons expirés. Renvoie le nombre de jetons supprimés. */
    public function purgeExpired(int $now): int;
}
