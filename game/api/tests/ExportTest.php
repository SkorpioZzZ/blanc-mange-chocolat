<?php

declare(strict_types=1);

use Game\App;

/** SKO-51 : export RGPD des données d'un joueur. */

$exporter = static fn (Client $c, string $token): array => $c->send('GET', '/api/me/export', token: $token);

/**
 * Une manche complète jouée par l'API en mode Juge : Alex (juge), Axel et Aatish posent, Alex choisit Axel.
 * Renvoie [roomId, jetons, ids], rangés par pseudo.
 */
$partie = static function (Client $c): array {
    $jetons = $ids = [];
    foreach (['Alex', 'Axel', 'Aatish'] as $pseudo) {
        [$jetons[$pseudo], $ids[$pseudo]] = $c->register($pseudo);
    }
    $room = $c->createRoom($jetons['Alex'])['id'];
    foreach (['Axel', 'Aatish'] as $pseudo) {
        $c->send('POST', "/api/rooms/{$room}/join", token: $jetons[$pseudo]);
    }
    foreach ($jetons as $jeton) {
        $c->send('PUT', "/api/rooms/{$room}/ready", ['pret' => true], $jeton);
    }
    assertSame(200, $c->send('POST', "/api/rooms/{$room}/start", token: $jetons['Alex'])['status']);

    $manche = $c->send('GET', "/api/rooms/{$room}/state", token: $jetons['Alex'])['body']['round'];
    foreach (['Axel', 'Aatish'] as $pseudo) {
        $main = $c->send('GET', "/api/rooms/{$room}/hand", token: $jetons[$pseudo])['body']['cartes'];
        $cartes = array_slice(array_column($main, 'id'), 0, $manche['carteNoire']['nbTrous']);
        assertSame(201, $c->send('POST', "/api/rooms/{$room}/rounds/{$manche['id']}/answers", ['cartes' => $cartes], $jetons[$pseudo])['status']);
    }
    $choix = $c->db->fetchOne(
        'SELECT r.id FROM reponse r JOIN participation p ON p.id = r.participation_id WHERE p.joueur_id = :j',
        ['j' => $ids['Axel']],
    )['id'];
    assertSame(201, $c->send('POST', "/api/rooms/{$room}/rounds/{$manche['id']}/votes", ['propositionId' => $choix], $jetons['Alex'])['status']);

    return [$room, $jetons, $ids];
};

return [
    'EXP-01 sans jeton → 401' => function (Client $c) {
        assertSame(401, $c->send('GET', '/api/me/export')['status']);
    },

    'EXP-02 compte neuf : profil, date d\'inscription, une session, listes vides ; fichier à télécharger, sans cache' => function (Client $c) use ($exporter) {
        [$token, $id] = $c->register('Alex');
        $r = $exporter($c, $token);
        assertSame(200, $r['status']);
        $b = $r['body'];
        assertSame([$id, 'Alex', false], [$b['profile']['id'], $b['profile']['pseudo'], $b['profile']['invite']]);
        assertSame(true, abs(strtotime($b['profile']['inscritAt']) - time()) < 10, 'heure UTC juste');
        assertSame(1, count($b['sessions']));
        foreach (['participations', 'history', 'cartesRecues', 'propositions', 'votes', 'manchesJugees', 'points', 'messages', 'signalements', 'actionsRefusees'] as $liste) {
            assertSame([], $b[$liste], $liste);
        }
        assertSame('attachment; filename="mes-donnees.json"', $r['headers']['Content-Disposition']);
        assertSame('no-store', $r['headers']['Cache-Control']);
    },

    'EXP-03 après une manche : cartes, proposition, points, message, signalement et action refusée du joueur' => function (Client $c) use ($partie, $exporter) {
        [$room, $jetons] = $partie($c);
        $c->send('POST', "/api/rooms/{$room}/messages", ['texte' => 'Bien joué <3'], $jetons['Axel']);
        $c->send('POST', "/api/rooms/{$room}/messages", ['texte' => ''], $jetons['Axel']); // refusé, donc journalisé
        $carte = $c->db->fetchOne('SELECT id, texte FROM carte WHERE room_id = :r ORDER BY id LIMIT 1', ['r' => $room]);
        assertSame(201, $c->send('POST', "/api/cards/{$carte['id']}/reports", ['motif' => 'autre'], $jetons['Axel'])['status']);

        $b = $exporter($c, $jetons['Axel'])['body'];
        assertSame([[$room, 'en_cours', false, null]], array_map(static fn ($p) => [$p['roomId'], $p['statut'], $p['hote'], $p['partiAt']], $b['participations']));
        assertSame(7, count($b['cartesRecues']));
        // Les cartes de la proposition sont les premières de la main, dans l'ordre des trous.
        $prop = $b['propositions'][0];
        assertSame(array_slice(array_column($b['cartesRecues'], 'texte'), 0, count($prop['cartes'])), $prop['cartes']);
        assertSame([$room, 1], [$prop['roomId'], $prop['manche']]);
        assertSame('victoire', $b['points'][0]['motif']);
        assertSame(['Bien joué <3'], array_column($b['messages'], 'texte'));
        assertSame([[$carte['id'], $carte['texte'], 'autre', 'ouvert']], array_map(static fn ($s) => [$s['carteId'], $s['carte'], $s['motif'], $s['statut']], $b['signalements']));
        assertSame([['chat.send', '203.0.113.0']], array_map(static fn ($a) => [$a['action'], $a['ipAnonymisee']], $b['actionsRefusees']));
        assertSame([[], []], [$b['votes'], $b['manchesJugees']], 'Axel n\'a ni voté ni jugé');
        assertSame([], $b['history'], 'partie pas terminée');

        // Le juge, lui, a un vote et une manche jugée, mais aucune proposition.
        $juge = $exporter($c, $jetons['Alex'])['body'];
        assertSame([$prop['cartes']], array_column($juge['votes'], 'cartes'));
        assertSame([1], array_column($juge['manchesJugees'], 'manche'));
        assertSame([], $juge['propositions']);
    },

    'EXP-04 confidentialité : rien sur les autres joueurs, ni mot de passe, ni jeton' => function (Client $c) use ($partie, $exporter) {
        [$room, $jetons, $ids] = $partie($c);
        $c->send('POST', "/api/rooms/{$room}/messages", ['texte' => 'secret de Aatish'], $jetons['Aatish']);
        $c->db->execute("UPDATE room SET statut = 'terminee', terminee_a = now()");

        foreach (['Alex', 'Axel'] as $moi) {
            $b = $exporter($c, $jetons[$moi])['body'];
            assertSame([[$room, 3]], array_map(static fn ($h) => [$h['roomId'], $h['joueurs']], $b['history']));
            $json = json_encode($b, JSON_UNESCAPED_UNICODE);
            foreach (array_diff(['Alex', 'Axel', 'Aatish'], [$moi]) as $autre) {
                assertSame(false, str_contains($json, $autre), "{$autre} visible dans l'export de {$moi}");
            }
            $secrets = $c->db->fetchOne(
                'SELECT j.mot_de_passe_hash, s.jeton_hash FROM joueur j JOIN session s ON s.joueur_id = j.id WHERE j.id = :id',
                ['id' => $ids[$moi]],
            );
            foreach ([...$secrets, $jetons[$moi]] as $secret) {
                assertSame(false, str_contains(json_encode($b, JSON_UNESCAPED_SLASHES), $secret), 'secret exporté');
            }
        }
    },

    'EXP-05 débit : 429 au-delà de la limite, comptée par joueur' => function (Client $c) use ($exporter) {
        [$alex] = $c->register('Alex');
        [$axel] = $c->register('Axel');
        for ($i = 0; $i < App::EXPORT_LIMIT; $i++) {
            assertSame(200, $exporter($c, $alex)['status']);
        }
        assertSame(429, $exporter($c, $alex)['status']);
        assertSame(200, $exporter($c, $axel)['status']);
    },

    'EXP-06 garde-fou : toute table reliée à un joueur est connue de l\'export' => function (Client $c) {
        // Une nouvelle table reliée à joueur ou à participation fait échouer ce test : il faut
        // alors l'ajouter à ExportRepository, puis à cette liste. Limite : il ne voit pas une
        // nouvelle colonne, ni une table sans clé étrangère (webhook_envoi, registre écart E10).
        $tables = $c->db->fetchAll(
            "SELECT DISTINCT conrelid::regclass::text AS nom FROM pg_constraint
             WHERE contype = 'f' AND confrelid IN ('joueur'::regclass, 'participation'::regclass) ORDER BY nom",
        );
        assertSame(
            ['journal_action', 'main_carte', 'manche', 'message', 'participation', 'reponse', 'score', 'session', 'signalement', 'vote'],
            array_column($tables, 'nom'),
        );
    },
];
