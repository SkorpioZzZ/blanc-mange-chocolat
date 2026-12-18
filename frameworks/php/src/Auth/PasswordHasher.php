<?php

declare(strict_types=1);

namespace Framework\Auth;

/**
 * Hachage des mots de passe, au-dessus des fonctions natives de PHP.
 *
 * Pourquoi password_hash et pas sha256 ou md5 ?
 * - md5/sha256 sont conçus pour être RAPIDES : un attaquant qui vole la base
 *   teste des milliards de mots de passe par seconde.
 * - password_hash utilise un algorithme volontairement LENT (bcrypt par défaut)
 *   et ajoute un « sel » aléatoire : deux mots de passe identiques donnent deux
 *   hachages différents, et les tables précalculées sont inutiles.
 *
 * Le hachage contient l'algorithme, le coût et le sel : password_verify n'a besoin
 * de rien d'autre. needsRehash() permet d'augmenter le coût plus tard, en mettant
 * à jour le hachage à la prochaine connexion réussie.
 */
final class PasswordHasher
{
    /**
     * bcrypt ignore tout ce qui dépasse 72 octets : deux mots de passe qui ne
     * diffèrent qu'après le 72e octet seraient acceptés l'un pour l'autre.
     * On refuse donc les mots de passe plus longs plutôt que de les tronquer en silence.
     */
    public const MAX_BYTES = 72;

    public function hash(string $password): string
    {
        if (strlen($password) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Mot de passe trop long pour bcrypt');
        }

        // PASSWORD_DEFAULT : PHP choisit l'algorithme recommandé et peut le faire évoluer.
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public function verify(string $password, string $hash): bool
    {
        // password_verify compare en temps constant : pas de fuite par le temps de réponse.
        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_DEFAULT);
    }
}
