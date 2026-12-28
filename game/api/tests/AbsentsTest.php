<?php

declare(strict_types=1);

/**
 * Salle d'attente : un joueur absent (aucun appel à /state depuis 60 s, onglet fermé)
 * ne bloque plus le lancement. Il est retiré seulement quand l'hôte lance.
 */

/** Rend un joueur « absent » : son dernier signe de vie date de plus de 60 s. */
$absent = static fn (Client $c, int $joueurId) => $c->db->execute(
    "UPDATE participation SET vu_a = now() - interval '61 seconds' WHERE joueur_id = :j",
    ['j' => $joueurId],
);

/** Room de 4 joueurs (Alex hôte), et leurs [jeton, id]. */
$salle = static function (Client $c): array {
    $j = [];
    foreach (['Alex', 'Axel', 'Aatish', 'Eve'] as $pseudo) {
        $j[$pseudo] = $c->register($pseudo);
    }
    $id = $c->createRoom($j['Alex'][0])['id'];
    foreach (['Axel', 'Aatish', 'Eve'] as $pseudo) {
        $c->send('POST', "/api/rooms/{$id}/join", token: $j[$pseudo][0]);
    }

    return [$id, $j];
};

return [
    'ABS-01 un absent pas prêt ne bloque plus : les 3 connectés prêts → la room passe « prete »' => function (Client $c) use ($absent, $salle) {
        [$id, $j] = $salle($c);
        foreach (['Alex', 'Axel', 'Aatish'] as $p) {
            $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $j[$p][0]);
        }
        assertSame('attente', $c->send('GET', "/api/rooms/{$id}", token: $j['Alex'][0])['body']['statut'], 'Eve est là et pas prête');

        $absent($c, $j['Eve'][1]); // Eve ferme son onglet
        $r = $c->send('GET', "/api/rooms/{$id}/state", token: $j['Alex'][0]);
        assertSame('prete', $r['body']['room']['statut']);
        assertSame(4, $r['body']['room']['joueurs'], 'Eve est encore dans la salle, affichée déconnectée');
    },

    'ABS-02 au lancement, les absents sont retirés ; la partie se joue avec les présents' => function (Client $c) use ($absent, $salle) {
        [$id, $j] = $salle($c);
        foreach (['Alex', 'Axel', 'Aatish'] as $p) {
            $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $j[$p][0]);
        }
        $absent($c, $j['Eve'][1]);

        $r = $c->send('POST', "/api/rooms/{$id}/start", token: $j['Alex'][0]);
        assertSame(200, $r['status'], json_encode($r['body']));
        assertSame('en_cours', $r['body']['room']['statut']);
        assertSame(3, $r['body']['room']['joueurs']);

        // Eve revient : elle n'est plus membre, le front la renvoie au salon.
        $r = $c->send('GET', "/api/rooms/{$id}/state", token: $j['Eve'][0]);
        assertSame(403, $r['status']);
        assertSame('NOT_MEMBER', $r['body']['code']);
        assertSame('ROOM_STARTED', $c->send('POST', "/api/rooms/{$id}/join", token: $j['Eve'][0])['body']['code']);
        assertSame(201, $c->send('POST', '/api/rooms', ['nom' => 'Revanche', 'visibilite' => 'publique', 'mode' => 'juge', 'contenu' => 'classique', 'finType' => 'manches', 'finValeur' => 3, 'maxJoueurs' => 6], $j['Eve'][0])['status'], 'elle est libre de jouer ailleurs');
    },

    'ABS-03 un joueur qui revient avant le lancement retrouve sa place et bloque de nouveau s\'il n\'est pas prêt' => function (Client $c) use ($absent, $salle) {
        [$id, $j] = $salle($c);
        foreach (['Alex', 'Axel', 'Aatish'] as $p) {
            $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $j[$p][0]);
        }
        $absent($c, $j['Eve'][1]);
        assertSame('prete', $c->send('GET', "/api/rooms/{$id}/state", token: $j['Alex'][0])['body']['room']['statut']);

        $r = $c->send('GET', "/api/rooms/{$id}/state", token: $j['Eve'][0]); // Eve revient sur l'onglet
        assertSame(200, $r['status']);
        assertSame('attente', $r['body']['room']['statut']);
        assertSame(409, $c->send('POST', "/api/rooms/{$id}/start", token: $j['Alex'][0])['status']);
    },

    'ABS-04 hôte absent : le joueur connecté arrivé le plus tôt devient hôte et peut lancer' => function (Client $c) use ($absent, $salle) {
        [$id, $j] = $salle($c);
        foreach (['Axel', 'Aatish', 'Eve'] as $p) {
            $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $j[$p][0]);
        }
        $absent($c, $j['Alex'][1]);

        $r = $c->send('GET', "/api/rooms/{$id}/state", token: $j['Eve'][0]);
        assertSame($j['Axel'][1], $r['body']['room']['hoteId'], 'Axel est arrivé juste après Alex');
        assertSame('prete', $r['body']['room']['statut']);
        assertSame(true, isset($c->send('GET', "/api/rooms/{$id}", token: $j['Axel'][0])['body']['codeInvitation']), 'le nouvel hôte reçoit le code');

        assertSame(403, $c->send('POST', "/api/rooms/{$id}/start", token: $j['Eve'][0])['status'], 'toujours réservé à l\'hôte');
        $r = $c->send('POST', "/api/rooms/{$id}/start", token: $j['Axel'][0]);
        assertSame(200, $r['status']);
        assertSame(3, $r['body']['room']['joueurs'], 'Alex, absent, est retiré');
    },

    'ABS-05 moins de 3 connectés : pas de lancement, même si tous les connectés sont prêts' => function (Client $c) use ($absent, $salle) {
        [$id, $j] = $salle($c);
        foreach (['Alex', 'Axel'] as $p) {
            $c->send('PUT', "/api/rooms/{$id}/ready", ['pret' => true], $j[$p][0]);
        }
        $absent($c, $j['Aatish'][1]);
        $absent($c, $j['Eve'][1]);

        assertSame('attente', $c->send('GET', "/api/rooms/{$id}/state", token: $j['Alex'][0])['body']['room']['statut']);
        assertSame('WRONG_PHASE', $c->send('POST', "/api/rooms/{$id}/start", token: $j['Alex'][0])['body']['code']);
    },

    'ABS-06 la présence seule ne change pas la version tant que rien ne bouge' => function (Client $c) use ($absent, $salle) {
        [$id, $j] = $salle($c);
        $v = $c->send('GET', "/api/rooms/{$id}/state", token: $j['Alex'][0])['body']['version'];
        $r = $c->send('GET', "/api/rooms/{$id}/state?since={$v}", token: $j['Axel'][0]);
        assertSame(false, $r['body']['changed']);

        $absent($c, $j['Alex'][1]); // l'hôte part : là, la version change
        $r = $c->send('GET', "/api/rooms/{$id}/state?since={$v}", token: $j['Axel'][0]);
        assertSame(true, $r['body']['changed']);
    },
];
