<?php

declare(strict_types=1);

namespace Framework\Auth;

/**
 * Accès aux comptes, implémenté par l'APPLICATION (pas par le framework).
 *
 * Le framework ne sait pas comment s'appelle la table des comptes, ni quelles
 * informations elle contient (pseudo, avatar…) : il demande seulement ce dont
 * l'authentification a besoin. C'est l'inversion de dépendance (le « D » de SOLID) :
 * le framework définit l'interface, l'application fournit l'implémentation.
 */
interface UserStore
{
    /**
     * Compte correspondant à l'identifiant (pseudo, e-mail…), ou null.
     * password_hash vaut null pour un compte sans mot de passe (invité) : la connexion
     * par mot de passe lui est alors refusée.
     *
     * @return array{id: int|string, password_hash: ?string}|null
     */
    public function findByIdentifier(string $identifier): ?array;

    /**
     * Crée le compte et renvoie son identifiant.
     *
     * L'implémentation doit s'appuyer sur une contrainte UNIQUE en base : si deux
     * inscriptions identiques arrivent en même temps, la vérification préalable de
     * l'Authenticator ne suffit pas. Elle lance alors IdentifierTakenException.
     *
     * @param array<string, mixed> $extra données propres à l'application (déjà validées)
     */
    public function create(string $identifier, string $passwordHash, array $extra = []): int|string;

    public function updatePasswordHash(int|string $userId, string $passwordHash): void;
}
