<?php

declare(strict_types=1);

use Game\Partie\Regles;

/**
 * SKO-31 : règles pures (sans base). Elles reprennent docs/machine-etats.md cas par cas.
 * Propositions : [id, auteur], triées par heure de réception (la première posée en tête).
 * Votes : votant => proposition.
 */
$props = [['id' => 10, 'auteur' => 1], ['id' => 20, 'auteur' => 2], ['id' => 30, 'auteur' => 3]];

return [
    'REG-01 types de manches en cycle, durées de pose (60 s + 20 s par trou, 20 s en Éclair)' => function () {
        assertSame(['classique', 'eclair', 'eliminatoire', 'classique'], array_map(Regles::typeDeManche(...), [1, 2, 3, 4]));
        assertSame(60, Regles::dureePose('classique', 1));
        assertSame(100, Regles::dureePose('eliminatoire', 3));
        assertSame(20, Regles::dureePose('eclair', 3));
    },

    'REG-02 mode Juge : le choix du juge, sans voix du juge rien n\'est désigné' => function () use ($props) {
        assertSame(20, Regles::designer($props, [4 => 20], 4, 'classique', 'juge'));
        assertSame(null, Regles::designer($props, [], 4, 'classique', 'juge'));
    },

    'REG-03 Collectif : majorité, puis voix du juge, puis première posée' => function () use ($props) {
        assertSame(30, Regles::designer($props, [1 => 30, 2 => 30, 3 => 10], 1, 'classique', 'collectif'), 'majorité');
        // 10, 20 et 30 ont 1 voix chacune ; le juge (1) a voté 30.
        assertSame(30, Regles::designer($props, [1 => 30, 2 => 10, 3 => 20], 1, 'classique', 'collectif'), 'voix du juge');
        // 10 et 20 à égalité (2 voix), le juge (5) a voté pour 30 : la première posée (10) gagne.
        assertSame(10, Regles::designer($props, [1 => 20, 2 => 10, 3 => 10, 4 => 20, 5 => 30], 5, 'eclair', 'collectif'), 'première posée');
        assertSame(null, Regles::designer($props, [], 1, 'classique', 'collectif'), 'aucune voix');
    },

    'REG-04 Éliminatoire, égalité sans le juge : c\'est le plus lent à poser qui perd' => function () use ($props) {
        assertSame(20, Regles::designer($props, [1 => 20, 2 => 10, 3 => 10, 4 => 20, 5 => 30], 5, 'eliminatoire', 'collectif'));
    },

    'REG-05 points : victoire +1, bonus de rapidité +1 (+2 en Éclair) seulement si la première posée reçoit une voix' => function () use ($props) {
        // Collectif : 10 (première posée) a 1 voix sans gagner → bonus quand même.
        assertSame([
            ['participation' => 2, 'motif' => 'victoire', 'points' => 1],
            ['participation' => 1, 'motif' => 'bonus_rapidite', 'points' => 1],
        ], Regles::points($props, [1 => 20, 2 => 10, 3 => 20], 20, 'classique', 'collectif', false));
        // Aucune voix pour la première posée → pas de bonus.
        assertSame([['participation' => 3, 'motif' => 'victoire', 'points' => 1]], Regles::points($props, [1 => 30, 2 => 30], 30, 'classique', 'collectif', false));
        // Mode Juge : bonus seulement si le juge choisit la première posée ; +2 en Éclair.
        assertSame([
            ['participation' => 1, 'motif' => 'victoire', 'points' => 1],
            ['participation' => 1, 'motif' => 'bonus_rapidite', 'points' => 2],
        ], Regles::points($props, [4 => 10], 10, 'eclair', 'juge', false));
        assertSame([['participation' => 2, 'motif' => 'victoire', 'points' => 1]], Regles::points($props, [4 => 20], 20, 'eclair', 'juge', false));
    },

    'REG-06 points : Éliminatoire −1 sans bonus, pas de bonus en départage, rien sans désignation' => function () use ($props) {
        assertSame([['participation' => 1, 'motif' => 'pire_carte', 'points' => -1]], Regles::points($props, [4 => 10], 10, 'eliminatoire', 'juge', false));
        assertSame([['participation' => 1, 'motif' => 'victoire', 'points' => 1]], Regles::points($props, [4 => 10], 10, 'classique', 'juge', true));
        assertSame([], Regles::points($props, [], null, 'classique', 'collectif', false));
    },
];
