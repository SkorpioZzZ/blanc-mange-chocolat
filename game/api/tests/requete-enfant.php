<?php

declare(strict_types=1);

/**
 * Processus séparé utilisé par PAR-16 (test de concurrence) : envoie UNE requête à
 * l'application, sur la base de test, et affiche la réponse en JSON.
 *
 *   php requete-enfant.php POST /api/rooms/1/rounds/1/answers '{"cartes":[3]}' <jeton>
 *
 * Un vrai second processus PHP, avec sa propre connexion PostgreSQL : c'est ce qui
 * permet de voir une requête attendre le verrou d'une autre.
 */

use Framework\Database\Database;

require __DIR__ . '/../autoload.php';
require __DIR__ . '/../../../frameworks/php/tests/assert.php';
require __DIR__ . '/Client.php';

[, $method, $uri, $json, $token] = $argv;
$db = new Database(
    sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), getenv('DB_NAME') . '_test'),
    (string) getenv('DB_USER'),
    (string) getenv('DB_PASSWORD'),
);
echo json_encode((new Client($db))->send($method, $uri, json_decode($json, true), $token));
