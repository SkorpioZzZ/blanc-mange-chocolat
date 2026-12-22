<?php

declare(strict_types=1);

namespace Game\Journal;

use Framework\Database\Database;
use Framework\Http\HttpException;

/**
 * Journal des actions refusées (CLAUDE.md, section 6 : « une action illégale envoyée
 * directement à l'API est refusée et journalisée »), dans la table journal_action.
 *
 * L'IP est anonymisée avant l'écriture (RGPD) : on garde le réseau, pas la machine.
 *   IPv4 : 203.0.113.57 → 203.0.113.0 (/24)
 *   IPv6 : on garde les 48 premiers bits (/48)
 * La base le vérifie aussi par une contrainte CHECK.
 */
final class JournalActions
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Exécute une action de joueur. Si elle est refusée (403, 409 ou 422), la refuse ET la
     * journalise. L'écriture du journal se fait après l'annulation de la transaction de
     * l'action : sinon le journal serait annulé avec elle.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function guard(int $joueurId, ?int $roomId, string $action, string $ip, callable $work): mixed
    {
        try {
            return $work();
        } catch (HttpException $e) {
            if (in_array($e->status, [403, 409, 422], true)) {
                $this->refuse($joueurId, $roomId, $action, $e->errorCode . ' : ' . $e->getMessage(), $ip);
            }
            throw $e;
        }
    }

    public function refuse(?int $joueurId, ?int $roomId, string $action, string $motif, string $ip): void
    {
        $anonyme = self::anonymize($ip);
        if ($anonyme === null) {
            return; // IP absente ou illisible (ex. ligne de commande) : rien à journaliser proprement
        }

        $this->db->execute(
            'INSERT INTO journal_action (joueur_id, room_id, action, motif, ip_anonymisee)
             VALUES (:joueur, :room, :action, :motif, :ip)',
            ['joueur' => $joueurId, 'room' => $roomId, 'action' => $action, 'motif' => mb_substr($motif, 0, 200), 'ip' => $anonyme],
        );
    }

    public static function anonymize(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        $binary = (string) inet_pton($ip);

        // inet_pton transforme le texte « 203.0.113.57 » en 4 octets bruts.
        // 4 octets = IPv4 : on garde 3 octets. 16 octets = IPv6 : on garde 6 octets (48 bits).
        // Les octets retirés sont remplacés par des zéros, puis inet_ntop refait le texte.
        $kept = strlen($binary) === 4 ? 3 : 6;

        return (string) inet_ntop(substr($binary, 0, $kept) . str_repeat("\0", strlen($binary) - $kept));
    }
}
