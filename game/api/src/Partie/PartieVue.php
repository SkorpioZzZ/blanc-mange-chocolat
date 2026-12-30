<?php

declare(strict_types=1);

namespace Game\Partie;

/**
 * Construit la partie « vue par un joueur » pour GET /state (schémas RoundState,
 * RoundResult et classementFinal de docs/openapi.yaml).
 *
 * Ce que le serveur NE donne PAS, pour qu'un joueur ne puisse pas tricher en lisant
 * les réponses de l'API :
 *   - les cartes des autres pendant la pose (seulement « qui a posé ») ;
 *   - l'auteur d'une proposition avant la fin du vote (propositions anonymes, mélangées) ;
 *   - le choix de chaque votant (seulement « qui a voté »).
 */
final class PartieVue
{
    public function __construct(
        private readonly PartieRepository $parties,
        private readonly MoteurPartie $moteur,
    ) {
    }

    /** RoundState de la manche en cours, ou null s'il n'y en a pas. */
    public function manche(array $room, int $joueurId): ?array
    {
        if ($room['statut'] !== 'en_cours') {
            return null;
        }
        $manche = $this->parties->mancheActive((int) $room['id']);
        if ($manche === null) {
            return null;
        }

        $mancheId = (int) $manche['id'];
        $joueurDe = $this->joueurs((int) $room['id']);
        $moi = array_search($joueurId, $joueurDe, true);
        $contexte = $this->moteur->contexte($room, $manche);
        $propositions = $this->parties->propositions($mancheId);
        $cartes = $this->parties->cartesDesPropositions($mancheId);

        $mienne = null;
        foreach ($propositions as $p) {
            if ((int) $p['auteur'] === $moi) {
                $mienne = ['cartes' => $cartes[(int) $p['id']] ?? []];
            }
        }

        $visibles = [];
        if (in_array($manche['statut'], ['vote', 'resultat'], true)) {
            // Ordre mélangé mais stable d'une interrogation à l'autre : empreinte de l'identifiant
            // et de l'heure de réception à la microseconde, que le navigateur ne connaît pas.
            usort($propositions, static fn ($a, $b) => strcmp(md5($a['id'] . $a['recue_a']), md5($b['id'] . $b['recue_a'])));
            $visibles = array_map(static fn ($p) => [
                'id' => (int) $p['id'],
                'cartes' => $cartes[(int) $p['id']] ?? [],
                'estLaMienne' => (int) $p['auteur'] === $moi,
            ], $propositions);
        }

        // Pendant la pose, les autres savent seulement QUI a posé (pour afficher « ✓ »), jamais QUOI.
        $aPose = array_map(static fn ($p) => (int) $p['joueur_id'], $propositions);
        sort($aPose); // trié par identifiant : l'ordre ne révèle pas qui a posé en premier

        return [
            'id' => $mancheId,
            'numero' => (int) $manche['numero'],
            'type' => $manche['type'],
            'statut' => $manche['statut'],
            'estDepartage' => $manche['est_departage'],
            'modeEffectif' => $contexte['mode'],
            'jugeId' => $joueurDe[(int) $manche['juge_id']],
            'poseurs' => array_map(static fn (int $id) => $joueurDe[$id], $contexte['poseurs']),
            'carteNoire' => ['id' => (int) $manche['carte_noire_id'], 'texte' => $manche['carte_texte'], 'nbTrous' => (int) $manche['nb_trous']],
            'phaseEndsAt' => MoteurPartie::iso($manche['echeance_a']),
            'aPose' => $aPose,
            'maProposition' => $mienne,
            'propositions' => $visibles,
            'aVote' => $this->parties->votants($mancheId),
        ];
    }

    /** RoundResult de la dernière manche finie : c'est ici, et seulement ici, que les auteurs sont révélés. */
    public function dernierResultat(array $room): ?array
    {
        $manche = $this->parties->derniereMancheFinie((int) $room['id']);
        if ($manche === null) {
            return null;
        }

        $mancheId = (int) $manche['id'];
        $propositions = $this->parties->propositions($mancheId);
        $votes = $this->parties->votes($mancheId);
        $voix = array_count_values($votes);

        $designee = null;
        if ($manche['statut'] !== 'annulee') {
            $contexte = $this->moteur->contexte($room, $manche);
            $designee = Regles::designer(
                array_map(static fn ($p) => ['id' => (int) $p['id'], 'auteur' => (int) $p['auteur']], $propositions),
                $votes,
                (int) $manche['juge_id'],
                $manche['type'],
                $contexte['mode'],
            );
        }

        return [
            'roundId' => $mancheId,
            // « resultat » = points déjà enregistrés, seul l'affichage n'est pas fini.
            'statut' => $manche['statut'] === 'annulee' ? 'annulee' : 'terminee',
            'type' => $manche['type'],
            'propositionGagnanteId' => $designee,
            'auteurs' => array_map(static fn ($p) => [
                'propositionId' => (int) $p['id'],
                'joueurId' => (int) $p['joueur_id'],
                'voix' => $voix[(int) $p['id']] ?? 0,
            ], $propositions),
            'points' => array_map(static fn ($s) => [
                'joueurId' => (int) $s['joueur_id'],
                'points' => (int) $s['points'],
                'motif' => $s['motif'],
            ], $this->parties->pointsDeManche($mancheId)),
        ];
    }

    /** Classement de fin de partie. Plusieurs joueurs au rang 1 = victoire partagée. */
    public function classementFinal(array $room): ?array
    {
        if ($room['statut'] !== 'terminee') {
            return null;
        }

        return array_map(static fn ($c) => [
            'rang' => (int) $c['rang'],
            'joueur' => ['id' => (int) $c['joueur_id'], 'pseudo' => $c['pseudo'], 'avatar' => (int) $c['avatar']],
            'score' => (int) $c['total'],
        ], $this->parties->classement((int) $room['id']));
    }

    /** @return array<int, int> participation => identifiant du joueur (l'API n'expose que les joueurs) */
    private function joueurs(int $roomId): array
    {
        return array_map('intval', array_column($this->parties->participations($roomId), 'joueur_id', 'id'));
    }
}
