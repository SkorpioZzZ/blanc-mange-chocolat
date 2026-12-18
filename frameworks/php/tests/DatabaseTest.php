<?php

declare(strict_types=1);

use Framework\Database\Database;

/**
 * Tests sur une vraie base PostgreSQL (variables DB_* de l'environnement).
 * Sans base disponible, ils sont ignorés au lieu d'échouer.
 * Lancement dans Docker : docker compose exec api php frameworks/php/tests/run.php
 */
$connect = static function (): Database {
    if (getenv('DB_HOST') === false) {
        throw new SkipTest('pas de variables DB_*');
    }
    $db = Database::fromEnvironment();
    $db->execute('CREATE TEMPORARY TABLE IF NOT EXISTS t_test (id INT PRIMARY KEY, nom TEXT, version INT NOT NULL DEFAULT 1)');
    $db->execute('TRUNCATE t_test');

    return $db;
};

return [
    'requête préparée : insertion puis lecture' => function () use ($connect) {
        $db = $connect();
        $db->execute('INSERT INTO t_test (id, nom) VALUES (:id, :nom)', ['id' => 1, 'nom' => 'Alex']);

        assertSame(['id' => 1, 'nom' => 'Alex', 'version' => 1], $db->fetchOne('SELECT * FROM t_test WHERE id = :id', ['id' => 1]));
    },

    'une valeur malveillante reste une simple valeur' => function () use ($connect) {
        $db = $connect();
        $db->execute('INSERT INTO t_test (id, nom) VALUES (:id, :nom)', ['id' => 2, 'nom' => "x'); DROP TABLE t_test; --"]);

        assertSame(1, count($db->fetchAll('SELECT id FROM t_test')), 'la table doit toujours exister');
    },

    'fetchOne renvoie null si aucune ligne' => function () use ($connect) {
        assertSame(null, $connect()->fetchOne('SELECT * FROM t_test WHERE id = :id', ['id' => 999]));
    },

    'transaction annulée si une exception survient' => function () use ($connect) {
        $db = $connect();
        try {
            $db->transaction(function (Database $tx) {
                $tx->execute('INSERT INTO t_test (id, nom) VALUES (3, :nom)', ['nom' => 'fantôme']);
                throw new RuntimeException('échec au milieu');
            });
        } catch (RuntimeException) {
        }

        assertSame(null, $db->fetchOne('SELECT * FROM t_test WHERE id = 3'));
    },

    'verrou optimiste : une version dépassée modifie 0 ligne' => function () use ($connect) {
        $db = $connect();
        $db->execute('INSERT INTO t_test (id, nom) VALUES (4, :nom)', ['nom' => 'brouillon']);
        $update = 'UPDATE t_test SET nom = :nom, version = version + 1 WHERE id = 4 AND version = :version';

        assertSame(1, $db->execute($update, ['nom' => 'vote', 'version' => 1]), 'premier client');
        assertSame(0, $db->execute($update, ['nom' => 'vote', 'version' => 1]), 'second client, version périmée');
    },

    'jetons : DatabaseTokenStore sur une colonne TIMESTAMPTZ' => function () use ($connect) {
        $db = $connect();
        $db->execute('CREATE TEMPORARY TABLE IF NOT EXISTS t_jeton (h CHAR(64) PRIMARY KEY, u BIGINT NOT NULL, e TIMESTAMPTZ NOT NULL)');
        $db->execute('TRUNCATE t_jeton');
        $store = new Framework\Auth\DatabaseTokenStore($db, 't_jeton', ['token_hash' => 'h', 'user_id' => 'u', 'expires_at' => 'e']);
        $now = time();

        $store->save(str_repeat('a', 64), 7, $now + 60);
        $store->save(str_repeat('b', 64), 8, $now - 1);

        assertSame(7, $store->find(str_repeat('a', 64), $now));
        assertSame(null, $store->find(str_repeat('b', 64), $now), 'expiré');
        assertSame(1, $store->purgeExpired($now));
    },
];
