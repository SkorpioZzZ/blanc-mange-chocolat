<?php

declare(strict_types=1);

// Point d'entrée TEMPORAIRE : vérifie seulement que PHP répond et joint la base.
// Il sera remplacé par le routeur du framework PHP (frameworks/php).

header('Content-Type: application/json; charset=utf-8');

$dsn = sprintf(
    'pgsql:host=%s;port=%s;dbname=%s',
    getenv('DB_HOST'),
    getenv('DB_PORT'),
    getenv('DB_NAME'),
);

try {
    $pdo = new PDO($dsn, getenv('DB_USER'), getenv('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $version = $pdo->query('SHOW server_version')->fetchColumn();
    echo json_encode(['status' => 'ok', 'php' => PHP_VERSION, 'postgres' => $version]);
} catch (PDOException) {
    // Ne jamais renvoyer le message brut : il peut contenir l'hôte ou l'utilisateur.
    http_response_code(503);
    echo json_encode(['code' => 'DB_UNAVAILABLE', 'message' => 'Base de données injoignable', 'details' => []]);
}
