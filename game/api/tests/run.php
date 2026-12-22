<?php

declare(strict_types=1);

/**
 * Tests de l'API du jeu, contre une vraie base PostgreSQL.
 *
 *   docker compose exec api php game/api/tests/run.php
 *
 * Sécurité des données : les tests n'utilisent JAMAIS la base de développement.
 * Ils travaillent dans une base séparée « <DB_NAME>_test » (créée si besoin, migrations
 * rejouées à chaque lancement) et la vident avant chaque test.
 *
 * Chaque fichier *Test.php renvoie un tableau « nom du test => fonction(Client) ».
 * Même format que frameworks/php/tests/run.php, dont on réutilise les assertions.
 */

use Framework\Database\Database;

require __DIR__ . '/../autoload.php';
require __DIR__ . '/../../../frameworks/php/tests/assert.php';
require __DIR__ . '/Client.php';

foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $name) {
    if (getenv($name) === false) {
        fwrite(STDERR, "Variable {$name} manquante : lancer les tests dans Docker (docker compose exec api …)" . PHP_EOL);
        exit(1);
    }
}

$dsn = static fn (string $base) => sprintf('pgsql:host=%s;port=%s;dbname=%s', getenv('DB_HOST'), getenv('DB_PORT'), $base);
$testBase = getenv('DB_NAME') . '_test';

// 1. Créer la base de test si elle n'existe pas (CREATE DATABASE ne peut pas être préparé :
//    le nom est vérifié par une expression régulière avant d'être inséré dans le SQL).
if (preg_match('/^[a-z_][a-z0-9_]*$/', $testBase) !== 1) {
    fwrite(STDERR, "Nom de base invalide : {$testBase}" . PHP_EOL);
    exit(1);
}
$admin = new Database($dsn((string) getenv('DB_NAME')), (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'));
if ($admin->fetchOne('SELECT 1 FROM pg_database WHERE datname = :nom', ['nom' => $testBase]) === null) {
    $admin->execute("CREATE DATABASE {$testBase}");
}

// 2. Repartir d'un schéma vide et rejouer toutes les migrations, dans l'ordre.
$db = new Database($dsn($testBase), (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'));
$db->pdo()->exec('DROP SCHEMA public CASCADE; CREATE SCHEMA public;');
foreach (glob(__DIR__ . '/../database/migrations/*.sql') as $migration) {
    $db->pdo()->exec((string) file_get_contents($migration));
}

// 3. Lancer les tests, chacun sur une base vide.
$passed = 0;
$failed = 0;

foreach (glob(__DIR__ . '/*Test.php') as $file) {
    $tests = require $file;
    echo basename($file) . PHP_EOL;

    foreach ($tests as $name => $test) {
        $db->pdo()->exec('TRUNCATE joueur, room, webhook_envoi RESTART IDENTITY CASCADE');
        try {
            $test(new Client($db));
            $passed++;
            echo "  ✓ {$name}" . PHP_EOL;
        } catch (Throwable $e) {
            $failed++;
            echo "  ✗ {$name}" . PHP_EOL . '      ' . $e->getMessage() . PHP_EOL;
        }
    }
}

echo PHP_EOL . "{$passed} réussi(s), {$failed} échoué(s)" . PHP_EOL;
exit($failed > 0 ? 1 : 0);
