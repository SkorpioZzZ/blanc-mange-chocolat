<?php

declare(strict_types=1);

namespace Game\Partie;

use Framework\Database\Database;
use Framework\Http\HttpException;
use Game\Room\RoomRepository;

/**
 * Moteur de partie (SKO-31) : fait vivre la machine à états de docs/machine-etats.md.
 *
 *   manche :  pose ──(tous ont posé ou fin du minuteur)──▶ vote ──(choix du juge, tous ont
 *             voté ou fin du minuteur)──▶ resultat ──(fin de l'affichage)──▶ terminee
 *             pose ou vote sans aucune proposition / voix ──▶ annulee
 *   partie :  après chaque manche, fin de partie, manche de départage ou manche suivante.
 *
 * ─── Les minuteurs sans tâche planifiée ──────────────────────────────────────────────
 * PHP ne tourne que pendant une requête : il n'y a pas de processus qui « se réveille »
 * à la fin des 60 s. On stocke donc l'échéance (manche.echeance_a) et on vérifie à chaque
 * requête si elle est dépassée : c'est avancer(), appelé par l'interrogation courte
 * (GET /state, chaque seconde par joueur) et au début de chaque action. Le premier qui
 * passe après l'échéance fait avancer la partie pour tout le monde.
 * Conséquence : si personne n'interroge, la partie reste figée… mais personne ne la regarde.
 * L'heure de décision est toujours celle de PostgreSQL, jamais celle du navigateur.
 *
 * ─── La concurrence ──────────────────────────────────────────────────────────────────
 * Chaque action commence par verrouiller la room (SELECT … FOR UPDATE) dans une transaction.
 * Deux requêtes sur la même room passent l'une après l'autre : deux joueurs qui posent la
 * dernière carte en même temps, ou deux navigateurs qui voient le minuteur expirer en même
 * temps, ne peuvent pas faire avancer la manche deux fois. La seconde requête voit l'état
 * laissé par la première et reçoit 409 si l'étape est dépassée.
 * room.version augmente à chaque changement : c'est ce que comparent les navigateurs (ADR-0001).
 */
final class MoteurPartie
{
    /** Garde-fou : nombre maximal d'étapes enchaînées par un seul appel à avancer(). */
    private const ETAPES_MAX = 10;

    public function __construct(
        private readonly Database $db,
        private readonly RoomRepository $rooms,
        private readonly PartieRepository $parties,
    ) {
    }

    /**
     * Lancement (appelé par LobbyService::start, room déjà verrouillée) : cartes, mains,
     * première manche. Lève 503 si aucun jeu de cartes n'est chargé en base.
     */
    public function demarrer(array $room): void
    {
        $roomId = (int) $room['id'];
        $this->parties->preparerCartes($roomId, $room['contenu']);
        if ($this->parties->compterCartes($roomId, 'noire') === 0 || $this->parties->compterCartes($roomId, 'blanche') === 0) {
            throw new HttpException(503, 'NO_CARDS', 'Aucune carte disponible : charger le jeu de secours (seed 001)');
        }

        $this->rooms->update($roomId, 'en_cours');
        $this->parties->completerMains($roomId);
        $this->nouvelleManche($this->rooms->find($roomId), departage: false);
    }

    /**
     * Fait avancer la partie si un minuteur est dépassé. Appelé à chaque interrogation.
     * Lecture rapide sans verrou d'abord : dans 99 % des cas il n'y a rien à faire, et
     * on évite que tous les navigateurs fassent la queue derrière le verrou chaque seconde.
     */
    public function avancer(int $roomId): void
    {
        // 1. Coup d'œil rapide, SANS verrou : un minuteur est-il dépassé ?
        //    La plupart du temps non, et on repart tout de suite.
        if (!$this->parties->aFaireAvancer($roomId)) {
            return;
        }
        // 2. Oui : on prend le verrou de la room, puis on revérifie DANS le verrou.
        //    Pourquoi revérifier ? Deux navigateurs ont pu voir l'échéance en même temps.
        //    Le premier fait avancer la manche ; le second attend le verrou, puis trouve
        //    une manche déjà avancée (nouvelle échéance pas encore dépassée) : il ne fait rien.
        $this->db->transaction(function () use ($roomId): void {
            $room = $this->rooms->lock($roomId); // SELECT … FOR UPDATE : les autres attendent ici
            if ($room !== null) {
                $this->avancerVerrouille($room);
            }
        });
    }

    /**
     * Poser sa proposition. Renvoie [proposition, créée ?] : créée = false si c'est un renvoi
     * de la même proposition (idempotence, réseau lent).
     *
     * @param list<int> $cartes identifiants des cartes blanches, dans l'ordre des trous
     * @return array{0: array{propositionId: int, recuAt: string}, 1: bool}
     */
    public function poser(int $joueurId, int $roomId, int $mancheId, array $cartes): array
    {
        return $this->db->transaction(function () use ($joueurId, $roomId, $mancheId, $cartes): array {
            [$room, $moi, $manche, $expirees] = $this->preparerAction($joueurId, $roomId, $mancheId);

            // Idempotence : on regarde d'abord si ce joueur a DÉJÀ posé. Si le réseau est lent,
            // le navigateur peut renvoyer la même requête : on ne doit pas la compter deux fois.
            $deja = $this->propositionDe($mancheId, (int) $moi['id']);
            if ($deja !== null) {
                // Même proposition renvoyée : 200 sans rien refaire. Autre proposition : refus.
                if ($deja['cartes'] === $cartes) {
                    return [['propositionId' => $deja['id'], 'recuAt' => self::iso($deja['recue_a'])], false];
                }
                throw new HttpException(409, 'ALREADY_ANSWERED', 'Vous avez déjà posé une proposition pour cette manche');
            }

            // La manche est-elle encore à l'étape « pose » ? Sinon 409 (TIME_UP ou WRONG_PHASE).
            $contexte = $this->contexte($room, $manche);
            $this->assertEtape($manche, 'pose', $expirees, in_array((int) $moi['id'], $contexte['poseurs'], true));
            // Ce joueur a-t-il le droit de poser ? (pas le juge en mode Juge, seulement les ex æquo en départage)
            if (!in_array((int) $moi['id'], $contexte['poseurs'], true)) {
                throw $contexte['exAequo'] !== null && !in_array((int) $moi['id'], $contexte['exAequo'], true)
                    ? new HttpException(403, 'NOT_IN_TIEBREAK', 'Seuls les joueurs à égalité posent pendant la manche de départage')
                    : new HttpException(403, 'JUDGE_CANNOT_ANSWER', 'Le juge ne pose pas de carte en mode Juge');
            }
            if (count($cartes) !== (int) $manche['nb_trous']) {
                throw new HttpException(422, 'WRONG_CARD_COUNT', "Cette carte noire demande {$manche['nb_trous']} carte(s)");
            }

            // Chaque carte doit être dans MA main, pas encore jouée, et une seule fois.
            // Le serveur ne croit jamais le navigateur : il relit la main en base.
            // $main : identifiant de la carte => identifiant de la ligne main_carte
            $main = array_column($this->parties->main((int) $moi['id']), 'main_carte_id', 'id');
            if (count(array_unique($cartes)) !== count($cartes) || array_diff($cartes, array_keys($main)) !== []) {
                throw new HttpException(422, 'CARD_NOT_IN_HAND', 'Carte absente de votre main ou utilisée deux fois');
            }

            // Enregistrement. L'heure de réception est prise par PostgreSQL à cet instant :
            // c'est elle qui décide du bonus de rapidité, jamais l'heure du navigateur.
            $reponse = $this->parties->poser($mancheId, (int) $moi['id'], array_map(static fn (int $id) => $main[$id], $cartes));
            $this->rooms->bump($roomId); // version + 1 : les autres navigateurs verront « X a posé »

            // Tous les joueurs attendus ont posé : on passe au vote sans attendre le minuteur.
            $ontPose = array_column($this->parties->propositions($mancheId), 'auteur');
            if (array_diff($contexte['poseurs'], $ontPose) === []) {
                $this->parties->changerStatut($mancheId, 'vote', Regles::VOTE);
            }

            return [['propositionId' => (int) $reponse['id'], 'recuAt' => self::iso($reponse['recue_a'])], true];
        });
    }

    /**
     * Voter (Collectif) ou choisir (juge, mode Juge). Même idempotence que poser().
     *
     * @return array{0: array{propositionId: int, recuAt: string}, 1: bool}
     */
    public function voter(int $joueurId, int $roomId, int $mancheId, int $propositionId): array
    {
        return $this->db->transaction(function () use ($joueurId, $roomId, $mancheId, $propositionId): array {
            [$room, $moi, $manche, $expirees] = $this->preparerAction($joueurId, $roomId, $mancheId);
            $moiId = (int) $moi['id'];

            // Idempotence, comme pour la pose : même vote renvoyé = 200, autre vote = 409.
            $deja = $this->parties->vote($mancheId, $moiId);
            if ($deja !== null) {
                if ((int) $deja['reponse_id'] === $propositionId) {
                    return [['propositionId' => $propositionId, 'recuAt' => self::iso($deja['recu_a'])], false];
                }
                throw new HttpException(409, 'ALREADY_VOTED', 'Vous avez déjà voté pour cette manche');
            }

            $contexte = $this->contexte($room, $manche);
            $this->assertEtape($manche, 'vote', $expirees, in_array($moiId, $contexte['presents'], true));
            if ($contexte['mode'] === 'juge' && $moiId !== (int) $manche['juge_id']) {
                throw new HttpException(403, 'NOT_JUDGE', 'En mode Juge, seul le juge choisit');
            }

            $auteurs = array_column($this->parties->propositions($mancheId), 'auteur', 'id');
            if (!isset($auteurs[$propositionId])) {
                throw new HttpException(422, 'UNKNOWN_PROPOSITION', 'Cette proposition n\'appartient pas à la manche');
            }
            if ((int) $auteurs[$propositionId] === $moiId) {
                throw new HttpException(422, 'OWN_PROPOSITION', 'Impossible de voter pour sa propre proposition');
            }

            $recu = $this->parties->voter($mancheId, $moiId, $propositionId);
            $this->rooms->bump($roomId);
            // Dernière voix attendue ? Alors on n'attend pas la fin des 45 s : résultat tout de suite.
            if ($this->voteComplet($contexte, $mancheId)) {
                $this->resoudre($room, $manche, $contexte);
            }

            return [['propositionId' => $propositionId, 'recuAt' => self::iso($recu)], true];
        });
    }

    /** Main du joueur (GET /hand). */
    public function main(int $joueurId, int $roomId): array
    {
        $room = $this->rooms->find($roomId) ?? throw new HttpException(404, 'NOT_FOUND', 'Room introuvable');
        $moi = $this->rooms->membership($roomId, $joueurId)
            ?? throw new HttpException(403, 'NOT_MEMBER', 'Vous n\'êtes pas membre de cette room');
        if ($room['statut'] !== 'en_cours') {
            throw new HttpException(409, 'WRONG_PHASE', 'Aucune partie en cours dans cette room');
        }

        return array_map(static fn (array $c) => ['id' => (int) $c['id'], 'texte' => $c['texte']], $this->parties->main((int) $moi['id']));
    }

    /**
     * Qui pose, qui juge, quel mode pour cette manche. Calculé, jamais stocké : tout se
     * déduit des participations, des scores et de la manche.
     *
     * @return array{mode: string, poseurs: list<int>, presents: list<int>, exAequo: list<int>|null}
     */
    public function contexte(array $room, array $manche): array
    {
        // Rien de tout ça n'est stocké : on le recalcule à chaque fois à partir de la base.
        // Avantage : impossible d'avoir une colonne « mode » qui contredirait les scores.
        $presents = $this->presents((int) $room['id']);
        $juge = (int) $manche['juge_id'];
        // Les ex æquo se calculent SANS les points de cette manche : ainsi le contexte reste le
        // même pendant toute la manche, y compris à l'affichage de son résultat.
        $exAequo = $manche['est_departage'] ? $this->enTete((int) $room['id'], (int) $manche['id']) : null;

        // Départage en mode Juge : si le juge est lui-même à égalité (tout le monde est à
        // égalité), la manche se joue en mode Collectif (docs/machine-etats.md).
        $mode = $room['mode'] === 'juge' && !($exAequo !== null && in_array($juge, $exAequo, true)) ? 'juge' : 'collectif';

        $poseurs = $exAequo ?? $presents;
        if ($mode === 'juge') {
            $poseurs = array_values(array_diff($poseurs, [$juge]));
        }

        return ['mode' => $mode, 'poseurs' => array_values($poseurs), 'presents' => $presents, 'exAequo' => $exAequo];
    }

    // ================================================================ étapes internes

    /**
     * Début commun de poser() et voter() : verrou, membre, minuteurs, manche demandée.
     *
     * @return array{0: array, 1: array, 2: array, 3: list<int>} room, participation, manche, manches expirées
     */
    private function preparerAction(int $joueurId, int $roomId, int $mancheId): array
    {
        $room = $this->rooms->lock($roomId) ?? throw new HttpException(404, 'NOT_FOUND', 'Room introuvable');
        $moi = $this->rooms->membership($roomId, $joueurId)
            ?? throw new HttpException(403, 'NOT_MEMBER', 'Vous n\'êtes pas membre de cette room');

        // Ordre important : verrou → membre ? → minuteurs → manche demandée.
        // D'abord rattraper les minuteurs : une pose reçue après l'échéance doit voir la
        // manche déjà passée au vote, et être refusée.
        $expirees = $this->avancerVerrouille($room);
        $manche = $this->parties->manche($mancheId, $roomId) ?? throw new HttpException(404, 'NOT_FOUND', 'Manche introuvable');

        return [$this->rooms->find($roomId), $moi, $manche, $expirees];
    }

    /**
     * 409 si la manche n'est pas à l'étape attendue.
     * TIME_UP : l'étape est passée à cause du minuteur. C'est le cas si cette requête vient de
     * la faire avancer ($expirees), ou si le joueur était attendu pour cette étape : une pose
     * attendue qui n'est pas arrivée n'a pu être « dépassée » que par le temps (une autre
     * interrogation a simplement constaté l'échéance avant nous).
     * WRONG_PHASE : action à la mauvaise étape (voter pendant la pose, poser au vote…).
     */
    private function assertEtape(array $manche, string $etape, array $expirees, bool $attendu): void
    {
        if ($manche['statut'] === $etape) {
            return;
        }
        $depassee = !($etape === 'vote' && $manche['statut'] === 'pose');
        if (in_array((int) $manche['id'], $expirees, true) || ($attendu && $depassee)) {
            throw new HttpException(409, 'TIME_UP', 'Temps écoulé pour cette étape');
        }
        throw new HttpException(409, 'WRONG_PHASE', 'Cette action n\'est pas possible à cette étape de la manche');
    }

    /**
     * Enchaîne les fins de minuteurs dépassées et applique la règle des 120 s sous 3 joueurs.
     * La room doit être verrouillée. Renvoie les manches que le temps a fait avancer.
     *
     * @return list<int>
     */
    private function avancerVerrouille(array $room): array
    {
        $roomId = (int) $room['id'];
        $expirees = [];

        // Boucle : si personne n'a interrogé pendant longtemps, plusieurs échéances ont pu
        // passer (fin de pose, puis fin de vote…). On les rattrape une par une. Chaque
        // nouvelle échéance part de MAINTENANT, pas de l'ancienne : on ne « saute » pas de manche.
        for ($i = 0; $i < self::ETAPES_MAX && $room['statut'] === 'en_cours'; $i++) {
            if ($this->verifierEffectif($room)) {
                break; // partie abandonnée
            }
            $manche = $this->parties->mancheActive($roomId);
            if ($manche === null || !$manche['echue']) {
                break;
            }
            $expirees[] = (int) $manche['id'];
            $this->finDeMinuteur($room, $manche);
            $room = $this->rooms->find($roomId);
        }

        return $expirees;
    }

    /**
     * Règle « moins de 3 joueurs connectés pendant 120 s → abandonnee ». Les minuteurs des
     * manches continuent pendant ce temps (pas de pause, choix SKO-31). Renvoie true si
     * la partie vient d'être abandonnée.
     */
    private function verifierEffectif(array $room): bool
    {
        $roomId = (int) $room['id'];
        $connectes = count(array_filter($this->parties->participations($roomId), static fn ($p) => $p['connecte']));
        $sous = $connectes < Regles::MIN_JOUEURS;

        // Trois cas :
        //  - on vient de passer sous 3 joueurs : on note l'heure (le compte des 120 s démarre) ;
        //  - on est remonté à 3 ou plus : on efface l'heure (le compte s'arrête) ;
        //  - on est sous 3 depuis plus de 120 s : la partie est abandonnée.
        if ($sous && $room['sous_effectif_depuis'] === null) {
            $this->parties->marquerSousEffectif($roomId, true);
            $this->rooms->bump($roomId);
        } elseif (!$sous && $room['sous_effectif_depuis'] !== null) {
            $this->parties->marquerSousEffectif($roomId, false);
            $this->rooms->bump($roomId);
        } elseif ($sous && $this->parties->sousEffectifExpire($roomId)) {
            $manche = $this->parties->mancheActive($roomId);
            if ($manche !== null) {
                $this->parties->changerStatut((int) $manche['id'], 'annulee', null);
            }
            $this->rooms->update($roomId, 'abandonnee');

            return true;
        }

        return false;
    }

    /** Que faire quand le minuteur de l'étape en cours est écoulé ? Dépend de l'étape. */
    private function finDeMinuteur(array $room, array $manche): void
    {
        $mancheId = (int) $manche['id'];
        switch ($manche['statut']) {
            case 'pose':
                if ($this->parties->propositions($mancheId) === []) {
                    $this->annuler($room, $manche);
                } else {
                    $this->parties->changerStatut($mancheId, 'vote', Regles::VOTE);
                    $this->rooms->bump((int) $room['id']);
                }
                break;
            case 'vote':
                if ($this->parties->votes($mancheId) === []) {
                    $this->annuler($room, $manche);
                } else {
                    $this->resoudre($room, $manche, $this->contexte($room, $manche));
                }
                break;
            case 'resultat':
                $this->parties->changerStatut($mancheId, 'terminee', null);
                $this->suite($room);
                break;
        }
    }

    /** Mode Juge : le juge a choisi. Mode Collectif : chaque joueur qui a quelque chose à voter a voté. */
    private function voteComplet(array $contexte, int $mancheId): bool
    {
        $votes = $this->parties->votes($mancheId);
        if ($contexte['mode'] === 'juge') {
            return $votes !== [];
        }
        $auteurs = array_map('intval', array_column($this->parties->propositions($mancheId), 'auteur'));
        foreach ($contexte['presents'] as $joueur) {
            // Un joueur dont la proposition est la seule n'a rien à voter : on ne l'attend pas.
            $aQuoiVoter = array_diff($auteurs, [$joueur]) !== [];
            if ($aQuoiVoter && !isset($votes[$joueur])) {
                return false;
            }
        }

        return true;
    }

    /** vote → resultat : désigne la proposition, enregistre les points, lance l'affichage du résultat. */
    private function resoudre(array $room, array $manche, array $contexte): void
    {
        $mancheId = (int) $manche['id'];
        $propositions = array_map(static fn ($p) => ['id' => (int) $p['id'], 'auteur' => (int) $p['auteur']], $this->parties->propositions($mancheId));
        $votes = $this->parties->votes($mancheId);
        $designee = Regles::designer($propositions, $votes, (int) $manche['juge_id'], $manche['type'], $contexte['mode']);

        // Regles dit QUI gagne et COMBIEN ; le moteur se contente d'écrire en base.
        $totaux = $this->parties->totaux((int) $room['id']);
        foreach (Regles::points($propositions, $votes, $designee, $manche['type'], $contexte['mode'], $manche['est_departage']) as $p) {
            // Éliminatoire : « jamais en dessous de 0 ». Un joueur à 0 ne perd rien.
            if ($p['points'] < 0 && ($totaux[$p['participation']] ?? 0) <= 0) {
                continue;
            }
            $this->parties->ajouterPoints($p['participation'], $mancheId, $p['motif'], $p['points']);
        }

        $this->parties->changerStatut($mancheId, 'resultat', Regles::AFFICHAGE_RESULTAT);
        $this->rooms->bump((int) $room['id']);
    }

    private function annuler(array $room, array $manche): void
    {
        $this->parties->changerStatut((int) $manche['id'], 'annulee', null);
        $this->suite($room);
    }

    /**
     * Après une manche finie (terminée ou annulée) : fin de partie, départage ou manche suivante.
     *
     *   critère atteint (ou départage déjà commencé) ?
     *     ├─ un seul joueur en tête          → terminee
     *     ├─ 2 départages annulés de suite   → terminee, victoire partagée
     *     └─ sinon                           → manche de départage entre les ex æquo
     *   sinon                                → manche suivante
     *   plus de carte noire                  → terminee (le classement décide, égalités comprises)
     */
    private function suite(array $room): void
    {
        $roomId = (int) $room['id'];
        $this->parties->completerMains($roomId);
        $historique = $this->parties->historique($roomId);

        // Une fois qu'une manche de départage a eu lieu, le critère de fin est forcément
        // atteint : on ne revient jamais à des manches normales.
        $enDepartage = array_filter($historique, static fn ($m) => $m['est_departage']) !== [];
        if ($enDepartage || $this->critereAtteint($room, $historique)) {
            if (count($this->enTete($roomId)) === 1 || self::departagesAnnulesDeSuite($historique) >= Regles::DEPARTAGES_ANNULES_MAX) {
                $this->rooms->update($roomId, 'terminee');

                return;
            }
            $continue = $this->nouvelleManche($room, departage: true);
        } else {
            $continue = $this->nouvelleManche($room, departage: false);
        }

        if (!$continue) {
            $this->rooms->update($roomId, 'terminee');
        } else {
            $this->rooms->bump($roomId);
        }
    }

    private function critereAtteint(array $room, array $historique): bool
    {
        if ($room['fin_type'] === 'manches') {
            // Les manches annulées comptent : sinon une partie où personne ne joue ne finirait jamais.
            return count($historique) >= (int) $room['fin_valeur'];
        }
        $totaux = array_intersect_key($this->parties->totaux((int) $room['id']), array_flip($this->presents((int) $room['id'])));

        return $totaux !== [] && max($totaux) >= (int) $room['fin_valeur'];
    }

    /** Crée la manche suivante. Renvoie false s'il ne reste plus de carte noire. */
    private function nouvelleManche(array $room, bool $departage): bool
    {
        $roomId = (int) $room['id'];
        $carte = $this->parties->piocherCarteNoire($roomId);
        if ($carte === null) {
            return false;
        }

        $historique = $this->parties->historique($roomId);
        $normales = count(array_filter($historique, static fn ($m) => !$m['est_departage']));
        $type = $departage ? 'classique' : Regles::typeDeManche($normales + 1);

        // Mode Juge, départage : le juge est le prochain joueur qui n'est pas à égalité.
        $exclus = $departage && $room['mode'] === 'juge' ? $this->enTete($roomId) : [];
        $juge = $this->jugeSuivant($roomId, $historique[0]['juge_id'] ?? null, $exclus);

        $this->parties->creerManche(
            $roomId,
            numero: ($historique[0]['numero'] ?? 0) + 1,
            type: $type,
            estDepartage: $departage,
            carteNoireId: (int) $carte['id'],
            jugeId: $juge,
            secondes: Regles::dureePose($type, (int) $carte['nb_trous']),
        );

        return true;
    }

    /**
     * Rotation du juge dans l'ordre d'arrivée, en sautant les joueurs partis (et $exclus
     * s'il reste quelqu'un d'autre). Premier juge : le premier arrivé, c'est-à-dire l'hôte
     * qui a créé la room, s'il est encore là.
     */
    private function jugeSuivant(int $roomId, ?int $precedent, array $exclus): int
    {
        // On parcourt les joueurs dans l'ordre d'arrivée, en partant de celui qui suit le juge
        // précédent, et on prend le premier qui est encore là (et pas exclu). Le « % » fait
        // revenir au début de la liste après le dernier (rotation en cercle).
        $ordre = array_map('intval', array_column($this->parties->participations($roomId), 'id'));
        $presents = $this->presents($roomId);
        $candidats = array_values(array_diff($presents, $exclus)) ?: $presents;

        $depart = $precedent === null ? -1 : (int) array_search($precedent, $ordre, true);
        for ($i = 1; $i <= count($ordre); $i++) {
            $id = $ordre[($depart + $i) % count($ordre)];
            if (in_array($id, $candidats, true)) {
                return $id;
            }
        }

        return $candidats[0];
    }

    /** @return list<int> participations encore dans la room */
    private function presents(int $roomId): array
    {
        return array_map('intval', array_column(
            array_filter($this->parties->participations($roomId), static fn ($p) => $p['present']),
            'id',
        ));
    }

    /** @return list<int> joueurs présents qui ont le meilleur total (plusieurs = égalité) */
    private function enTete(int $roomId, ?int $sansManche = null): array
    {
        $totaux = array_intersect_key($this->parties->totaux($roomId, $sansManche), array_flip($this->presents($roomId)));
        if ($totaux === []) {
            return [];
        }
        $max = max($totaux);

        return array_map('intval', array_keys(array_filter($totaux, static fn (int $t) => $t === $max)));
    }

    /** Nombre de manches de départage annulées à la suite, en partant de la plus récente. */
    private static function departagesAnnulesDeSuite(array $historique): int
    {
        $n = 0;
        foreach ($historique as $m) {
            if (!$m['est_departage'] || $m['statut'] !== 'annulee') {
                break;
            }
            $n++;
        }

        return $n;
    }

    /** @return array{id: int, recue_a: string, cartes: list<int>}|null */
    private function propositionDe(int $mancheId, int $participationId): ?array
    {
        foreach ($this->parties->propositions($mancheId) as $p) {
            if ((int) $p['auteur'] === $participationId) {
                $cartes = array_column($this->parties->cartesDesPropositions($mancheId)[(int) $p['id']] ?? [], 'id');

                return ['id' => (int) $p['id'], 'recue_a' => $p['recue_a'], 'cartes' => $cartes];
            }
        }

        return null;
    }

    /** Heure PostgreSQL → ISO 8601 UTC à la milliseconde (format de l'OpenAPI). */
    public static function iso(?string $timestamp): ?string
    {
        return $timestamp === null ? null
            : (new \DateTimeImmutable($timestamp))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
