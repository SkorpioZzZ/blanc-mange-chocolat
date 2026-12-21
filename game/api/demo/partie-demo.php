<?php

declare(strict_types=1);

/**
 * Démo SKO-31 : joue une partie complète à 3 joueurs contre l'API qui tourne, par de vraies
 * requêtes HTTP, et raconte chaque étape.
 *
 *   docker compose exec api php game/api/demo/partie-demo.php
 *   docker compose exec api php game/api/demo/partie-demo.php http://localhost:8000 collectif
 *
 * Arguments (facultatifs) : adresse de l'API (défaut http://localhost:8000, vue depuis le
 * conteneur api), mode « juge » (défaut) ou « collectif ».
 * La partie se joue en 3 manches, une de chaque type (Classique, Éclair, Éliminatoire).
 * Les joueurs posent et votent tout de suite : seuls les 8 s d'affichage du résultat entre
 * deux manches sont attendus, comme dans le vrai jeu.
 *
 * Crée 3 comptes invités (pseudos au hasard) dans la base de développement, rien d'autre.
 * Avec DEMO_ENREGISTREMENT=fichier.json, enregistre aussi chaque requête et sa réponse
 * (jetons masqués) : de quoi rejouer la partie pas à pas, par exemple dans une page web.
 * Aucune dépendance : seulement les flux HTTP de PHP (pas d'extension curl nécessaire).
 */

$api = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$enregistrement = [];
$joueurs = [];
$mode = $argv[2] ?? 'juge';
if (!in_array($mode, ['juge', 'collectif'], true)) {
    fwrite(STDERR, "Mode inconnu : {$mode} (juge ou collectif)" . PHP_EOL);
    exit(1);
}

/** Envoie une requête JSON et renvoie [statut, corps décodé]. S'arrête net si le statut n'est pas attendu. */
function appel(string $methode, string $chemin, ?array $corps = null, ?string $jeton = null, array $attendus = [200, 201, 204]): array
{
    global $api;
    $entetes = ['Accept: application/json'];
    if ($corps !== null) {
        $entetes[] = 'Content-Type: application/json';
    }
    if ($jeton !== null) {
        $entetes[] = 'Authorization: Bearer ' . $jeton;
    }
    $contexte = stream_context_create(['http' => [
        'method' => $methode,
        'header' => implode("\r\n", $entetes),
        'content' => $corps === null ? '' : json_encode($corps),
        'ignore_errors' => true, // lire aussi le corps des réponses 4xx/5xx
        'timeout' => 10,
    ]]);
    $brut = @file_get_contents($api . $chemin, false, $contexte);
    if ($brut === false) {
        fwrite(STDERR, PHP_EOL . "✗ API injoignable à {$api} : est-elle lancée (docker compose up) ?" . PHP_EOL);
        exit(1);
    }
    preg_match('/^HTTP\/\S+ (\d{3})/', $http_response_header[0] ?? '', $m);
    $statut = (int) ($m[1] ?? 0);
    $json = $brut === '' ? null : json_decode($brut, true);
    global $enregistrement, $joueurs;
    $auteur = null;
    foreach ($joueurs ?? [] as $j) {
        if ($j['jeton'] === $jeton) {
            $auteur = $j['pseudo'];
        }
    }
    $enregistrement[] = [
        'type' => 'http', 'heure' => (new DateTimeImmutable())->format('H:i:s.v'), 'joueur' => $auteur,
        'methode' => $methode, 'chemin' => $chemin, 'corps' => $corps, 'statut' => $statut, 'reponse' => masquer($json),
    ];
    if (!in_array($statut, $attendus, true)) {
        fwrite(STDERR, PHP_EOL . "✗ {$methode} {$chemin} → {$statut} : {$brut}" . PHP_EOL);
        exit(1);
    }

    return [$statut, $json];
}

/** Affiche une ligne de récit (et l'enregistre si DEMO_ENREGISTREMENT est défini). */
function dire(string $texte): void
{
    global $enregistrement;
    echo $texte . PHP_EOL;
    $enregistrement[] = ['type' => 'texte', 'texte' => trim($texte)];
}

function titre(string $texte): void
{
    global $enregistrement;
    echo PHP_EOL . "━━ {$texte} " . str_repeat('━', max(3, 60 - mb_strlen($texte))) . PHP_EOL;
    $enregistrement[] = ['type' => 'etape', 'texte' => $texte];
}

/** Retire les jetons de connexion d'une réponse avant de l'enregistrer : le fichier peut être partagé. */
function masquer(mixed $valeur): mixed
{
    if (!is_array($valeur)) {
        return $valeur;
    }
    foreach ($valeur as $cle => $v) {
        $valeur[$cle] = $cle === 'token' ? '(jeton masqué)' : masquer($v);
    }

    return $valeur;
}

/** La carte noire avec ses trous remplis par les cartes blanches, dans l'ordre. */
function phrase(string $noire, array $blanches): string
{
    foreach ($blanches as $b) {
        $noire = preg_replace('/_{3,}/', '« ' . $b['texte'] . ' »', $noire, 1);
    }

    return $noire;
}

function etat(int $room, string $jeton): array
{
    return appel('GET', "/api/rooms/{$room}/state", jeton: $jeton)[1];
}

// ───────────────────────────────────────────────────────────── 1. joueurs et room
titre('1. Trois joueurs arrivent (comptes invités)');
$joueurs = [];
foreach (['Alice', 'Bruno', 'Chloe'] as $prenom) {
    $pseudo = $prenom . random_int(100, 999);
    [, $s] = appel('POST', '/api/auth/guest', ['pseudo' => $pseudo]);
    $joueurs[$s['joueur']['id']] = ['pseudo' => $pseudo, 'jeton' => $s['token']];
    dire("  {$pseudo} (joueur n° {$s['joueur']['id']})");
}
$ids = array_keys($joueurs);
$hote = $joueurs[$ids[0]];
$nom = fn (int $id) => $joueurs[$id]['pseudo'];

titre('2. Création de la room, les autres la rejoignent');
[, $room] = appel('POST', '/api/rooms', [
    'nom' => 'Démo moteur', 'visibilite' => 'privee', 'mode' => $mode, 'contenu' => 'classique',
    'finType' => 'manches', 'finValeur' => 3, 'maxJoueurs' => 6,
], $hote['jeton']);
$roomId = $room['id'];
dire("  {$hote['pseudo']} crée « {$room['nom']} » (mode {$mode}, 3 manches), code d'invitation {$room['codeInvitation']}");
foreach (array_slice($ids, 1) as $id) {
    appel('POST', '/api/rooms/join', ['code' => $room['codeInvitation']], $joueurs[$id]['jeton']);
    dire("  {$nom($id)} rejoint avec le code");
}

titre('3. Tout le monde est prêt, l\'hôte lance la partie');
foreach ($joueurs as $j) {
    [, $d] = appel('PUT', "/api/rooms/{$roomId}/ready", ['pret' => true], $j['jeton']);
}
dire("  statut de la room : {$d['statut']}");
[, $s] = appel('POST', "/api/rooms/{$roomId}/start", jeton: $hote['jeton']);
dire("  statut de la room : {$s['room']['statut']}");
foreach ($joueurs as $j) {
    $main = appel('GET', "/api/rooms/{$roomId}/hand", jeton: $j['jeton'])[1]['cartes'];
    dire("  main de {$j['pseudo']} : " . count($main) . ' cartes (« ' . $main[0]['texte'] . ' », …)');
}

// ───────────────────────────────────────────────────────────── 2. les manches
$noms = ['classique' => 'Classique', 'eclair' => 'Éclair', 'eliminatoire' => 'Éliminatoire'];
while (true) {
    $s = etat($roomId, $hote['jeton']);
    if ($s['room']['statut'] !== 'en_cours') {
        break;
    }
    $r = $s['round'];
    $reste = (int) round(strtotime($r['phaseEndsAt']) - strtotime($s['serverTime']));
    titre("Manche {$r['numero']} : {$noms[$r['type']]}" . ($r['estDepartage'] ? ' (départage)' : ''));
    dire("  carte noire : {$r['carteNoire']['texte']}");
    dire("  juge : {$nom($r['jugeId'])} · mode de la manche : {$r['modeEffectif']} · pose : {$reste} s au minuteur du serveur");

    // Pose : chaque joueur attendu choisit des cartes de SA main au hasard.
    // Chacun demande sa main avec son propre jeton : le serveur ne lui montre que ses cartes.
    dire(PHP_EOL . '  Pose');
    foreach ($r['poseurs'] as $id) {
        $main = appel('GET', "/api/rooms/{$roomId}/hand", jeton: $joueurs[$id]['jeton'])[1]['cartes'];
        shuffle($main);
        $cartes = array_slice($main, 0, $r['carteNoire']['nbTrous']);
        [, $recu] = appel('POST', "/api/rooms/{$roomId}/rounds/{$r['id']}/answers", ['cartes' => array_column($cartes, 'id')], $joueurs[$id]['jeton']);
        dire("    {$nom($id)} pose (reçu par le serveur à " . substr($recu['recuAt'], 11, 12) . ')');
    }

    // Vote : les propositions sont anonymes, chaque joueur ne voit que « la sienne ».
    $s = etat($roomId, $hote['jeton']);
    dire(PHP_EOL . "  Vote (statut {$s['round']['statut']}, propositions anonymes)");
    foreach ($s['round']['propositions'] as $i => $p) {
        dire('    [' . chr(65 + $i) . '] ' . phrase($s['round']['carteNoire']['texte'], $p['cartes']));
    }
    // Mode Juge : seul le juge choisit. Mode Collectif : tout le monde vote (jamais pour soi).
    $votants = $s['round']['modeEffectif'] === 'juge' ? [$s['round']['jugeId']] : $ids;
    foreach ($votants as $id) {
        $vu = etat($roomId, $joueurs[$id]['jeton'])['round'];
        $possibles = array_values(array_filter($vu['propositions'], static fn ($p) => !$p['estLaMienne']));
        if ($possibles === [] || $vu['statut'] !== 'vote') {
            continue;
        }
        $choix = $possibles[array_rand($possibles)];
        appel('POST', "/api/rooms/{$roomId}/rounds/{$r['id']}/votes", ['propositionId' => $choix['id']], $joueurs[$id]['jeton']);
        $lettre = chr(65 + array_search($choix['id'], array_column($s['round']['propositions'], 'id'), true));
        dire("    {$nom($id)} " . ($vu['modeEffectif'] === 'juge' ? 'choisit' : 'vote pour') . " [{$lettre}]");
    }

    // Résultat : c'est seulement maintenant que le serveur révèle les auteurs.
    $s = etat($roomId, $hote['jeton']);
    $res = $s['dernierResultat'];
    dire(PHP_EOL . '  Résultat (les auteurs sont révélés)');
    foreach ($res['auteurs'] as $a) {
        $marque = $a['propositionId'] === $res['propositionGagnanteId'] ? ($r['type'] === 'eliminatoire' ? '  ← pire carte' : '  ← gagnante') : '';
        dire("    {$nom($a['joueurId'])} : {$a['voix']} voix{$marque}");
    }
    $libelles = ['victoire' => 'victoire', 'bonus_rapidite' => 'bonus de rapidité', 'pire_carte' => 'pire carte'];
    foreach ($res['points'] as $p) {
        dire("    " . sprintf('%+d', $p['points']) . " pour {$nom($p['joueurId'])} ({$libelles[$p['motif']]})");
    }
    if ($res['points'] === []) {
        dire('    aucun point (en Éliminatoire, un joueur à 0 ne descend pas en dessous)');
    }
    dire('    scores : ' . implode(', ', array_map(static fn ($p) => "{$p['joueur']['pseudo']} {$p['score']}", $s['room']['participants'])));

    // Affichage du résultat : on attend la fin du minuteur, en interrogeant chaque seconde
    // comme le ferait le navigateur. C'est une de ces interrogations qui lance la suite.
    if (($s['round']['statut'] ?? null) === 'resultat') {
        $fin = strtotime($s['round']['phaseEndsAt']);
        echo '    manche suivante dans ' . max(0, (int) round($fin - strtotime($s['serverTime']))) . ' s ';
        do {
            sleep(1);
            echo '.';
            $s = etat($roomId, $hote['jeton']);
        } while (($s['round']['id'] ?? null) === $r['id'] && $s['room']['statut'] === 'en_cours');
        echo PHP_EOL;
        $enregistrement[] = ['type' => 'texte', 'texte' => 'Affichage du résultat : 8 s au minuteur du serveur, puis une interrogation lance la manche suivante'];
    }
}

// ───────────────────────────────────────────────────────────── 3. fin
titre('Fin de partie');
$s = etat($roomId, $hote['jeton']);
dire("  statut de la room : {$s['room']['statut']}");
foreach ($s['classementFinal'] ?? [] as $l) {
    dire("  {$l['rang']}. {$l['joueur']['pseudo']} : {$l['score']} point(s)" . ($l['rang'] === 1 ? '  🏆' : ''));
}
$premiers = array_filter($s['classementFinal'] ?? [], static fn ($l) => $l['rang'] === 1);
if (count($premiers) > 1) {
    dire('  Victoire partagée (deux manches de départage annulées).');
}
[$statut, $erreur] = appel('GET', "/api/rooms/{$roomId}/hand", jeton: $hote['jeton'], attendus: [409]);
dire(PHP_EOL . "  Vérification : demander sa main après la fin → {$statut} {$erreur['code']} (refusé par le serveur)");

if (getenv('DEMO_ENREGISTREMENT')) {
    file_put_contents((string) getenv('DEMO_ENREGISTREMENT'), json_encode($enregistrement, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    echo PHP_EOL . 'Enregistrement : ' . getenv('DEMO_ENREGISTREMENT') . ' (' . count($enregistrement) . ' éléments)' . PHP_EOL;
}
