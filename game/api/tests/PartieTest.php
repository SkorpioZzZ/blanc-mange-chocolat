<?php

declare(strict_types=1);

/**
 * SKO-31 : moteur de partie, joué de bout en bout par l'API (vraie base).
 *
 * Les minuteurs ne sont pas attendus pour de vrai (60 s par test, ce serait trop long) :
 * $expirer recule l'échéance de la manche en base, comme si le temps était passé.
 * Ensuite, comme en vrai, c'est la prochaine interrogation (GET /state) qui fait avancer la partie.
 */

/** Lance une partie : $n joueurs (le premier est l'hôte), tous prêts. Renvoie [roomId, joueurs]. */
$partie = static function (Client $c, int $n = 3, array $reglages = []): array {
    $pseudos = ['Alex', 'Axel', 'Aatish', 'Eve', 'Fred', 'Gina'];
    $joueurs = [];
    for ($i = 0; $i < $n; $i++) {
        [$token, $id] = $c->register($pseudos[$i]);
        $joueurs[] = ['token' => $token, 'id' => $id, 'pseudo' => $pseudos[$i]];
    }
    $roomId = $c->createRoom($joueurs[0]['token'], $reglages)['id'];
    foreach (array_slice($joueurs, 1) as $j) {
        $c->send('POST', "/api/rooms/{$roomId}/join", token: $j['token']);
    }
    foreach ($joueurs as $j) {
        $c->send('PUT', "/api/rooms/{$roomId}/ready", ['pret' => true], $j['token']);
    }
    $r = $c->send('POST', "/api/rooms/{$roomId}/start", token: $joueurs[0]['token']);
    assertSame(200, $r['status'], 'lancement : ' . json_encode($r['body']));

    return [$roomId, $joueurs];
};

$etat = static fn (Client $c, int $room, array $j): array => $c->send('GET', "/api/rooms/{$room}/state", token: $j['token'])['body'];
$main = static fn (Client $c, int $room, array $j): array => array_column($c->send('GET', "/api/rooms/{$room}/hand", token: $j['token'])['body']['cartes'], 'id');

/** Pose les premières cartes de la main du joueur (autant que de trous). */
$poser = static function (Client $c, int $room, array $j) use ($etat, $main): array {
    $round = $etat($c, $room, $j)['round'];
    $cartes = array_slice($main($c, $room, $j), 0, $round['carteNoire']['nbTrous']);

    return $c->send('POST', "/api/rooms/{$room}/rounds/{$round['id']}/answers", ['cartes' => $cartes], $j['token']);
};

/** Fait comme si le minuteur de l'étape en cours était écoulé. */
$expirer = static function (Client $c, int $room): void {
    $c->db->execute(
        "UPDATE manche SET echeance_a = clock_timestamp() - interval '1 second'
         WHERE room_id = :room AND statut NOT IN ('terminee', 'annulee')",
        ['room' => $room],
    );
};

/** Proposition (id) d'un joueur dans la manche en cours, lue en base : le test connaît la vérité, pas l'API. */
$propositionDe = static fn (Client $c, int $room, array $j): int => (int) $c->db->fetchOne(
    "SELECT r.id FROM reponse r JOIN participation p ON p.id = r.participation_id
     JOIN manche m ON m.id = r.manche_id
     WHERE m.room_id = :room AND p.joueur_id = :j AND m.statut NOT IN ('terminee', 'annulee')",
    ['room' => $room, 'j' => $j['id']],
)['id'];

$voter = static fn (Client $c, int $room, int $round, array $j, int $proposition): array
    => $c->send('POST', "/api/rooms/{$room}/rounds/{$round}/votes", ['propositionId' => $proposition], $j['token']);

/** Joueur (élément de $joueurs) dont l'id est $id. */
$qui = static fn (array $joueurs, int $id): array => array_values(array_filter($joueurs, static fn ($j) => $j['id'] === $id))[0];

/** Mode Juge : tous les poseurs posent, le juge choisit la proposition de $gagnant, puis fin de l'affichage. */
$jouerMancheJuge = static function (Client $c, int $room, array $joueurs, ?callable $choisir = null) use ($etat, $poser, $voter, $propositionDe, $expirer, $qui): array {
    $round = $etat($c, $room, $joueurs[0])['round'];
    foreach ($round['poseurs'] as $id) {
        assertSame(201, $poser($c, $room, $qui($joueurs, $id))['status']);
    }
    $gagnant = $choisir === null ? $qui($joueurs, $round['poseurs'][0]) : $choisir($round);
    $r = $voter($c, $room, $round['id'], $qui($joueurs, $round['jugeId']), $propositionDe($c, $room, $gagnant));
    assertSame(201, $r['status'], 'choix du juge : ' . json_encode($r['body']));
    $expirer($c, $room);

    return $round;
};

return [
    'PAR-01 lancement : cartes de secours copiées, 7 cartes chacun, manche 1 classique en pose, l\'hôte juge' => function (Client $c) use ($partie, $etat, $main) {
        [$room, $j] = $partie($c);
        // Comparé au paquet, pas à un nombre écrit en dur : ajouter une carte ne doit pas casser ce test.
        $noires = (int) $c->db->fetchOne("SELECT count(*) AS n FROM carte_secours WHERE couleur = 'noire' AND contenu = 'classique'")['n'];
        assertSame($noires, (int) $c->db->fetchOne("SELECT count(*) AS n FROM carte WHERE room_id = :r AND couleur = 'noire'", ['r' => $room])['n']);

        $s = $etat($c, $room, $j[1]);
        $round = $s['round'];
        assertSame([1, 'classique', 'pose', false, 'juge'], [$round['numero'], $round['type'], $round['statut'], $round['estDepartage'], $round['modeEffectif']]);
        assertSame($j[0]['id'], $round['jugeId'], 'premier juge : le premier arrivé (l\'hôte)');
        assertSame([$j[1]['id'], $j[2]['id']], $round['poseurs'], 'en mode Juge, le juge ne pose pas');
        assertSame([[], [], null], [$round['aPose'], $round['propositions'], $round['maProposition']]);

        // Échéance fixée par le serveur : 60 s + 20 s par trou en plus.
        $attendu = 60 + 20 * ($round['carteNoire']['nbTrous'] - 1);
        $reste = strtotime($round['phaseEndsAt']) - strtotime($s['serverTime']);
        assertSame(true, abs($reste - $attendu) <= 1, "échéance dans {$attendu} s (obtenu {$reste} s)");

        foreach ($j as $joueur) {
            assertSame(7, count($main($c, $room, $joueur)));
        }
        assertSame([], array_intersect($main($c, $room, $j[1]), $main($c, $room, $j[2])), 'aucune carte en double');
    },

    'PAR-02 pose : juge 403, mauvais nombre ou carte d\'un autre 422, renvoi identique 200, autre proposition 409' => function (Client $c) use ($partie, $etat, $main, $poser) {
        [$room, $j] = $partie($c);
        $round = $etat($c, $room, $j[0])['round'];
        $trous = $round['carteNoire']['nbTrous'];
        $url = "/api/rooms/{$room}/rounds/{$round['id']}/answers";
        $mienne = $main($c, $room, $j[1]);

        $r = $poser($c, $room, $j[0]);
        assertSame([403, 'JUDGE_CANNOT_ANSWER'], [$r['status'], $r['body']['code']]);
        $r = $c->send('POST', $url, ['cartes' => array_slice($mienne, 0, $trous + 1 > 3 ? 1 : $trous + 1)], $j[1]['token']);
        assertSame([422, 'WRONG_CARD_COUNT'], [$r['status'], $r['body']['code']]);
        $r = $c->send('POST', $url, ['cartes' => array_slice($main($c, $room, $j[2]), 0, $trous)], $j[1]['token']);
        assertSame([422, 'CARD_NOT_IN_HAND'], [$r['status'], $r['body']['code']], 'carte d\'un autre joueur');
        if ($trous > 1) {
            $r = $c->send('POST', $url, ['cartes' => array_fill(0, $trous, $mienne[0])], $j[1]['token']);
            assertSame('CARD_NOT_IN_HAND', $r['body']['code'], 'même carte deux fois');
        }
        assertSame(422, $c->send('POST', $url, ['cartes' => ['abc']], $j[1]['token'])['status']);

        $cartes = array_slice($mienne, 0, $trous);
        $r = $c->send('POST', $url, ['cartes' => $cartes], $j[1]['token']);
        assertSame(201, $r['status']);
        assertSame(1, preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/', $r['body']['recuAt']), 'heure de réception du serveur');
        $renvoi = $c->send('POST', $url, ['cartes' => $cartes], $j[1]['token']);
        assertSame([200, $r['body']], [$renvoi['status'], $renvoi['body']], 'idempotence : rien n\'est posé deux fois');
        $r = $c->send('POST', $url, ['cartes' => array_slice($mienne, $trous, $trous)], $j[1]['token']);
        assertSame([409, 'ALREADY_ANSWERED'], [$r['status'], $r['body']['code']]);
        assertSame(7 - $trous, count($main($c, $room, $j[1])), 'les cartes posées quittent la main');

        // Ce que voit un autre joueur pendant la pose : QUI a posé, jamais QUOI.
        $vu = $etat($c, $room, $j[2])['round'];
        assertSame([[$j[1]['id']], [], null], [$vu['aPose'], $vu['propositions'], $vu['maProposition']]);
        assertSame($trous, count($etat($c, $room, $j[1])['round']['maProposition']['cartes']));

        $refus = array_column($c->db->fetchAll('SELECT action FROM journal_action ORDER BY id'), 'action');
        assertSame(true, count($refus) >= 4 && array_unique($refus) === ['partie.answer'], 'refus journalisés');
    },

    'PAR-03 mode Juge : tous ont posé → vote anonyme ; seul le juge choisit ; points, auteurs révélés, manche suivante' => function (Client $c) use ($partie, $etat, $main, $poser, $voter, $propositionDe, $expirer) {
        [$room, $j] = $partie($c);
        assertSame(201, $poser($c, $room, $j[1])['status']);
        assertSame('pose', $etat($c, $room, $j[0])['round']['statut'], 'Aatish n\'a pas encore posé');
        assertSame(201, $poser($c, $room, $j[2])['status']);

        $s = $etat($c, $room, $j[1]);
        $round = $s['round'];
        assertSame('vote', $round['statut'], 'tous ont posé : vote sans attendre le minuteur');
        assertSame(2, count($round['propositions']));
        assertSame(['id', 'cartes', 'estLaMienne'], array_keys($round['propositions'][0]), 'pas d\'auteur pendant le vote');
        assertSame(1, count(array_filter(array_column($round['propositions'], 'estLaMienne'))));
        assertSame(null, $s['dernierResultat']);

        $pAxel = $propositionDe($c, $room, $j[1]);
        $r = $voter($c, $room, $round['id'], $j[2], $pAxel);
        assertSame([403, 'NOT_JUDGE'], [$r['status'], $r['body']['code']]);
        $r = $voter($c, $room, $round['id'], $j[0], 999999);
        assertSame([422, 'UNKNOWN_PROPOSITION'], [$r['status'], $r['body']['code']]);
        assertSame(201, $voter($c, $room, $round['id'], $j[0], $pAxel)['status']);
        assertSame(200, $voter($c, $room, $round['id'], $j[0], $pAxel)['status'], 'renvoi identique');
        assertSame('ALREADY_VOTED', $voter($c, $room, $round['id'], $j[0], $propositionDe($c, $room, $j[2]))['body']['code']);

        // Axel a posé en premier ET a été choisi : victoire +1 et bonus de rapidité +1.
        $s = $etat($c, $room, $j[2]);
        assertSame('resultat', $s['round']['statut']);
        $res = $s['dernierResultat'];
        assertSame($pAxel, $res['propositionGagnanteId']);
        assertSame([['joueurId' => $j[1]['id'], 'points' => 1, 'motif' => 'victoire'], ['joueurId' => $j[1]['id'], 'points' => 1, 'motif' => 'bonus_rapidite']], $res['points']);
        assertSame([$j[1]['id'] => 1, $j[2]['id'] => 0], array_column($res['auteurs'], 'voix', 'joueurId'));
        assertSame(2, array_column(array_map(static fn ($p) => [$p['joueur']['id'], $p['score']], $s['room']['participants']), 1, 0)[$j[1]['id']]);

        // Fin de l'affichage du résultat : manche 2, Éclair (20 s), juge suivant, mains complétées.
        $expirer($c, $room);
        $round = $etat($c, $room, $j[0])['round'];
        assertSame([2, 'eclair', 'pose', $j[1]['id']], [$round['numero'], $round['type'], $round['statut'], $round['jugeId']]);
        assertSame(7, count($main($c, $room, $j[1])));
        assertSame('terminee', $c->db->fetchOne('SELECT statut FROM manche WHERE numero = 1')['statut']);
    },

    'PAR-04 minuteurs : pose expirée → vote ; pose en retard → 409 TIME_UP ; personne n\'a posé → manche annulée' => function (Client $c) use ($partie, $etat, $main, $poser, $expirer, $voter) {
        [$room, $j] = $partie($c);
        assertSame(201, $poser($c, $room, $j[1])['status']);
        $expirer($c, $room);

        // La pose arrive après l'échéance : refusée. Personne n'a encore interrogé l'état :
        // c'est la requête de pose elle-même qui constate l'échéance et fait passer au vote.
        $round = $c->db->fetchOne('SELECT id FROM manche');
        $cartes = array_slice($main($c, $room, $j[2]), 0, 3);
        $r = $c->send('POST', "/api/rooms/{$room}/rounds/{$round['id']}/answers", ['cartes' => $cartes], $j[2]['token']);
        assertSame([409, 'TIME_UP'], [$r['status'], $r['body']['code']]);
        $round = $etat($c, $room, $j[0])['round'];
        assertSame(['vote', 1], [$round['statut'], count($round['propositions'])]);
        $reste = strtotime($round['phaseEndsAt']) - time();
        assertSame(true, $reste >= 43 && $reste <= 45, "45 s de vote (obtenu {$reste})");

        // Vote expiré sans aucune voix : annulée, et la manche 2 démarre.
        $expirer($c, $room);
        $s = $etat($c, $room, $j[0]);
        assertSame(['annulee', null, []], [$s['dernierResultat']['statut'], $s['dernierResultat']['propositionGagnanteId'], $s['dernierResultat']['points']]);
        assertSame([2, 'pose'], [$s['round']['numero'], $s['round']['statut']]);

        // Pose expirée sans proposition : annulée directement.
        $expirer($c, $room);
        $s = $etat($c, $room, $j[0]);
        assertSame([3, 'eliminatoire'], [$s['round']['numero'], $s['round']['type']]);
        assertSame(['annulee', 'annulee'], array_column($c->db->fetchAll('SELECT statut FROM manche WHERE numero < 3 ORDER BY numero'), 'statut'));

        // Voter pendant la pose : 409 WRONG_PHASE. Voter sur une manche dont le vote a expiré : TIME_UP.
        $r = $voter($c, $room, $s['round']['id'], $j[1], 1);
        assertSame([409, 'WRONG_PHASE'], [$r['status'], $r['body']['code']]);
        $r = $voter($c, $room, $round['id'], $j[1], 1);
        assertSame([409, 'TIME_UP'], [$r['status'], $r['body']['code']]);
    },

    'PAR-05 Collectif : tous posent et votent, pas pour soi (422) ; égalité à 3 → la voix du juge départage' => function (Client $c) use ($partie, $etat, $poser, $voter, $propositionDe) {
        [$room, $j] = $partie($c, 3, ['mode' => 'collectif']);
        $round = $etat($c, $room, $j[0])['round'];
        assertSame(['collectif', 3], [$round['modeEffectif'], count($round['poseurs'])]);
        foreach ([$j[1], $j[2], $j[0]] as $joueur) {
            assertSame(201, $poser($c, $room, $joueur)['status']);
        }
        [$pA, $pB, $pC] = array_map(static fn ($x) => $propositionDe($c, $room, $x), $j);

        $r = $voter($c, $room, $round['id'], $j[0], $pA);
        assertSame([422, 'OWN_PROPOSITION'], [$r['status'], $r['body']['code']]);

        // Une voix chacun. Le juge (Alex) a voté Axel : Axel gagne.
        assertSame(201, $voter($c, $room, $round['id'], $j[0], $pB)['status']);
        assertSame(201, $voter($c, $room, $round['id'], $j[1], $pC)['status']);
        assertSame('vote', $etat($c, $room, $j[0])['round']['statut'], 'on attend la dernière voix');
        assertSame([$j[0]['id'], $j[1]['id']], $etat($c, $room, $j[0])['round']['aVote']);
        assertSame(201, $voter($c, $room, $round['id'], $j[2], $pA)['status']);

        $res = $etat($c, $room, $j[0])['dernierResultat'];
        assertSame($pB, $res['propositionGagnanteId']);
        // Axel a posé en premier et a reçu une voix : bonus en plus de la victoire.
        assertSame([[$j[1]['id'], 'victoire'], [$j[1]['id'], 'bonus_rapidite']], array_map(static fn ($p) => [$p['joueurId'], $p['motif']], $res['points']));
    },

    'PAR-06 Éliminatoire : la pire carte fait perdre 1 point, jamais en dessous de 0, sans bonus' => function (Client $c) use ($partie, $etat, $jouerMancheJuge) {
        [$room, $j] = $partie($c, 4, ['finValeur' => 10]);
        [$a, $b, $d, $e] = $j;
        $scores = static fn () => array_column(array_map(static fn ($p) => [$p['joueur']['id'], $p['score']], $etat($c, $room, $a)['room']['participants']), 1, 0);

        $jouerMancheJuge($c, $room, $j, static fn () => $b); // 1 classique, juge Alex : Axel (1er posé) +1 +1
        $jouerMancheJuge($c, $room, $j, static fn () => $d); // 2 éclair, juge Axel : Aatish +1 (pas le 1er posé : pas de bonus)
        assertSame([$a['id'] => 0, $b['id'] => 2, $d['id'] => 1, $e['id'] => 0], $scores());

        // 3 éliminatoire, juge Aatish : Eve (0 point) est désignée → elle reste à 0.
        $round = $jouerMancheJuge($c, $room, $j, static fn () => $e);
        assertSame(['eliminatoire', $d['id']], [$round['type'], $round['jugeId']]);
        $res = $c->db->fetchOne('SELECT count(*) AS n FROM score WHERE manche_id = :m', ['m' => $round['id']]);
        assertSame(0, (int) $res['n'], 'déjà à 0 : aucun point retiré');

        $jouerMancheJuge($c, $room, $j); // 4 classique, juge Eve
        $jouerMancheJuge($c, $room, $j, static fn () => $d); // 5 éclair, juge Alex
        $avant = $scores()[$b['id']];
        // 6 éliminatoire. Rotation du juge : Alex, Axel, Aatish, Eve, Alex, Axel.
        $round = $jouerMancheJuge($c, $room, $j, static fn () => $d);
        assertSame(['eliminatoire', $b['id']], [$round['type'], $round['jugeId']]);
        $s = $etat($c, $room, $a);
        assertSame([['joueurId' => $d['id'], 'points' => -1, 'motif' => 'pire_carte']], $s['dernierResultat']['points'], 'un seul −1, pas de bonus');
        assertSame($avant, $scores()[$b['id']]);
    },

    'PAR-07 partie complète en mode Juge (3 manches) : terminee, classement final, plus aucune action' => function (Client $c) use ($partie, $etat, $jouerMancheJuge) {
        [$room, $j] = $partie($c, 4, ['finType' => 'manches', 'finValeur' => 3]);
        $jouerMancheJuge($c, $room, $j); // 1 classique, juge Alex : Axel +1 +1 (bonus)
        $jouerMancheJuge($c, $room, $j); // 2 éclair, juge Axel : Alex +1 +2 (bonus Éclair)
        $jouerMancheJuge($c, $room, $j, static fn () => $j[3]); // 3 éliminatoire, juge Aatish : Eve, à 0, ne perd rien
        assertSame([3, 2, 0, 0], array_column($etat($c, $room, $j[0])['room']['participants'], 'score'));

        $s = $etat($c, $room, $j[0]);
        assertSame(['terminee', null], [$s['room']['statut'], $s['round']]);
        assertSame(['classique', 'eclair', 'eliminatoire'], array_column($c->db->fetchAll('SELECT type FROM manche ORDER BY numero'), 'type'));
        assertSame(1, $s['classementFinal'][0]['rang']);
        assertSame(4, count($s['classementFinal']));
        assertSame(1, count(array_filter($s['classementFinal'], static fn ($l) => $l['rang'] === 1)), 'un seul vainqueur');
        assertSame(409, $c->send('GET', "/api/rooms/{$room}/hand", token: $j[1]['token'])['status']);
        $derniere = (int) $c->db->fetchOne('SELECT max(id) AS id FROM manche')['id'];
        $r = $c->send('POST', "/api/rooms/{$room}/rounds/{$derniere}/answers", ['cartes' => [1]], $j[2]['token']);
        assertSame([409, 'WRONG_PHASE'], [$r['status'], $r['body']['code']], 'partie finie : plus de pose');
        // Le joueur est libre de rejoindre une autre partie.
        assertSame(201, $c->send('POST', '/api/rooms', ['nom' => 'Revanche', 'visibilite' => 'publique', 'mode' => 'juge', 'contenu' => 'classique', 'finType' => 'manches', 'finValeur' => 3, 'maxJoueurs' => 6], $j[1]['token'])['status']);
    },

    'PAR-08 fin par points : premier à 2 points, la partie s\'arrête dès la manche finie' => function (Client $c) use ($partie, $etat, $jouerMancheJuge) {
        [$room, $j] = $partie($c, 3, ['finType' => 'points', 'finValeur' => 2]);
        $jouerMancheJuge($c, $room, $j); // le premier poseur est choisi : victoire + bonus = 2
        $s = $etat($c, $room, $j[0]);
        assertSame('terminee', $s['room']['statut']);
        assertSame([1, 2], [$s['classementFinal'][0]['rang'], $s['classementFinal'][0]['score']]);
    },

    'PAR-09 égalité en fin de partie → manche de départage entre les ex æquo, sans bonus' => function (Client $c) use ($partie, $etat, $poser, $voter, $propositionDe) {
        [$room, $j] = $partie($c, 3, ['mode' => 'collectif', 'finType' => 'manches', 'finValeur' => 1]);
        [$a, $b, $d] = $j;
        $round = $etat($c, $room, $a)['round'];
        foreach ([$b, $d, $a] as $x) {
            $poser($c, $room, $x);
        }
        // Aatish gagne (2 voix) ; Axel, premier posé, a 1 voix → bonus. 1 point chacun.
        $voter($c, $room, $round['id'], $a, $propositionDe($c, $room, $d));
        $voter($c, $room, $round['id'], $b, $propositionDe($c, $room, $d));
        $voter($c, $room, $round['id'], $d, $propositionDe($c, $room, $b));
        $c->db->execute("UPDATE manche SET echeance_a = clock_timestamp() - interval '1 second' WHERE statut = 'resultat'");

        $round = $etat($c, $room, $a)['round'];
        assertSame([2, true, 'classique'], [$round['numero'], $round['estDepartage'], $round['type']]);
        $poseurs = $round['poseurs'];
        sort($poseurs);
        assertSame([$b['id'], $d['id']], $poseurs, 'seuls les ex æquo posent');
        $r = $poser($c, $room, $a);
        assertSame([403, 'NOT_IN_TIEBREAK'], [$r['status'], $r['body']['code']]);

        $poser($c, $room, $b);
        $poser($c, $room, $d);
        assertSame('vote', $etat($c, $room, $a)['round']['statut']);
        // Tous votent : Axel 2 voix. Pas de bonus de rapidité en départage.
        $voter($c, $room, $round['id'], $a, $propositionDe($c, $room, $b));
        $voter($c, $room, $round['id'], $d, $propositionDe($c, $room, $b));
        $voter($c, $room, $round['id'], $b, $propositionDe($c, $room, $d));
        assertSame([['joueurId' => $b['id'], 'points' => 1, 'motif' => 'victoire']], $etat($c, $room, $a)['dernierResultat']['points']);

        $c->db->execute("UPDATE manche SET echeance_a = clock_timestamp() - interval '1 second' WHERE statut = 'resultat'");
        $s = $etat($c, $room, $a);
        assertSame('terminee', $s['room']['statut']);
        assertSame([$b['id'], 1, 2], [$s['classementFinal'][0]['joueur']['id'], $s['classementFinal'][0]['rang'], $s['classementFinal'][0]['score']]);
        assertSame(2, $s['classementFinal'][1]['rang']);
    },

    'PAR-10 deux départages annulés de suite → victoire partagée' => function (Client $c) use ($partie, $etat, $poser, $voter, $propositionDe, $expirer) {
        [$room, $j] = $partie($c, 3, ['mode' => 'collectif', 'finType' => 'manches', 'finValeur' => 1]);
        [$a, $b, $d] = $j;
        $round = $etat($c, $room, $a)['round'];
        foreach ([$b, $d, $a] as $x) {
            $poser($c, $room, $x);
        }
        $voter($c, $room, $round['id'], $a, $propositionDe($c, $room, $d));
        $voter($c, $room, $round['id'], $b, $propositionDe($c, $room, $d));
        $voter($c, $room, $round['id'], $d, $propositionDe($c, $room, $b));
        $expirer($c, $room); // fin de l'affichage → départage 1
        assertSame(true, $etat($c, $room, $a)['round']['estDepartage']);

        $expirer($c, $room); // personne ne pose → annulé → départage 2
        $round = $etat($c, $room, $a)['round'];
        assertSame([3, true], [$round['numero'], $round['estDepartage']]);
        $expirer($c, $room); // encore annulé → fin

        $s = $etat($c, $room, $a);
        assertSame('terminee', $s['room']['statut']);
        $premiers = array_map(static fn ($l) => $l['joueur']['id'], array_filter($s['classementFinal'], static fn ($l) => $l['rang'] === 1));
        sort($premiers);
        assertSame([$b['id'], $d['id']], $premiers);
    },

    'PAR-11 départage en mode Juge : le juge est un joueur qui n\'est pas à égalité' => function (Client $c) use ($partie, $etat, $poser, $voter, $propositionDe, $expirer) {
        [$room, $j] = $partie($c, 4, ['mode' => 'juge', 'finType' => 'manches', 'finValeur' => 1]);
        // Manche 1 (juge Alex) : Axel pose en premier mais Aatish est choisi → Aatish 1, personne d'autre.
        // Pour créer l'égalité, on donne 1 point à Eve directement en base.
        $round = $etat($c, $room, $j[0])['round'];
        foreach ([$j[1], $j[2], $j[3]] as $x) {
            $poser($c, $room, $x);
        }
        $voter($c, $room, $round['id'], $j[0], $propositionDe($c, $room, $j[2]));
        $c->db->execute(
            "INSERT INTO score (participation_id, manche_id, motif, points)
             SELECT p.id, :m, 'victoire', 1 FROM participation p WHERE p.joueur_id = :eve",
            ['m' => $round['id'], 'eve' => $j[3]['id']],
        );
        $expirer($c, $room);

        $round = $etat($c, $room, $j[0])['round'];
        assertSame([true, 'juge'], [$round['estDepartage'], $round['modeEffectif']]);
        assertSame(false, in_array($round['jugeId'], [$j[2]['id'], $j[3]['id']], true), 'le juge n\'est pas un ex æquo');
        $poseurs = $round['poseurs'];
        sort($poseurs);
        assertSame([$j[2]['id'], $j[3]['id']], $poseurs);
    },

    'PAR-12 moins de 3 joueurs connectés pendant 120 s → partie abandonnée' => function (Client $c) use ($partie, $etat) {
        [$room, $j] = $partie($c);
        // Axel et Aatish ne donnent plus signe de vie depuis 2 minutes.
        $c->db->execute("UPDATE participation SET vu_a = now() - interval '2 minutes' WHERE joueur_id IN (:b, :d)", ['b' => $j[1]['id'], 'd' => $j[2]['id']]);

        assertSame('en_cours', $etat($c, $room, $j[0])['room']['statut']);
        assertSame(true, $c->db->fetchOne('SELECT sous_effectif_depuis IS NOT NULL AS ok FROM room')['ok'], 'le compte des 120 s démarre');

        $c->db->execute("UPDATE room SET sous_effectif_depuis = clock_timestamp() - interval '121 seconds'");
        $s = $etat($c, $room, $j[0]);
        assertSame(['abandonnee', null], [$s['room']['statut'], $s['round']]);
        assertSame('annulee', $c->db->fetchOne('SELECT statut FROM manche')['statut']);
    },

    'PAR-13 retour au-dessus de 3 joueurs : le compte des 120 s s\'arrête' => function (Client $c) use ($partie, $etat) {
        [$room, $j] = $partie($c);
        $c->db->execute("UPDATE participation SET vu_a = now() - interval '2 minutes' WHERE joueur_id = :b", ['b' => $j[1]['id']]);
        $etat($c, $room, $j[0]);
        assertSame(true, $c->db->fetchOne('SELECT sous_effectif_depuis IS NOT NULL AS ok FROM room')['ok']);
        $etat($c, $room, $j[1]); // Axel revient (son interrogation met à jour sa présence)
        assertSame(true, $c->db->fetchOne('SELECT sous_effectif_depuis IS NULL AS ok FROM room')['ok']);
    },

    'PAR-14 sécurité : non-membre 403, manche inconnue 404, main avant le lancement 409, version qui augmente' => function (Client $c) use ($partie, $etat, $poser) {
        [$room, $j] = $partie($c);
        [$intrus] = $c->register('Intrus');
        $round = $etat($c, $room, $j[0])['round'];

        assertSame(403, $c->send('GET', "/api/rooms/{$room}/hand", token: $intrus)['status']);
        assertSame(403, $c->send('POST', "/api/rooms/{$room}/rounds/{$round['id']}/answers", ['cartes' => [1]], $intrus)['status']);
        assertSame(403, $c->send('POST', "/api/rooms/{$room}/rounds/{$round['id']}/votes", ['propositionId' => 1], $intrus)['status']);
        assertSame(404, $c->send('POST', "/api/rooms/{$room}/rounds/999999/answers", ['cartes' => [1]], $j[1]['token'])['status']);

        [$x] = $c->register('Solo');
        $autre = $c->createRoom($x)['id'];
        $r = $c->send('GET', "/api/rooms/{$autre}/hand", token: $x);
        assertSame([409, 'WRONG_PHASE'], [$r['status'], $r['body']['code']], 'pas de main avant le lancement');

        // Chaque pose augmente la version : les navigateurs savent qu'il faut recharger l'état.
        $v = $etat($c, $room, $j[0])['version'];
        $poser($c, $room, $j[1]);
        $s = $c->send('GET', "/api/rooms/{$room}/state?since={$v}", token: $j[0]['token'])['body'];
        assertSame([true, true], [$s['changed'], $s['version'] > $v]);
        $s = $c->send('GET', "/api/rooms/{$room}/state?since={$s['version']}", token: $j[0]['token'])['body'];
        assertSame(false, $s['changed'], 'rien de neuf : réponse minimale');
    },

    'PAR-15 deux interrogations après l\'échéance ne font avancer la manche qu\'une fois' => function (Client $c) use ($partie, $etat, $poser, $expirer) {
        [$room, $j] = $partie($c);
        $poser($c, $room, $j[1]);
        $expirer($c, $room);
        $etat($c, $room, $j[0]);
        $etat($c, $room, $j[1]);
        $etat($c, $room, $j[2]);
        $round = $etat($c, $room, $j[0])['round'];
        assertSame([1, 'vote'], [$round['numero'], $round['statut']], 'toujours la manche 1, au vote');
        assertSame(1, (int) $c->db->fetchOne('SELECT count(*) AS n FROM manche')['n']);
    },

    'PAR-16 concurrence : une pose attend le verrou de la room, puis voit l\'échéance passée et reçoit TIME_UP' => function (Client $c) use ($partie, $etat, $main) {
        [$room, $j] = $partie($c);
        $round = $etat($c, $room, $j[0])['round'];
        $cartes = array_slice($main($c, $room, $j[1]), 0, $round['carteNoire']['nbTrous']);

        // Une autre connexion (un autre « serveur PHP ») verrouille la room…
        $autre = new Framework\Database\Database(
            sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_NAME') . '_test'),
            (string) getenv('DB_USER'),
            (string) getenv('DB_PASSWORD'),
        );
        $autre->pdo()->beginTransaction();
        $autre->fetchOne('SELECT id FROM room WHERE id = :id FOR UPDATE', ['id' => $room]);

        // …pendant qu'Axel pose depuis un vrai second processus.
        $commande = [PHP_BINARY, __DIR__ . '/requete-enfant.php', 'POST', "/api/rooms/{$room}/rounds/{$round['id']}/answers", json_encode(['cartes' => $cartes]), $j[1]['token']];
        $enfant = proc_open($commande, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes);
        // On vérifie dans PostgreSQL qu'une requête est bien bloquée sur un verrou (3 s au plus).
        $bloquee = false;
        for ($i = 0; $i < 30 && !$bloquee; $i++) {
            usleep(100_000);
            $bloquee = (int) $c->db->fetchOne(
                "SELECT count(*) AS n FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'",
            )['n'] === 1;
        }
        assertSame([true, true], [$bloquee, proc_get_status($enfant)['running']], 'la pose attend le verrou de la room');

        // Pendant l'attente, le minuteur expire. Puis le premier libère le verrou.
        $autre->execute("UPDATE manche SET echeance_a = clock_timestamp() - interval '1 second' WHERE id = :m", ['m' => $round['id']]);
        $autre->pdo()->commit();

        $sortie = stream_get_contents($tubes[1]);
        proc_close($enfant);
        $r = json_decode($sortie, true);
        assertSame([409, 'TIME_UP'], [$r['status'] ?? null, $r['body']['code'] ?? null], 'réponse du second processus : ' . $sortie);
        assertSame(0, (int) $c->db->fetchOne('SELECT count(*) AS n FROM reponse')['n'], 'rien n\'a été enregistré');
    },
];
