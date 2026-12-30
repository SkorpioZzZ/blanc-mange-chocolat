<?php

declare(strict_types=1);

namespace Game\Compte;

use Framework\Database\Database;

/**
 * Lit tout ce que la base garde sur UN joueur, pour l'export RGPD (SKO-51).
 *
 * Règle suivie par chaque requête : le filtre porte toujours sur le joueur demandé, et on ne
 * sélectionne aucune donnée d'un autre joueur (pseudo, auteur d'une proposition). Le droit
 * d'accès de l'un ne doit pas révéler les données des autres (article 15.4 du RGPD).
 *
 * Nouvelle table qui contient une donnée de joueur = nouvelle requête à ajouter ici.
 */
final class ExportRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Exécute toutes les lectures de $work sur la même « photo » de la base.
     *
     * Par défaut, PostgreSQL montre à chaque requête les changements validés entre-temps. Si une
     * partie avance pendant l'export, on pourrait lire un vote sans sa manche. REPEATABLE READ
     * fige la vue au premier SELECT ; READ ONLY garantit que l'export ne modifie rien.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function photo(callable $work): mixed
    {
        return $this->db->transaction(function () use ($work): mixed {
            // Doit être la première instruction de la transaction, sinon PostgreSQL la refuse.
            $this->db->execute('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');

            return $work();
        });
    }

    public function inscritLe(int $id): string
    {
        return $this->db->fetchOne('SELECT cree_a FROM joueur WHERE id = :id', ['id' => $id])['cree_a'];
    }

    /** Sessions ouvertes. L'empreinte du jeton n'est pas lue : c'est un secret, pas une information utile. */
    public function sessions(int $id): array
    {
        return $this->db->fetchAll('SELECT cree_a, expire_a FROM session WHERE joueur_id = :id ORDER BY cree_a', ['id' => $id]);
    }

    /** Toutes les rooms rejointes, même quittées, abandonnées ou en cours. */
    public function participations(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT p.room_id, r.nom, r.statut, p.est_hote, p.est_prete, p.rejoint_a, p.parti_a, p.vu_a
             FROM participation p JOIN room r ON r.id = p.room_id
             WHERE p.joueur_id = :id ORDER BY p.id',
            ['id' => $id],
        );
    }

    /** Parties terminées avec mon rang et mon score, sans pagination et sans le classement des autres. */
    public function historique(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT r.id AS room_id, r.nom, r.mode, r.terminee_a, c.rang, c.total,
                    (SELECT count(*) FROM participation_jouee x WHERE x.room_id = r.id) AS joueurs
             FROM participation_jouee pj
             JOIN room r ON r.id = pj.room_id
             JOIN classement c ON c.participation_id = pj.participation_id
             WHERE pj.joueur_id = :id ORDER BY r.terminee_a DESC, r.id DESC',
            ['id' => $id],
        );
    }

    /** Cartes blanches reçues (la main), jouées ou non. */
    public function cartesRecues(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT p.room_id, c.texte, mc.recue_a
             FROM main_carte mc
             JOIN participation p ON p.id = mc.participation_id
             JOIN carte c ON c.id = mc.carte_id
             WHERE p.joueur_id = :id ORDER BY mc.id',
            ['id' => $id],
        );
    }

    /** Mes propositions. Une ligne par CARTE posée : le contrôleur regroupe celles d'une même proposition. */
    public function propositions(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT rep.id, m.room_id, m.numero, noire.texte AS carte_noire, blanche.texte AS carte_blanche, rep.recue_a
             FROM reponse rep
             JOIN participation p ON p.id = rep.participation_id
             JOIN manche m ON m.id = rep.manche_id
             JOIN carte noire ON noire.id = m.carte_noire_id
             JOIN reponse_carte rc ON rc.reponse_id = rep.id
             JOIN main_carte mc ON mc.id = rc.main_carte_id
             JOIN carte blanche ON blanche.id = mc.carte_id
             WHERE p.joueur_id = :id ORDER BY rep.id, rc.position',
            ['id' => $id],
        );
    }

    /**
     * Mes votes, une ligne par carte de la proposition choisie. L'auteur de cette proposition
     * n'est pas lu : pendant un vote, il doit rester secret (règle du jeu), et c'est sa donnée.
     */
    public function votes(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT v.manche_id AS id, m.room_id, m.numero, blanche.texte AS carte_blanche, v.recu_a
             FROM vote v
             JOIN participation p ON p.id = v.votant_id
             JOIN manche m ON m.id = v.manche_id
             JOIN reponse_carte rc ON rc.reponse_id = v.reponse_id
             JOIN main_carte mc ON mc.id = rc.main_carte_id
             JOIN carte blanche ON blanche.id = mc.carte_id
             WHERE p.joueur_id = :id ORDER BY v.manche_id, rc.position',
            ['id' => $id],
        );
    }

    /** Manches dont j'étais le juge. */
    public function manchesJugees(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT m.room_id, m.numero, m.cree_a
             FROM manche m JOIN participation p ON p.id = m.juge_id
             WHERE p.joueur_id = :id ORDER BY m.id',
            ['id' => $id],
        );
    }

    public function points(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT m.room_id, m.numero, s.motif, s.points
             FROM score s
             JOIN participation p ON p.id = s.participation_id
             JOIN manche m ON m.id = s.manche_id
             WHERE p.joueur_id = :id ORDER BY s.id',
            ['id' => $id],
        );
    }

    /**
     * Tous mes messages encore en base. Pas de filtre « moins de 30 jours » comme dans le chat :
     * un message plus vieux n'est effacé qu'à l'envoi suivant, et tant qu'on le garde, on le dit.
     */
    public function messages(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT id, room_id, texte, cree_a FROM message WHERE auteur_id = :id ORDER BY id',
            ['id' => $id],
        );
    }

    /** Signalements envoyés par moi. */
    public function signalements(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT s.carte_id, s.reponse_id, c.texte AS carte, s.motif, s.statut, s.cree_a, s.traite_a
             FROM signalement s LEFT JOIN carte c ON c.id = s.carte_id
             WHERE s.auteur_id = :id ORDER BY s.id',
            ['id' => $id],
        );
    }

    /** Mes actions refusées par le serveur. host() écrit l'adresse sans le masque de réseau. */
    public function actionsRefusees(int $id): array
    {
        return $this->db->fetchAll(
            'SELECT room_id, action, motif, host(ip_anonymisee) AS ip, cree_a
             FROM journal_action WHERE joueur_id = :id ORDER BY id',
            ['id' => $id],
        );
    }
}
