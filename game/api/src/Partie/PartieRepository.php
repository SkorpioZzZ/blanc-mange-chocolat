<?php

declare(strict_types=1);

namespace Game\Partie;

use Framework\Database\Database;
use Game\Room\RoomRepository;

/**
 * Accès aux tables de la partie : carte, main_carte, manche, reponse, reponse_carte,
 * vote, score (patron Repository). Uniquement du SQL : les règles sont dans Regles
 * et l'enchaînement des étapes dans MoteurPartie.
 *
 * Heure : toutes les échéances sont calculées et comparées avec l'horloge de PostgreSQL
 * (clock_timestamp()), jamais avec celle de PHP ni celle du navigateur. Une seule horloge
 * pour tout le monde, donc pas de décalage entre deux serveurs PHP.
 * clock_timestamp() et non now() : now() reste figé au début de la transaction, et une
 * transaction peut avoir attendu le verrou de la room.
 */
final class PartieRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    // ---------------------------------------------------------------- cartes et mains

    /**
     * Copie le jeu de cartes de secours dans la partie (carte.room_id est obligatoire).
     * L'IA (SKO-34) remplacera cette copie ; le jeu de secours restera le plan B (risque T5).
     * S'il n'existe aucune carte pour le contenu choisi (« hard » pas encore écrit), on prend
     * le contenu « classique ».
     */
    public function preparerCartes(int $roomId, string $contenu): void
    {
        $existe = $this->db->fetchOne('SELECT 1 FROM carte_secours WHERE contenu = :c LIMIT 1', ['c' => $contenu]);
        $this->db->execute(
            'INSERT INTO carte (room_id, couleur, texte, nb_trous)
             SELECT :room, couleur, texte, nb_trous FROM carte_secours WHERE contenu = :contenu
             ON CONFLICT DO NOTHING',
            ['room' => $roomId, 'contenu' => $existe === null ? 'classique' : $contenu],
        );

        // Les cartes retirées par le modérateur arrivent masquées (active = false) : le moteur
        // ne tire que les cartes actives. On les garde quand même dans la copie pour que les
        // compteurs et l'historique restent cohérents.
        $this->db->execute(
            'UPDATE carte c SET active = false
             FROM carte_retiree r
             WHERE c.room_id = :room AND c.couleur = r.couleur AND lower(c.texte) = lower(r.texte)',
            ['room' => $roomId],
        );
    }

    public function compterCartes(int $roomId, string $couleur): int
    {
        return (int) $this->db->fetchOne(
            'SELECT count(*) AS n FROM carte WHERE room_id = :room AND couleur = :couleur AND active',
            ['room' => $roomId, 'couleur' => $couleur],
        )['n'];
    }

    /**
     * Complète la main de chaque joueur présent jusqu'à Regles::MAIN cartes, au hasard parmi
     * les cartes blanches jamais distribuées. Une seule requête par joueur.
     */
    public function completerMains(int $roomId): void
    {
        $joueurs = $this->db->fetchAll(
            'SELECT p.id, (SELECT count(*) FROM main_carte mc WHERE mc.participation_id = p.id
                           AND NOT EXISTS (SELECT 1 FROM reponse_carte rc WHERE rc.main_carte_id = mc.id)) AS en_main
             FROM participation p WHERE p.room_id = :room AND p.parti_a IS NULL ORDER BY p.id',
            ['room' => $roomId],
        );
        foreach ($joueurs as $j) {
            $manque = Regles::MAIN - (int) $j['en_main'];
            if ($manque <= 0) {
                continue;
            }
            $this->db->execute(
                "INSERT INTO main_carte (participation_id, carte_id)
                 SELECT :p, c.id FROM carte c
                 WHERE c.room_id = :room AND c.couleur = 'blanche' AND c.active
                   AND NOT EXISTS (SELECT 1 FROM main_carte mc WHERE mc.carte_id = c.id)
                 ORDER BY random() LIMIT :n",
                // NOT EXISTS : une carte déjà donnée à quelqu'un ne peut pas être redonnée.
                // ORDER BY random() : on pioche au hasard, comme dans un paquet mélangé.
                ['p' => $j['id'], 'room' => $roomId, 'n' => $manque],
            );
        }
    }

    /** @return list<array{main_carte_id: int, id: int, texte: string}> cartes en main, pas encore jouées */
    public function main(int $participationId): array
    {
        return $this->db->fetchAll(
            'SELECT mc.id AS main_carte_id, c.id, c.texte FROM main_carte mc JOIN carte c ON c.id = mc.carte_id
             WHERE mc.participation_id = :p
               AND NOT EXISTS (SELECT 1 FROM reponse_carte rc WHERE rc.main_carte_id = mc.id)
             ORDER BY mc.id',
            ['p' => $participationId],
        );
    }

    /** Carte noire au hasard, jamais jouée dans cette partie. */
    public function piocherCarteNoire(int $roomId): ?array
    {
        return $this->db->fetchOne(
            "SELECT c.id, c.nb_trous FROM carte c
             WHERE c.room_id = :room AND c.couleur = 'noire' AND c.active
               AND NOT EXISTS (SELECT 1 FROM manche m WHERE m.carte_noire_id = c.id)
             ORDER BY random() LIMIT 1",
            ['room' => $roomId],
        );
    }

    // ---------------------------------------------------------------- joueurs et scores

    /**
     * Toutes les participations, présentes ou parties, dans l'ordre d'arrivée
     * (l'ordre sert à la rotation du juge).
     *
     * @return list<array{id: int, joueur_id: int, present: bool, connecte: bool}>
     */
    public function participations(int $roomId): array
    {
        return $this->db->fetchAll(
            'SELECT id, joueur_id, parti_a IS NULL AS present,
                    parti_a IS NULL AND vu_a > clock_timestamp() - make_interval(secs => :presence) AS connecte
             FROM participation WHERE room_id = :room ORDER BY rejoint_a, id',
            ['room' => $roomId, 'presence' => RoomRepository::PRESENCE_SECONDS],
        );
    }

    /**
     * @param int|null $sansManche ignorer les points de cette manche (totaux « avant » elle)
     * @return array<int, int> participation => total des points
     */
    public function totaux(int $roomId, ?int $sansManche = null): array
    {
        $rows = $this->db->fetchAll(
            'SELECT p.id, COALESCE(sum(s.points), 0) AS total FROM participation p
             LEFT JOIN score s ON s.participation_id = p.id AND s.manche_id <> :sans
             WHERE p.room_id = :room GROUP BY p.id',
            ['room' => $roomId, 'sans' => $sansManche ?? 0],
        );

        return array_map('intval', array_column($rows, 'total', 'id'));
    }

    public function ajouterPoints(int $participationId, int $mancheId, string $motif, int $points): void
    {
        $this->db->execute(
            'INSERT INTO score (participation_id, manche_id, motif, points) VALUES (:p, :m, :motif, :points)',
            ['p' => $participationId, 'm' => $mancheId, 'motif' => $motif, 'points' => $points],
        );
    }

    /** @return list<array{joueur_id: int, points: int, motif: string}> */
    public function pointsDeManche(int $mancheId): array
    {
        return $this->db->fetchAll(
            'SELECT p.joueur_id, s.points, s.motif FROM score s JOIN participation p ON p.id = s.participation_id
             WHERE s.manche_id = :m ORDER BY s.id',
            ['m' => $mancheId],
        );
    }

    /** Classement final (vue classement : les totaux ne sont jamais stockés). */
    public function classement(int $roomId): array
    {
        return $this->db->fetchAll(
            'SELECT c.rang, c.joueur_id, j.pseudo, c.total FROM classement c JOIN joueur j ON j.id = c.joueur_id
             WHERE c.room_id = :room ORDER BY c.rang, j.pseudo',
            ['room' => $roomId],
        );
    }

    // ---------------------------------------------------------------- manches

    public function creerManche(int $roomId, int $numero, string $type, bool $estDepartage, int $carteNoireId, int $jugeId, int $secondes): int
    {
        return (int) $this->db->fetchOne(
            'INSERT INTO manche (room_id, numero, type, est_departage, carte_noire_id, juge_id, echeance_a)
             VALUES (:room, :numero, :type, :departage, :carte, :juge, clock_timestamp() + make_interval(secs => :secondes))
             RETURNING id',
            [
                'room' => $roomId, 'numero' => $numero, 'type' => $type, 'departage' => $estDepartage ? 'true' : 'false',
                'carte' => $carteNoireId, 'juge' => $jugeId, 'secondes' => $secondes,
            ],
        )['id'];
    }

    /** Change l'étape de la manche et fixe sa nouvelle échéance (null = plus de minuteur). */
    public function changerStatut(int $mancheId, string $statut, ?int $secondes): void
    {
        $this->db->execute(
            'UPDATE manche SET statut = :statut, version = version + 1,
                    echeance_a = CASE WHEN CAST(:secondes AS INTEGER) IS NULL THEN NULL
                                      ELSE clock_timestamp() + make_interval(secs => CAST(:secondes2 AS INTEGER)) END
             WHERE id = :id',
            ['statut' => $statut, 'secondes' => $secondes, 'secondes2' => $secondes, 'id' => $mancheId],
        );
    }

    private const MANCHE = 'SELECT m.*, m.echeance_a <= clock_timestamp() AS echue, c.texte AS carte_texte, c.nb_trous
                            FROM manche m JOIN carte c ON c.id = m.carte_noire_id';

    /** La manche en cours (pas terminée ni annulée), au plus une par room (index unique). */
    public function mancheActive(int $roomId): ?array
    {
        return $this->db->fetchOne(self::MANCHE . " WHERE m.room_id = :room AND m.statut NOT IN ('terminee', 'annulee')", ['room' => $roomId]);
    }

    public function manche(int $mancheId, int $roomId): ?array
    {
        return $this->db->fetchOne(self::MANCHE . ' WHERE m.id = :id AND m.room_id = :room', ['id' => $mancheId, 'room' => $roomId]);
    }

    /** Dernière manche dont les points sont connus (resultat, terminee) ou annulée. */
    public function derniereMancheFinie(int $roomId): ?array
    {
        return $this->db->fetchOne(
            self::MANCHE . " WHERE m.room_id = :room AND m.statut IN ('resultat', 'terminee', 'annulee') ORDER BY m.numero DESC LIMIT 1",
            ['room' => $roomId],
        );
    }

    /** @return list<array{numero: int, statut: string, est_departage: bool, juge_id: int}> de la plus récente à la plus ancienne */
    public function historique(int $roomId): array
    {
        return $this->db->fetchAll(
            'SELECT numero, statut, est_departage, juge_id FROM manche WHERE room_id = :room ORDER BY numero DESC',
            ['room' => $roomId],
        );
    }

    // ---------------------------------------------------------------- propositions et votes

    /** @return list<array{id: int, auteur: int, joueur_id: int, recue_a: string}> par heure de réception */
    public function propositions(int $mancheId): array
    {
        return $this->db->fetchAll(
            'SELECT r.id, r.participation_id AS auteur, p.joueur_id, r.recue_a FROM reponse r
             JOIN participation p ON p.id = r.participation_id
             WHERE r.manche_id = :m ORDER BY r.recue_a, r.id',
            ['m' => $mancheId],
        );
    }

    /**
     * Cartes de chaque proposition, dans l'ordre des trous.
     *
     * @return array<int, list<array{id: int, texte: string}>> proposition => cartes
     */
    public function cartesDesPropositions(int $mancheId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT rc.reponse_id, c.id, c.texte FROM reponse r
             JOIN reponse_carte rc ON rc.reponse_id = r.id
             JOIN main_carte mc ON mc.id = rc.main_carte_id JOIN carte c ON c.id = mc.carte_id
             WHERE r.manche_id = :m ORDER BY rc.reponse_id, rc.position',
            ['m' => $mancheId],
        );
        $cartes = [];
        foreach ($rows as $row) {
            $cartes[(int) $row['reponse_id']][] = ['id' => (int) $row['id'], 'texte' => $row['texte']];
        }

        return $cartes;
    }

    /** Enregistre la proposition ; l'heure de réception est celle du serveur de base de données. */
    public function poser(int $mancheId, int $participationId, array $mainCarteIds): array
    {
        $reponse = $this->db->fetchOne(
            'INSERT INTO reponse (manche_id, participation_id) VALUES (:m, :p) RETURNING id, recue_a',
            ['m' => $mancheId, 'p' => $participationId],
        );
        foreach (array_values($mainCarteIds) as $i => $mainCarteId) {
            $this->db->execute(
                'INSERT INTO reponse_carte (reponse_id, position, main_carte_id) VALUES (:r, :pos, :mc)',
                ['r' => $reponse['id'], 'pos' => $i + 1, 'mc' => $mainCarteId],
            );
        }

        return $reponse;
    }

    /** @return array<int, int> votant (participation) => proposition */
    public function votes(int $mancheId): array
    {
        $rows = $this->db->fetchAll('SELECT votant_id, reponse_id FROM vote WHERE manche_id = :m', ['m' => $mancheId]);

        return array_map('intval', array_column($rows, 'reponse_id', 'votant_id'));
    }

    public function vote(int $mancheId, int $votantId): ?array
    {
        return $this->db->fetchOne('SELECT reponse_id, recu_a FROM vote WHERE manche_id = :m AND votant_id = :v', ['m' => $mancheId, 'v' => $votantId]);
    }

    public function voter(int $mancheId, int $votantId, int $reponseId): string
    {
        return $this->db->fetchOne(
            'INSERT INTO vote (manche_id, votant_id, reponse_id) VALUES (:m, :v, :r) RETURNING recu_a',
            ['m' => $mancheId, 'v' => $votantId, 'r' => $reponseId],
        )['recu_a'];
    }

    /** Joueurs (identifiants de joueur) qui ont voté, sans leur choix. */
    public function votants(int $mancheId): array
    {
        return array_map('intval', array_column($this->db->fetchAll(
            'SELECT p.joueur_id FROM vote v JOIN participation p ON p.id = v.votant_id WHERE v.manche_id = :m ORDER BY v.recu_a',
            ['m' => $mancheId],
        ), 'joueur_id'));
    }

    // ---------------------------------------------------------------- room : minuteurs et effectif

    /**
     * Lecture rapide, sans verrou : faut-il faire avancer la partie ? Vrai si la manche
     * a dépassé son échéance, ou si l'effectif a franchi le seuil de 3 joueurs connectés
     * (dans un sens ou dans l'autre), ou si le délai de 120 s sous l'effectif est écoulé.
     */
    public function aFaireAvancer(int $roomId): bool
    {
        // Une seule requête qui répond « oui / non ». Elle est lancée à chaque interrogation
        // (une par seconde et par joueur), donc elle doit rester légère et ne rien verrouiller.
        $row = $this->db->fetchOne(
            "SELECT r.statut = 'en_cours' AND (
                 EXISTS (SELECT 1 FROM manche m WHERE m.room_id = r.id AND m.statut NOT IN ('terminee', 'annulee')
                         AND m.echeance_a <= clock_timestamp())
                 OR ((SELECT count(*) FROM participation p WHERE p.room_id = r.id AND p.parti_a IS NULL
                      AND p.vu_a > clock_timestamp() - make_interval(secs => :presence)) < :min)
                    <> (r.sous_effectif_depuis IS NOT NULL)
                 OR r.sous_effectif_depuis <= clock_timestamp() - make_interval(secs => :delai)
             ) AS a_faire
             FROM room r WHERE r.id = :room",
            ['room' => $roomId, 'presence' => RoomRepository::PRESENCE_SECONDS, 'min' => Regles::MIN_JOUEURS, 'delai' => Regles::DELAI_SOUS_EFFECTIF],
        );

        return (bool) ($row['a_faire'] ?? false);
    }

    /** Démarre (true) ou arrête (false) le compte des 120 s sous l'effectif minimum. */
    public function marquerSousEffectif(int $roomId, bool $sousEffectif): void
    {
        $this->db->execute(
            'UPDATE room SET sous_effectif_depuis = CASE WHEN :sous THEN clock_timestamp() ELSE NULL END WHERE id = :room',
            ['sous' => $sousEffectif ? 'true' : 'false', 'room' => $roomId],
        );
    }

    public function sousEffectifExpire(int $roomId): bool
    {
        return $this->db->fetchOne(
            'SELECT 1 FROM room WHERE id = :room AND sous_effectif_depuis <= clock_timestamp() - make_interval(secs => :delai)',
            ['room' => $roomId, 'delai' => Regles::DELAI_SOUS_EFFECTIF],
        ) !== null;
    }
}
