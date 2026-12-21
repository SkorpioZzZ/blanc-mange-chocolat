<?php

declare(strict_types=1);

namespace Game\Compte;

use Framework\Auth\IdentifierTakenException;
use Framework\Auth\UserStore;
use Framework\Database\Database;
use PDOException;

/**
 * Accès à la table « joueur » (patron Repository : tout le SQL des comptes est ici,
 * le contrôleur ne voit que des méthodes).
 *
 * Implémente UserStore : c'est ce que le framework demande pour l'inscription et la
 * connexion. Le framework ne connaît pas la table « joueur », cette classe fait le lien.
 *
 * Toutes les requêtes sont préparées : les valeurs (:pseudo, :id) ne sont jamais
 * collées dans le SQL, une injection SQL est donc impossible.
 */
final class JoueurRepository implements UserStore
{
    /** Code SQLSTATE de PostgreSQL pour une violation de contrainte UNIQUE. */
    private const UNIQUE_VIOLATION = '23505';

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Recherche sans tenir compte de la casse, comme l'index unique joueur_pseudo_unique :
     * « Alex » et « alex » sont le même compte.
     */
    public function findByIdentifier(string $identifier): ?array
    {
        $row = $this->db->fetchOne(
            'SELECT id, mot_de_passe_hash FROM joueur WHERE lower(pseudo) = lower(:pseudo)',
            ['pseudo' => $identifier],
        );

        return $row === null ? null : ['id' => $row['id'], 'password_hash' => $row['mot_de_passe_hash']];
    }

    public function create(string $identifier, string $passwordHash, array $extra = []): int
    {
        return $this->insert($identifier, 'compte', $passwordHash);
    }

    /** Joueur invité : pseudo seul, aucun mot de passe (il ne pourra pas se reconnecter). */
    public function createGuest(string $pseudo): int
    {
        return $this->insert($pseudo, 'invite', null);
    }

    public function updatePasswordHash(int|string $userId, string $passwordHash): void
    {
        $this->db->execute(
            'UPDATE joueur SET mot_de_passe_hash = :hash WHERE id = :id',
            ['hash' => $passwordHash, 'id' => $userId],
        );
    }

    /**
     * Données publiques d'un joueur. Le hachage du mot de passe n'est jamais sélectionné :
     * il ne peut donc pas fuiter par erreur dans une réponse.
     *
     * @return array{id: int, pseudo: string, invite: bool}|null
     */
    public function find(int $id): ?array
    {
        $row = $this->db->fetchOne('SELECT id, pseudo, type_compte FROM joueur WHERE id = :id', ['id' => $id]);

        return $row === null ? null : [
            'id' => (int) $row['id'],
            'pseudo' => $row['pseudo'],
            'invite' => $row['type_compte'] === 'invite',
        ];
    }

    /** @throws IdentifierTakenException si le pseudo est déjà pris */
    public function rename(int $id, string $pseudo): void
    {
        try {
            $this->db->execute('UPDATE joueur SET pseudo = :pseudo WHERE id = :id', ['pseudo' => $pseudo, 'id' => $id]);
        } catch (PDOException $e) {
            throw self::translate($e);
        }
    }

    /** Supprime le joueur ; ses sessions et participations partent avec (ON DELETE CASCADE). */
    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM joueur WHERE id = :id', ['id' => $id]);
    }

    /** Le joueur est-il encore dans une room qui n'est pas finie ? */
    public function isInActiveRoom(int $id): bool
    {
        return $this->db->fetchOne(
            "SELECT 1 FROM participation p
             JOIN room r ON r.id = p.room_id
             WHERE p.joueur_id = :id AND p.parti_a IS NULL
               AND r.statut IN ('attente', 'prete', 'en_cours')
             LIMIT 1",
            ['id' => $id],
        ) !== null;
    }

    /**
     * Statistiques calculées à la volée (rien n'est stocké en double, voir 0005_classement.sql).
     * - parties : parties terminées auxquelles le joueur a participé ;
     * - victoires : parties terminées où il finit au rang 1 (ex æquo compris) ;
     * - points : total de ses points, toutes parties confondues ;
     * - manchesGagnees : manches où il a marqué le point de la victoire.
     *
     * @return array{parties: int, victoires: int, points: int, manchesGagnees: int}
     */
    public function stats(int $id): array
    {
        // Le CTE « moi » évite de répéter :id : avec de vraies requêtes préparées,
        // PDO refuse d'utiliser deux fois le même paramètre nommé.
        $row = $this->db->fetchOne(
            "WITH moi AS (SELECT CAST(:id AS BIGINT) AS id)
             SELECT
               (SELECT count(*) FROM participation p JOIN room r ON r.id = p.room_id, moi
                 WHERE p.joueur_id = moi.id AND r.statut = 'terminee') AS parties,
               (SELECT count(*) FROM classement c JOIN room r ON r.id = c.room_id, moi
                 WHERE c.joueur_id = moi.id AND r.statut = 'terminee' AND c.rang = 1) AS victoires,
               (SELECT COALESCE(sum(s.points), 0) FROM score s JOIN participation p ON p.id = s.participation_id, moi
                 WHERE p.joueur_id = moi.id) AS points,
               (SELECT count(*) FROM score s JOIN participation p ON p.id = s.participation_id, moi
                 WHERE p.joueur_id = moi.id AND s.motif = 'victoire') AS manches_gagnees",
            ['id' => $id],
        );

        return [
            'parties' => (int) $row['parties'],
            'victoires' => (int) $row['victoires'],
            'points' => (int) $row['points'],
            'manchesGagnees' => (int) $row['manches_gagnees'],
        ];
    }

    /** INSERT commun aux comptes et aux invités. RETURNING id renvoie l'identifiant créé par la base. */
    private function insert(string $pseudo, string $type, ?string $hash): int
    {
        try {
            $row = $this->db->fetchOne(
                'INSERT INTO joueur (pseudo, type_compte, mot_de_passe_hash) VALUES (:pseudo, :type, :hash) RETURNING id',
                ['pseudo' => $pseudo, 'type' => $type, 'hash' => $hash],
            );
        } catch (PDOException $e) {
            // Deux inscriptions du même pseudo au même instant : la vérification préalable
            // passe pour les deux, mais l'index unique de la base n'en accepte qu'une.
            throw self::translate($e);
        }

        return (int) $row['id'];
    }

    private static function translate(PDOException $e): \Throwable
    {
        return $e->getCode() === self::UNIQUE_VIOLATION ? new IdentifierTakenException('', 0, $e) : $e;
    }
}
