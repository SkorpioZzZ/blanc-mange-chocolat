<?php

declare(strict_types=1);

namespace Game\Room;

use Framework\Database\Database;
use Framework\Http\HttpException;
use Game\Partie\MoteurPartie;

/**
 * Règles du lobby et de la salle d'attente (SKO-30), d'après docs/machine-etats.md :
 *
 *   attente ──(≥ 3 joueurs, tous prêts)──▶ prete ──(l'hôte lance)──▶ en_cours
 *      ▲                                     │
 *      └──(un joueur arrive, part ou n'est plus prêt)
 *
 * Le serveur est l'arbitre : chaque méthode vérifie que l'action est permise
 * et lance une HttpException (403, 404, 409) sinon.
 *
 * Concurrence : chaque action se fait dans une transaction qui commence par
 * verrouiller la room (SELECT … FOR UPDATE). Deux actions sur la même room passent
 * donc l'une après l'autre, et chacune voit l'état laissé par la précédente.
 * Exemple : 7 joueurs sur 8, deux nouveaux cliquent en même temps → le premier
 * entre, le second reçoit ROOM_FULL. Chaque changement augmente room.version,
 * que les navigateurs comparent pendant l'interrogation courte.
 */
final class LobbyService
{
    public const MIN_PLAYERS = 3;

    /** Alphabet du code d'invitation (format imposé par la base : ^[A-Z0-9]{6}$). */
    private const CODE_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    public function __construct(
        private readonly Database $db,
        private readonly RoomRepository $rooms,
        private readonly MoteurPartie $moteur,
    ) {
    }

    /**
     * Crée la room, le créateur en devient l'hôte.
     *
     * @param array{nom: string, visibilite: string, mode: string, contenu: string, finType: string, finValeur: int, maxJoueurs: int} $settings
     */
    public function create(int $joueurId, array $settings): int
    {
        // transaction() = « tout ou rien » : si une étape échoue, toutes les précédentes sont
        // annulées. Jamais de room créée sans hôte, par exemple.
        return $this->db->transaction(function () use ($joueurId, $settings): int {
            $this->rooms->lockPlayer($joueurId);
            $this->assertFree($joueurId, null);

            $roomId = $this->rooms->create([...$settings, 'code' => $this->newCode()]);
            $this->rooms->join($roomId, $joueurId, host: true);

            return $roomId;
        });
    }

    /** Rejoindre avec le code d'invitation (rooms publiques et privées). */
    public function joinByCode(int $joueurId, string $code): int
    {
        return $this->db->transaction(function () use ($joueurId, $code): int {
            $this->rooms->lockPlayer($joueurId);
            $room = $this->rooms->lockByCode($code);
            if ($room === null || in_array($room['statut'], ['terminee', 'abandonnee'], true)) {
                throw new HttpException(404, 'INVALID_CODE', 'Aucune room ouverte ne correspond à ce code');
            }

            return $this->enter($room, $joueurId);
        });
    }

    /** Rejoindre depuis le lobby : rooms publiques seulement. */
    public function joinPublic(int $joueurId, int $roomId): int
    {
        return $this->db->transaction(function () use ($joueurId, $roomId): int {
            $this->rooms->lockPlayer($joueurId);
            $room = $this->lockOrFail($roomId);
            if (in_array($room['statut'], ['terminee', 'abandonnee'], true)) {
                throw self::notFound();
            }
            if ($room['visibilite'] !== 'publique' && $this->rooms->membership($roomId, $joueurId) === null) {
                throw new HttpException(403, 'PRIVATE_ROOM', 'Cette room est privée : il faut son code d\'invitation');
            }

            return $this->enter($room, $joueurId);
        });
    }

    public function setReady(int $joueurId, int $roomId, bool $ready): void
    {
        $this->db->transaction(function () use ($joueurId, $roomId, $ready): void {
            $room = $this->lockOrFail($roomId);
            $this->assertMember($roomId, $joueurId);
            if (!in_array($room['statut'], ['attente', 'prete'], true)) {
                throw self::wrongPhase('La partie a déjà commencé');
            }

            $this->rooms->setReady($roomId, $joueurId, $ready);
            $this->refreshWaitingStatus($room);
        });
    }

    public function start(int $joueurId, int $roomId): void
    {
        $this->db->transaction(function () use ($joueurId, $roomId): void {
            $room = $this->lockOrFail($roomId);
            $member = $this->assertMember($roomId, $joueurId);
            if (!$member['est_hote']) {
                throw new HttpException(403, 'NOT_HOST', 'Seul l\'hôte peut lancer la partie');
            }
            if ($room['statut'] !== 'prete') {
                throw self::wrongPhase('La partie se lance quand au moins ' . self::MIN_PLAYERS . ' joueurs sont prêts');
            }

            // en_cours, cartes, mains et première manche : moteur de partie (SKO-31),
            // dans la même transaction (tout ou rien). Le moteur passe la room à en_cours
            // avec update(), qui augmente aussi room.version : au prochain appel à /state,
            // chaque navigateur voit que la version a changé et affiche la partie.
            $this->moteur->demarrer($room);
        });
    }

    public function leave(int $joueurId, int $roomId): void
    {
        $this->db->transaction(function () use ($joueurId, $roomId): void {
            $room = $this->lockOrFail($roomId);
            $member = $this->assertMember($roomId, $joueurId);

            $this->rooms->leave($roomId, $joueurId);
            if ($member['est_hote']) {
                $this->rooms->promoteOldest($roomId);
            }

            $remaining = count($this->rooms->participants($roomId));
            if ($remaining === 0 && in_array($room['statut'], ['attente', 'prete'], true)) {
                // Room vide : plus personne pour la lancer, elle disparaît du lobby.
                $this->rooms->update($roomId, 'abandonnee');
            } elseif (in_array($room['statut'], ['attente', 'prete'], true)) {
                $this->refreshWaitingStatus($room);
            } else {
                // Partie en cours ou finie : on signale seulement le changement.
                // Le passage à « abandonnee » sous 3 joueurs pendant 120 s : MoteurPartie::avancer().
                $this->rooms->update($roomId, $room['statut']);
            }
        });
    }

    /**
     * Room et participation pour l'affichage, après vérification que le joueur en est membre.
     * Avec $touch, met à jour sa présence (appel de GET /state).
     */
    public function view(int $joueurId, int $roomId, bool $touch = false): array
    {
        $room = $this->rooms->find($roomId) ?? throw self::notFound();
        $this->assertMember($roomId, $joueurId);
        if ($touch) {
            $this->rooms->touch($roomId, $joueurId);
        }

        return $room;
    }

    /** Ajoute le joueur à une room déjà verrouillée, après les vérifications communes. */
    private function enter(array $room, int $joueurId): int
    {
        $roomId = (int) $room['id'];

        // Idempotence : un joueur déjà présent qui renvoie la même demande (réseau lent,
        // double clic) n'est pas une erreur, il reçoit simplement la room.
        if ($this->rooms->membership($roomId, $joueurId) !== null) {
            return $roomId;
        }

        // Ordre des vérifications : d'abord le joueur (déjà ailleurs ?), puis la room (lancée ? pleine ?).
        // Le comptage des joueurs est fiable car la room est verrouillée : personne ne peut
        // entrer entre le moment où on compte et le moment où on ajoute le joueur.
        $this->assertFree($joueurId, $roomId);
        if ($room['statut'] === 'en_cours') {
            throw new HttpException(409, 'ROOM_STARTED', 'La partie a déjà commencé');
        }
        if (count($this->rooms->participants($roomId)) >= (int) $room['max_joueurs']) {
            throw new HttpException(409, 'ROOM_FULL', 'La room est complète');
        }

        $this->rooms->join($roomId, $joueurId, host: false);
        // Le nouveau venu n'est pas prêt : une room « prete » repasse « attente ».
        $this->refreshWaitingStatus($room);

        return $roomId;
    }

    /** attente ⇄ prete selon le nombre de joueurs et leur état « prêt ». Augmente toujours la version. */
    private function refreshWaitingStatus(array $room): void
    {
        $players = $this->rooms->participants((int) $room['id']);
        // « Tout le monde est prêt » = la liste des joueurs PAS prêts est vide.
        $allReady = $players !== [] && array_filter($players, static fn ($p) => !$p['est_prete']) === [];
        $statut = count($players) >= self::MIN_PLAYERS && $allReady ? 'prete' : 'attente';

        $this->rooms->update((int) $room['id'], $statut);
    }

    /** Un joueur ne peut être que dans une room active à la fois. */
    private function assertFree(int $joueurId, ?int $exceptRoomId): void
    {
        $current = $this->rooms->activeRoomOf($joueurId);
        if ($current !== null && $current !== $exceptRoomId) {
            throw new HttpException(409, 'ALREADY_IN_ROOM', 'Vous êtes déjà dans une room : quittez-la d\'abord', [
                'roomId' => $current,
            ]);
        }
    }

    private function assertMember(int $roomId, int $joueurId): array
    {
        return $this->rooms->membership($roomId, $joueurId)
            ?? throw new HttpException(403, 'NOT_MEMBER', 'Vous n\'êtes pas membre de cette room');
    }

    private function lockOrFail(int $roomId): array
    {
        return $this->rooms->lock($roomId) ?? throw self::notFound();
    }

    /**
     * Code d'invitation aléatoire. random_int utilise le générateur cryptographique :
     * le code ne peut pas être prédit à partir des précédents. 36^6 ≈ 2,2 milliards de
     * codes, et les essais sont limités en débit sur POST /api/rooms/join.
     */
    private function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while ($this->rooms->codeExists($code));

        return $code;
    }

    private static function notFound(): HttpException
    {
        return new HttpException(404, 'NOT_FOUND', 'Room introuvable');
    }

    private static function wrongPhase(string $message): HttpException
    {
        return new HttpException(409, 'WRONG_PHASE', $message);
    }
}
