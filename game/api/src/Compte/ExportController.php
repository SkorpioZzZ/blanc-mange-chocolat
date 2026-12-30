<?php

declare(strict_types=1);

namespace Game\Compte;

use Framework\Auth\AuthMiddleware;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Game\Partie\MoteurPartie;

/**
 * GET /api/me/export : le joueur télécharge toutes ses données en JSON (SKO-51).
 *
 * Droits d'accès et de portabilité (RGPD, articles 15 et 20). Séparé de CompteController :
 * l'export lit presque toutes les tables du jeu, pas seulement le compte.
 */
final class ExportController
{
    public function __construct(
        private readonly JoueurRepository $joueurs,
        private readonly ExportRepository $export,
    ) {
    }

    public function export(Request $request): Response
    {
        // L'identifiant vient du jeton, jamais de l'URL : impossible de demander l'export d'un autre.
        $id = (int) $request->attribute(AuthMiddleware::USER_ID);

        return Response::json($this->export->photo(fn (): array => $this->donnees($id)))
            // « attachment » : ouvert dans un navigateur, le fichier est téléchargé au lieu d'être affiché.
            ->withHeader('Content-Disposition', 'attachment; filename="mes-donnees.json"')
            // Données personnelles : aucun cache (navigateur, proxy) ne doit en garder une copie.
            ->withHeader('Cache-Control', 'no-store');
    }

    /** Schéma DataExport de l'OpenAPI. */
    private function donnees(int $id): array
    {
        // Compte supprimé entre la vérification du jeton et cette lecture : même réponse que GET /api/me.
        $joueur = $this->joueurs->find($id);
        if ($joueur === null || $joueur['pseudo'] === JoueurRepository::PSEUDO_SUPPRIME) {
            throw new HttpException(401, 'UNAUTHENTICATED', 'Session expirée ou invalide');
        }

        // Chaque champ est nommé un par un. Renvoyer les lignes SQL telles quelles serait plus court,
        // mais une colonne ajoutée plus tard (un secret, par exemple) partirait toute seule dans l'export.
        return [
            'exporteAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'profile' => [
                ...$joueur,
                'inscritAt' => MoteurPartie::iso($this->export->inscritLe($id)),
                'stats' => $this->joueurs->stats($id),
            ],
            'sessions' => array_map(static fn (array $s) => [
                'creeAt' => MoteurPartie::iso($s['cree_a']),
                'expireAt' => MoteurPartie::iso($s['expire_a']),
            ], $this->export->sessions($id)),
            'participations' => array_map(static fn (array $p) => [
                'roomId' => (int) $p['room_id'],
                'nom' => $p['nom'],
                'statut' => $p['statut'],
                'hote' => $p['est_hote'],
                'pret' => $p['est_prete'],
                'rejointAt' => MoteurPartie::iso($p['rejoint_a']),
                'partiAt' => MoteurPartie::iso($p['parti_a']),
                'vuAt' => MoteurPartie::iso($p['vu_a']),
            ], $this->export->participations($id)),
            'history' => array_map(static fn (array $h) => [
                'roomId' => (int) $h['room_id'],
                'nom' => $h['nom'],
                'termineeAt' => MoteurPartie::iso($h['terminee_a']),
                'mode' => $h['mode'],
                'rang' => (int) $h['rang'],
                'score' => (int) $h['total'],
                'joueurs' => (int) $h['joueurs'],
            ], $this->export->historique($id)),
            'cartesRecues' => array_map(static fn (array $c) => [
                'roomId' => (int) $c['room_id'],
                'texte' => $c['texte'],
                'recueAt' => MoteurPartie::iso($c['recue_a']),
            ], $this->export->cartesRecues($id)),
            'propositions' => array_map(static fn (array $cartes) => [
                'roomId' => (int) $cartes[0]['room_id'],
                'manche' => (int) $cartes[0]['numero'],
                'carteNoire' => $cartes[0]['carte_noire'],
                'cartes' => array_column($cartes, 'carte_blanche'),
                'recueAt' => MoteurPartie::iso($cartes[0]['recue_a']),
            ], self::grouper($this->export->propositions($id))),
            'votes' => array_map(static fn (array $cartes) => [
                'roomId' => (int) $cartes[0]['room_id'],
                'manche' => (int) $cartes[0]['numero'],
                'cartes' => array_column($cartes, 'carte_blanche'),
                'recuAt' => MoteurPartie::iso($cartes[0]['recu_a']),
            ], self::grouper($this->export->votes($id))),
            'manchesJugees' => array_map(static fn (array $m) => [
                'roomId' => (int) $m['room_id'],
                'manche' => (int) $m['numero'],
                'debutAt' => MoteurPartie::iso($m['cree_a']),
            ], $this->export->manchesJugees($id)),
            'points' => array_map(static fn (array $p) => [
                'roomId' => (int) $p['room_id'],
                'manche' => (int) $p['numero'],
                'motif' => $p['motif'],
                'points' => (int) $p['points'],
            ], $this->export->points($id)),
            'messages' => array_map(static fn (array $m) => [
                'id' => (int) $m['id'],
                'roomId' => (int) $m['room_id'],
                'texte' => $m['texte'],
                'creeAt' => MoteurPartie::iso($m['cree_a']),
            ], $this->export->messages($id)),
            'signalements' => array_map(static fn (array $s) => [
                'carteId' => $s['carte_id'],
                'carte' => $s['carte'],
                'reponseId' => $s['reponse_id'],
                'motif' => $s['motif'],
                'statut' => $s['statut'],
                'creeAt' => MoteurPartie::iso($s['cree_a']),
                'traiteAt' => MoteurPartie::iso($s['traite_a']),
            ], $this->export->signalements($id)),
            'actionsRefusees' => array_map(static fn (array $a) => [
                'roomId' => $a['room_id'],
                'action' => $a['action'],
                'motif' => $a['motif'],
                'ipAnonymisee' => $a['ip'],
                'creeAt' => MoteurPartie::iso($a['cree_a']),
            ], $this->export->actionsRefusees($id)),
        ];
    }

    /**
     * Regroupe les lignes SQL qui ont le même « id » : une proposition de 2 cartes arrive en 2 lignes.
     *
     * @param list<array<string, mixed>> $lignes
     * @return list<list<array<string, mixed>>>
     */
    private static function grouper(array $lignes): array
    {
        $groupes = [];
        foreach ($lignes as $ligne) {
            $groupes[$ligne['id']][] = $ligne;
        }

        // array_values : sans lui, les clés 12, 57… donneraient un objet JSON au lieu d'une liste.
        return array_values($groupes);
    }
}
