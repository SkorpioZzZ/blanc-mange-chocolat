<?php

declare(strict_types=1);

namespace Framework\Auth;

use Framework\Database\Database;

/**
 * Jetons stockés en base, dans une table dont le nom et les colonnes sont
 * configurables (l'application peut nommer son schéma comme elle veut).
 *
 * Table attendue (noms par défaut) :
 *
 *   CREATE TABLE auth_token (
 *       token_hash CHAR(64) PRIMARY KEY,
 *       user_id    BIGINT NOT NULL REFERENCES <comptes> ON DELETE CASCADE,
 *       expires_at TIMESTAMPTZ NOT NULL,
 *       created_at TIMESTAMPTZ NOT NULL DEFAULT now()
 *   );
 *   CREATE INDEX ON auth_token (expires_at);
 *
 * Les noms de table et de colonnes ne peuvent pas passer par une requête préparée
 * (seules les VALEURS le peuvent) : ils sont donc vérifiés par une expression
 * régulière stricte avant d'être insérés dans le SQL.
 */
final class DatabaseTokenStore implements TokenStore
{
    private const DEFAULT_COLUMNS = [
        'token_hash' => 'token_hash',
        'user_id' => 'user_id',
        'expires_at' => 'expires_at',
    ];

    private readonly string $table;

    /** @var array{token_hash: string, user_id: string, expires_at: string} */
    private readonly array $columns;

    /**
     * @param array<string, string> $columns correspondance nom logique => nom réel,
     *        ex. ['token_hash' => 'jeton_hash', 'user_id' => 'compte_id', 'expires_at' => 'expire_a']
     */
    public function __construct(
        private readonly Database $db,
        string $table = 'auth_token',
        array $columns = [],
    ) {
        $unknown = array_diff_key($columns, self::DEFAULT_COLUMNS);
        if ($unknown !== []) {
            throw new \InvalidArgumentException('Colonne inconnue : ' . implode(', ', array_keys($unknown)));
        }

        $this->table = self::identifier($table);
        $this->columns = array_map(self::identifier(...), [...self::DEFAULT_COLUMNS, ...$columns]);
    }

    public function save(string $tokenHash, int|string $userId, int $expiresAt): void
    {
        ['token_hash' => $hash, 'user_id' => $user, 'expires_at' => $expires] = $this->columns;

        $this->db->execute(
            "INSERT INTO {$this->table} ({$hash}, {$user}, {$expires}) VALUES (:hash, :user, :expires)",
            ['hash' => $tokenHash, 'user' => $userId, 'expires' => self::timestamp($expiresAt)],
        );
    }

    public function find(string $tokenHash, int $now): int|string|null
    {
        ['token_hash' => $hash, 'user_id' => $user, 'expires_at' => $expires] = $this->columns;

        $row = $this->db->fetchOne(
            "SELECT {$user} AS user_id FROM {$this->table} WHERE {$hash} = :hash AND {$expires} > :now",
            ['hash' => $tokenHash, 'now' => self::timestamp($now)],
        );

        return $row['user_id'] ?? null;
    }

    public function delete(string $tokenHash): void
    {
        $this->db->execute(
            "DELETE FROM {$this->table} WHERE {$this->columns['token_hash']} = :hash",
            ['hash' => $tokenHash],
        );
    }

    public function purgeExpired(int $now): int
    {
        return $this->db->execute(
            "DELETE FROM {$this->table} WHERE {$this->columns['expires_at']} <= :now",
            ['now' => self::timestamp($now)],
        );
    }

    /** Date au format ISO 8601 en UTC, comprise par PostgreSQL pour une colonne TIMESTAMPTZ. */
    private static function timestamp(int $unix): string
    {
        return gmdate('Y-m-d H:i:s', $unix) . '+00:00';
    }

    private static function identifier(string $name): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $name) !== 1) {
            throw new \InvalidArgumentException("Nom SQL invalide : {$name}");
        }

        return $name;
    }
}
