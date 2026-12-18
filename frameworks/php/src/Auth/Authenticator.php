<?php

declare(strict_types=1);

namespace Framework\Auth;

use Framework\Http\HttpException;

/**
 * Inscription, connexion et déconnexion, sans rien savoir de l'application
 * (patron « Façade » : une interface simple devant UserStore, PasswordHasher
 * et TokenService).
 *
 * Choix de sécurité, à connaître pour l'oral :
 * - Même erreur (401 INVALID_CREDENTIALS) que l'identifiant existe ou non :
 *   un attaquant ne peut pas savoir quels comptes existent.
 * - Si le compte n'existe pas, on vérifie quand même un mot de passe contre un
 *   hachage factice : sans cela, la réponse serait plus rapide (pas de bcrypt)
 *   et le temps de réponse trahirait l'existence du compte.
 * - Le mot de passe n'est jamais journalisé ni renvoyé.
 * - Limiter le nombre d'essais (force brute) est le rôle du RateLimitMiddleware
 *   placé sur la route de connexion.
 */
final class Authenticator
{
    /** Hachage d'un mot de passe quelconque, calculé une seule fois, pour égaliser les temps. */
    private static ?string $dummyHash = null;

    public function __construct(
        private readonly UserStore $users,
        private readonly PasswordHasher $hasher,
        private readonly TokenService $tokens,
        private readonly int $minPasswordLength = 8,
    ) {
    }

    /**
     * Crée un compte. L'application a déjà validé l'identifiant et $extra
     * (format du pseudo, avatar…) avec le Validator ; ici on vérifie seulement
     * la politique de mot de passe et l'unicité.
     *
     * @param array<string, mixed> $extra
     * @throws HttpException 422 mot de passe refusé, 409 identifiant déjà pris
     */
    public function register(string $identifier, string $password, array $extra = []): int|string
    {
        $this->assertPasswordPolicy($password);

        if ($this->users->findByIdentifier($identifier) !== null) {
            throw self::identifierTaken();
        }

        try {
            return $this->users->create($identifier, $this->hasher->hash($password), $extra);
        } catch (IdentifierTakenException) {
            // Deux inscriptions simultanées : la contrainte UNIQUE de la base a tranché.
            throw self::identifierTaken();
        }
    }

    /**
     * Vérifie les identifiants et délivre un jeton.
     *
     * @return array{user_id: int|string, token: string, expires_at: int}
     * @throws HttpException 401
     */
    public function login(string $identifier, string $password): array
    {
        $user = $this->users->findByIdentifier($identifier);
        $hash = $user['password_hash'] ?? null;

        if ($user === null || $hash === null || strlen($password) > PasswordHasher::MAX_BYTES) {
            $this->hasher->verify($password, self::dummyHash()); // même durée qu'une vraie vérification
            throw self::invalidCredentials();
        }

        if (!$this->hasher->verify($password, $hash)) {
            throw self::invalidCredentials();
        }

        // Le coût recommandé a augmenté depuis l'inscription : on met le hachage à jour.
        if ($this->hasher->needsRehash($hash)) {
            $this->users->updatePasswordHash($user['id'], $this->hasher->hash($password));
        }

        return ['user_id' => $user['id'], ...$this->tokens->issue($user['id'])];
    }

    public function logout(string $token): void
    {
        $this->tokens->revoke($token);
    }

    private function assertPasswordPolicy(string $password): void
    {
        $errors = [];
        if (mb_strlen($password) < $this->minPasswordLength) {
            $errors[] = "doit contenir au moins {$this->minPasswordLength} caractères";
        }
        if (strlen($password) > PasswordHasher::MAX_BYTES) {
            $errors[] = 'doit faire au plus ' . PasswordHasher::MAX_BYTES . ' octets';
        }

        if ($errors !== []) {
            throw new HttpException(422, 'VALIDATION_FAILED', 'Certaines données sont invalides', [
                'fields' => ['password' => $errors],
            ]);
        }
    }

    private static function dummyHash(): string
    {
        return self::$dummyHash ??= password_hash('mot-de-passe-factice', PASSWORD_DEFAULT);
    }

    private static function invalidCredentials(): HttpException
    {
        return new HttpException(401, 'INVALID_CREDENTIALS', 'Identifiant ou mot de passe incorrect');
    }

    private static function identifierTaken(): HttpException
    {
        return new HttpException(409, 'IDENTIFIER_TAKEN', 'Cet identifiant est déjà utilisé');
    }
}
