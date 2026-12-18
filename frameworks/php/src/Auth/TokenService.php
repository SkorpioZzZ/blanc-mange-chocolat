<?php

declare(strict_types=1);

namespace Framework\Auth;

/**
 * Jetons d'authentification opaques à durée limitée.
 *
 * Fonctionnement :
 * 1. À la connexion, on tire 32 octets au hasard (random_bytes : générateur
 *    cryptographiquement sûr) → 64 caractères hexadécimaux. C'est le jeton.
 * 2. Le client le garde et l'envoie à chaque requête : Authorization: Bearer <jeton>.
 * 3. La base ne stocke que son empreinte SHA-256. Si la base fuit, les jetons
 *    volés sont inutilisables (on ne peut pas retrouver le jeton depuis l'empreinte).
 *    Un simple SHA-256 suffit ici, contrairement aux mots de passe : le jeton est
 *    aléatoire et très long, il est impossible de le deviner par essais successifs.
 * 4. Déconnexion = suppression de la ligne : le jeton est révoqué immédiatement
 *    (c'est la grande différence avec un JWT, valable jusqu'à son expiration).
 *
 * Expiration fixe : le jeton n'est pas prolongé à chaque requête. Plus simple et
 * plus sûr ; l'utilisateur se reconnecte après la durée de vie.
 */
final class TokenService
{
    /** Durée de vie par défaut : 8 heures, une longue soirée de jeu. */
    public const DEFAULT_TTL = 8 * 3600;

    /** @var callable(): int */
    private $clock;

    /**
     * @param (callable(): int)|null $clock heure courante (remplaçable dans les tests)
     */
    public function __construct(
        private readonly TokenStore $store,
        private readonly int $ttlSeconds = self::DEFAULT_TTL,
        ?callable $clock = null,
    ) {
        $this->clock = $clock ?? time(...);
    }

    /**
     * Crée un jeton pour l'utilisateur. Le jeton en clair n'est renvoyé qu'ici,
     * une seule fois : il n'est stocké nulle part côté serveur.
     *
     * @return array{token: string, expires_at: int}
     */
    public function issue(int|string $userId): array
    {
        $token = bin2hex(random_bytes(32));
        $expiresAt = ($this->clock)() + $this->ttlSeconds;
        $this->store->save(self::fingerprint($token), $userId, $expiresAt);

        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    /** Identifiant de l'utilisateur si le jeton est valide, sinon null. */
    public function resolve(string $token): int|string|null
    {
        // Refus immédiat d'un format impossible : évite une requête SQL inutile.
        if (preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
            return null;
        }

        return $this->store->find(self::fingerprint($token), ($this->clock)());
    }

    public function revoke(string $token): void
    {
        $this->store->delete(self::fingerprint($token));
    }

    private static function fingerprint(string $token): string
    {
        return hash('sha256', $token);
    }
}
