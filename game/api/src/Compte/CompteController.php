<?php

declare(strict_types=1);

namespace Game\Compte;

use Framework\Auth\Authenticator;
use Framework\Auth\AuthMiddleware;
use Framework\Auth\IdentifierTakenException;
use Framework\Auth\TokenService;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Middleware\JsonBodyMiddleware;
use Framework\Validation\Validator;

/**
 * Routes des comptes (SKO-29), conformes à docs/openapi.yaml :
 *
 *   POST   /api/auth/register   créer un compte        201 Session
 *   POST   /api/auth/login      se connecter           200 Session
 *   POST   /api/auth/guest      jouer en invité        201 Session
 *   POST   /api/auth/logout     se déconnecter         204
 *   GET    /api/me              mon profil             200 Profile
 *   PATCH  /api/me              changer de pseudo      200 Profile
 *   DELETE /api/me              supprimer mon compte   204
 *
 * Le contrôleur reste mince : il valide l'entrée, appelle le framework (Authenticator,
 * TokenService) ou le Repository, puis met en forme la réponse. Aucun SQL ici.
 */
final class CompteController
{
    /** Même règle que le schéma Pseudo de l'OpenAPI et que le CHECK de la base (0006). */
    private const PSEUDO = 'required|string|between:3,20|regex:/^[A-Za-z0-9_-]+$/';

    public function __construct(
        private readonly Authenticator $auth,
        private readonly TokenService $tokens,
        private readonly JoueurRepository $joueurs,
        private readonly Validator $validator,
    ) {
    }

    public function register(Request $request): Response
    {
        $data = $this->validator->validate(self::body($request), [
            'pseudo' => self::PSEUDO,
            // Longueur du mot de passe vérifiée par l'Authenticator (8 caractères à 72 octets).
            'password' => 'required|string',
        ]);

        $id = (int) $this->auth->register($data['pseudo'], $data['password']);

        return $this->session($id, 201);
    }

    public function login(Request $request): Response
    {
        // Volontairement pas de règle de format sur le pseudo : un pseudo mal formé ne
        // doit pas répondre autre chose qu'un pseudo inconnu (401 dans les deux cas).
        $data = $this->validator->validate(self::body($request), [
            'pseudo' => 'required|string|max:100',
            'password' => 'required|string',
        ]);

        $result = $this->auth->login($data['pseudo'], $data['password']);

        return $this->sessionResponse((int) $result['user_id'], $result['token'], $result['expires_at'], 200);
    }

    public function guest(Request $request): Response
    {
        $data = $this->validator->validate(self::body($request), ['pseudo' => self::PSEUDO]);

        try {
            $id = $this->joueurs->createGuest($data['pseudo']);
        } catch (IdentifierTakenException) {
            throw self::pseudoTaken();
        }

        return $this->session($id, 201);
    }

    public function logout(Request $request): Response
    {
        // AuthMiddleware a déjà vérifié le jeton et l'a rangé dans la requête.
        $this->auth->logout($request->attribute(AuthMiddleware::TOKEN));

        return new Response(204, '');
    }

    public function me(Request $request): Response
    {
        return Response::json($this->profile(self::userId($request)));
    }

    public function update(Request $request): Response
    {
        $id = self::userId($request);
        $data = $this->validator->validate(self::body($request), ['pseudo' => self::PSEUDO]);

        try {
            $this->joueurs->rename($id, $data['pseudo']);
        } catch (IdentifierTakenException) {
            throw self::pseudoTaken();
        }

        return Response::json($this->profile($id));
    }

    public function delete(Request $request): Response
    {
        $id = self::userId($request);

        // Supprimer un joueur au milieu d'une room casserait la partie des autres :
        // il doit d'abord la quitter (POST /api/rooms/{id}/leave).
        if ($this->joueurs->isInActiveRoom($id)) {
            throw new HttpException(409, 'IN_GAME', 'Quittez d\'abord votre room avant de supprimer votre compte');
        }

        // Les sessions sont supprimées avec le joueur (ON DELETE CASCADE) : le jeton devient invalide.
        $this->joueurs->delete($id);

        return new Response(204, '');
    }

    /** Ouvre une session pour un joueur qui vient d'être créé. */
    private function session(int $id, int $status): Response
    {
        $issued = $this->tokens->issue($id);

        return $this->sessionResponse($id, $issued['token'], $issued['expires_at'], $status);
    }

    /** Schéma Session de l'OpenAPI. Le jeton en clair n'apparaît qu'ici, une seule fois. */
    private function sessionResponse(int $id, string $token, int $expiresAt, int $status): Response
    {
        return Response::json([
            'token' => $token,
            'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $expiresAt),
            'joueur' => $this->joueurs->find($id),
        ], $status);
    }

    /** Schéma Profile de l'OpenAPI. */
    private function profile(int $id): array
    {
        // Le joueur peut avoir été supprimé entre-temps : la session est alors invalide.
        $joueur = $this->joueurs->find($id)
            ?? throw new HttpException(401, 'UNAUTHENTICATED', 'Session expirée ou invalide');

        return [...$joueur, 'stats' => $this->joueurs->stats($id)];
    }

    private static function body(Request $request): array
    {
        return $request->attribute(JsonBodyMiddleware::ATTRIBUTE, []);
    }

    private static function userId(Request $request): int
    {
        return (int) $request->attribute(AuthMiddleware::USER_ID);
    }

    private static function pseudoTaken(): HttpException
    {
        // Même code et même message que l'Authenticator, pour que le front n'ait qu'un cas à gérer.
        return new HttpException(409, 'IDENTIFIER_TAKEN', 'Cet identifiant est déjà utilisé');
    }
}
