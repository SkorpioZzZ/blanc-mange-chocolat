<?php

declare(strict_types=1);

/**
 * Le paquet de cartes (SKO-35, seed 001) : règles d'écriture et copie dans une partie.
 * Un message d'échec cite la carte fautive, pour la corriger directement dans le seed.
 */

/** Lance une partie à 3 joueurs avec ce contenu et rend l'id de la room. */
$lancer = static function (Client $c, array $reglages): int {
    // register() renvoie [jeton, id] : seul le jeton sert ici.
    $jetons = array_map(static fn (string $pseudo): string => $c->register($pseudo)[0], ['Alex', 'Eve', 'Fred']);
    $room = $c->createRoom($jetons[0], $reglages)['id'];
    foreach (array_slice($jetons, 1) as $jeton) {
        $c->send('POST', "/api/rooms/{$room}/join", token: $jeton);
    }
    foreach ($jetons as $jeton) {
        $c->send('PUT', "/api/rooms/{$room}/ready", ['pret' => true], $jeton);
    }
    assertSame(200, $c->send('POST', "/api/rooms/{$room}/start", token: $jetons[0])['status'], 'lancement');

    return $room;
};

/** Textes du paquet pour une couleur, tous contenus confondus. */
$textes = static fn (Client $c, string $couleur): array => array_column(
    $c->db->fetchAll('SELECT texte FROM carte_secours WHERE couleur = :c ORDER BY id', ['c' => $couleur]),
    'texte',
);

/** Nombre de cartes de la partie qui viennent du contenu donné. */
$venantDe = static fn (Client $c, int $room, string $contenu): int => (int) $c->db->fetchOne(
    'SELECT count(*) AS n FROM carte c JOIN carte_secours s ON s.couleur = c.couleur AND s.texte = c.texte
     WHERE c.room_id = :r AND s.contenu = :contenu',
    ['r' => $room, 'contenu' => $contenu],
)['n'];

/** Le même texte sans casse, accents ni ponctuation (règle « sans doublon » du cahier des charges, 4.1). */
$normaliser = static function (string $texte): string {
    $sansAccent = strtr(mb_strtolower($texte), [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe',
    ]);

    return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $sansAccent));
};

return [
    'CAR-01 taille : le paquet classique suffit pour 8 joueurs et 20 manches en Collectif' => function (Client $c) {
        $n = static fn (string $couleur): array => $c->db->fetchOne(
            "SELECT count(*) AS n, avg(nb_trous) AS trous FROM carte_secours WHERE couleur = :c AND contenu = 'classique'",
            ['c' => $couleur],
        );
        $noires = $n('noire');
        // 7 cartes distribuées à chacun, puis chacun repioche ce qu'il a posé (en moyenne : les trous).
        $besoin = (int) ceil(8 * 7 + 19 * 8 * (float) $noires['trous']);
        assertSame(true, (int) $noires['n'] >= 60, 'le seed 002 demande au moins 60 cartes noires');
        assertSame(true, (int) $n('blanche')['n'] >= $besoin, "il faut {$besoin} cartes blanches, il y en a {$n('blanche')['n']}");
    },

    'CAR-02 cartes noires : chaque trou est « ____ », nb_trous exact, pas de « de/à/en » juste avant' => function (Client $c) {
        foreach ($c->db->fetchAll("SELECT texte, nb_trous FROM carte_secours WHERE couleur = 'noire'") as $carte) {
            preg_match_all('/_+/', $carte['texte'], $trous);
            assertSame(array_fill(0, (int) $carte['nb_trous'], '____'), $trous[0], $carte['texte']);
            // « de le facteur », « à les frites » : la phrase serait fausse avec certaines cartes.
            assertSame(0, preg_match('/(?<!\p{L})(de|à|en|d\'|du|au|des|aux|un|une|le|la|les|mon|ma|mes) ?____/iu', $carte['texte']), $carte['texte']);
        }
    },

    'CAR-03 cartes blanches : un article au début, pas de trou ni de point final' => function (Client $c) use ($textes) {
        foreach ($textes($c, 'blanche') as $texte) {
            assertSame(1, preg_match("/^(un|une|des|le|la|les|mon|ma|mes) |^l'/u", $texte), $texte);
            assertSame(0, preg_match('/_|[.!?]$/', $texte), $texte);
        }
    },

    'CAR-04 aucun doublon, même avec une casse, des accents ou une ponctuation différents' => function (Client $c) use ($textes, $normaliser) {
        foreach (['noire', 'blanche'] as $couleur) {
            $cles = array_map($normaliser, $textes($c, $couleur));
            assertSame([], array_values(array_diff_key($cles, array_unique($cles))), "doublons ({$couleur})");
        }
    },

    'CAR-05 une partie classique ne contient aucune carte hard' => function (Client $c) use ($lancer, $venantDe) {
        $room = $lancer($c, []);
        assertSame(0, $venantDe($c, $room, 'hard'));
        assertSame(true, $venantDe($c, $room, 'classique') > 0);
    },

    'CAR-06 une partie hard contient les cartes classiques et les cartes hard' => function (Client $c) use ($lancer, $venantDe) {
        $room = $lancer($c, ['contenu' => 'hard', 'avertissementHardAccepte' => true]);
        foreach (['classique', 'hard'] as $contenu) {
            $total = (int) $c->db->fetchOne('SELECT count(*) AS n FROM carte_secours WHERE contenu = :c', ['c' => $contenu])['n'];
            assertSame(true, $total > 0);
            assertSame($total, $venantDe($c, $room, $contenu), $contenu);
        }
    },

    'CAR-07 recharger le seed retire les anciennes cartes sans toucher une partie en cours' => function (Client $c) use ($lancer) {
        $compter = static fn (string $table): int => (int) $c->db->fetchOne("SELECT count(*) AS n FROM {$table}")['n'];
        $paquet = $compter('carte_secours');
        $lancer($c, []);
        $enJeu = $compter('carte');
        $c->db->execute("INSERT INTO carte_secours (couleur, texte) VALUES ('blanche', 'une carte retirée du fichier')");

        $c->db->pdo()->exec((string) file_get_contents(__DIR__ . '/../database/seeds/001_cartes_secours.sql'));

        assertSame($paquet, $compter('carte_secours'), 'le fichier fait foi');
        assertSame($enJeu, $compter('carte'), 'la partie garde ses cartes');
    },
];
