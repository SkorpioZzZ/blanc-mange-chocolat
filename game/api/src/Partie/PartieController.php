<?php

declare(strict_types=1);

namespace Game\Partie;

use Framework\Auth\AuthMiddleware;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Middleware\JsonBodyMiddleware;
use Framework\Validation\Validator;
use Game\Journal\JournalActions;

/**
 * Routes de la partie (SKO-31), conformes à docs/openapi.yaml :
 *
 *   GET  /api/rooms/{id}/hand                       ma main                         200
 *   POST /api/rooms/{id}/rounds/{roundId}/answers   poser ma proposition            201, ou 200 si renvoi identique
 *   POST /api/rooms/{id}/rounds/{roundId}/votes     voter / choisir (juge)          201, ou 200 si renvoi identique
 *
 * L'état de la partie se lit par GET /api/rooms/{id}/state (RoomController + PartieVue).
 * Toute action refusée (403, 409, 422) est journalisée.
 */
final class PartieController
{
    public function __construct(
        private readonly MoteurPartie $moteur,
        private readonly Validator $validator,
        private readonly JournalActions $journal,
    ) {
    }

    public function hand(Request $request): Response
    {
        $roomId = self::roomId($request);
        $cartes = $this->journal->guard(self::userId($request), $roomId, 'partie.hand', $request->ip,
            fn () => $this->moteur->main(self::userId($request), $roomId));

        return Response::json(['cartes' => $cartes]);
    }

    public function answer(Request $request): Response
    {
        $data = $this->validator->validate(self::body($request), ['cartes' => 'required|array|between:1,3']);
        $cartes = $data['cartes'];
        if (!array_is_list($cartes) || array_filter($cartes, static fn ($id) => !is_int($id)) !== []) {
            throw new HttpException(422, 'VALIDATION_FAILED', 'Certaines données sont invalides', [
                'fields' => ['cartes' => ['doit être une liste d\'identifiants entiers']],
            ]);
        }

        $roomId = self::roomId($request);
        [$recu, $cree] = $this->journal->guard(self::userId($request), $roomId, 'partie.answer', $request->ip,
            fn () => $this->moteur->poser(self::userId($request), $roomId, self::roundId($request), $cartes));

        return Response::json($recu, $cree ? 201 : 200);
    }

    public function vote(Request $request): Response
    {
        $data = $this->validator->validate(self::body($request), ['propositionId' => 'required|integer']);

        $roomId = self::roomId($request);
        [$recu, $cree] = $this->journal->guard(self::userId($request), $roomId, 'partie.vote', $request->ip,
            fn () => $this->moteur->voter(self::userId($request), $roomId, self::roundId($request), $data['propositionId']));

        return Response::json($recu, $cree ? 201 : 200);
    }

    private static function body(Request $request): array
    {
        return $request->attribute(JsonBodyMiddleware::ATTRIBUTE, []);
    }

    private static function userId(Request $request): int
    {
        return (int) $request->attribute(AuthMiddleware::USER_ID);
    }

    private static function roomId(Request $request): int
    {
        return (int) $request->param('roomId');
    }

    private static function roundId(Request $request): int
    {
        return (int) $request->param('roundId');
    }
}
