<?php

declare(strict_types=1);

namespace Game\Partie;

/**
 * Règles du jeu sous forme de fonctions pures (aucun accès à la base, aucune heure) :
 * mêmes entrées → même résultat. Elles se testent donc sans base et se lisent comme
 * le document des règles (docs/machine-etats.md, décisions SKO-7 et SKO-18).
 *
 * MoteurPartie lit l'état en base, appelle ces fonctions, puis écrit le résultat.
 */
final class Regles
{
    /** Cartes blanches en main, complétées après chaque manche. */
    public const MAIN = 7;

    /** Durées des minuteurs, en secondes (SKO-18, SKO-19, SKO-25). */
    public const POSE_BASE = 60;
    public const POSE_PAR_TROU_EN_PLUS = 20;
    public const POSE_ECLAIR = 20;
    public const VOTE = 45;

    /**
     * Affichage du résultat avant la manche suivante. Sans cette pause, la pose suivante
     * commencerait pendant que les joueurs lisent encore les points (choix SKO-31, réglable).
     */
    public const AFFICHAGE_RESULTAT = 8;

    /** Moins de 3 joueurs connectés pendant 120 s : partie abandonnée (SKO-25 : F6 = 120 s). */
    public const MIN_JOUEURS = 3;
    public const DELAI_SOUS_EFFECTIF = 120;

    /** Après deux manches de départage annulées de suite, les ex æquo partagent la victoire. */
    public const DEPARTAGES_ANNULES_MAX = 2;

    /**
     * Ordre des types de manches, répété en boucle : 1 Classique, 2 Éclair, 3 Éliminatoire, 4 Classique…
     * Les règles ne fixent pas l'ordre : ce cycle garantit que les 3 types apparaissent
     * dès 3 manches (choix SKO-31, à valider par l'équipe).
     */
    private const CYCLE = ['classique', 'eclair', 'eliminatoire'];

    /** Type de la n-ième manche normale (les manches de départage sont toujours classiques). */
    public static function typeDeManche(int $numeroNormal): string
    {
        return self::CYCLE[($numeroNormal - 1) % count(self::CYCLE)];
    }

    /** Durée de pose : 60 s + 20 s par trou au-delà du premier ; 20 s fixes en Éclair. */
    public static function dureePose(string $type, int $nbTrous): int
    {
        return $type === 'eclair' ? self::POSE_ECLAIR : self::POSE_BASE + self::POSE_PAR_TROU_EN_PLUS * ($nbTrous - 1);
    }

    /**
     * Désigne LA proposition qui reçoit le point (ou le perd en Éliminatoire).
     *
     * @param list<array{id: int, auteur: int}> $propositions triées par heure de réception (la première posée en tête)
     * @param array<int, int> $votes votant (participation) => proposition votée
     * @param int $juge participation du juge
     * @param string $mode mode effectif de la manche : 'juge' ou 'collectif'
     * @return int|null la proposition désignée, null s'il n'y a aucune voix
     */
    public static function designer(array $propositions, array $votes, int $juge, string $type, string $mode): ?int
    {
        // Mode Juge : le choix du juge, pas d'égalité possible.
        if ($mode === 'juge') {
            return $votes[$juge] ?? null;
        }

        // array_count_values compte combien de fois chaque proposition a été votée :
        // [10 => 2, 20 => 1] veut dire « 10 a 2 voix, 20 en a 1 ».
        $voix = array_count_values($votes);
        if ($voix === []) {
            return null;
        }
        $max = max($voix);
        $exAequo = array_keys(array_filter($voix, static fn (int $n) => $n === $max));
        if (count($exAequo) === 1) {
            return $exAequo[0];
        }

        // Égalité 1 : la voix du juge départage, s'il a voté pour l'une des ex æquo.
        if (isset($votes[$juge]) && in_array($votes[$juge], $exAequo, true)) {
            return $votes[$juge];
        }

        // Égalité 2 : l'heure de réception. Le plus rapide gagne ; en Éliminatoire,
        // c'est le plus lent qui perd le point.
        $ordre = array_values(array_filter(
            array_column($propositions, 'id'),
            static fn (int $id) => in_array($id, $exAequo, true),
        ));

        return $type === 'eliminatoire' ? $ordre[count($ordre) - 1] : $ordre[0];
    }

    /**
     * Points de la manche, avant la règle « jamais en dessous de 0 » (appliquée par le moteur,
     * qui connaît les totaux).
     *
     * Bonus de rapidité : le premier à avoir posé gagne +1 (+2 en Éclair) si sa proposition
     * reçoit au moins une voix (mode Juge : si elle est choisie). Pas de bonus en Éliminatoire,
     * ni pendant une manche de départage (choix SKO-31 : le bonus pourrait recréer une égalité).
     *
     * @param list<array{id: int, auteur: int}> $propositions triées par heure de réception
     * @param array<int, int> $votes votant => proposition
     * @return list<array{participation: int, motif: string, points: int}>
     */
    public static function points(array $propositions, array $votes, ?int $designee, string $type, string $mode, bool $estDepartage): array
    {
        if ($designee === null) {
            return [];
        }
        $auteurs = array_column($propositions, 'auteur', 'id');

        if ($type === 'eliminatoire') {
            return [['participation' => $auteurs[$designee], 'motif' => 'pire_carte', 'points' => -1]];
        }

        $points = [['participation' => $auteurs[$designee], 'motif' => 'victoire', 'points' => 1]];

        // Les propositions arrivent triées par heure de réception : la première est la plus rapide.
        $premiere = $propositions[0]['id'];
        $recompensee = $mode === 'juge' ? $premiere === $designee : in_array($premiere, $votes, true);
        if (!$estDepartage && $recompensee) {
            $points[] = ['participation' => $auteurs[$premiere], 'motif' => 'bonus_rapidite', 'points' => $type === 'eclair' ? 2 : 1];
        }

        return $points;
    }
}
