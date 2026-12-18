<?php

declare(strict_types=1);

namespace Framework\Middleware;

use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;

/**
 * Lecture du corps JSON, une fois pour toutes, avant le contrôleur.
 *
 * - POST, PUT, PATCH avec un corps : Content-Type doit être application/json, sinon 415.
 *   Effet de bord utile pour la sécurité : un formulaire HTML d'un autre site ne peut
 *   pas envoyer ce Content-Type sans pré-vérification CORS, ce qui bloque les
 *   attaques CSRF « par formulaire ».
 * - corps invalide : 400 INVALID_JSON (via Request::json()).
 * - corps décodé : disponible dans l'attribut « body » de la requête.
 */
final class JsonBodyMiddleware implements Middleware
{
    public const ATTRIBUTE = 'body';

    public function process(Request $request, callable $next): Response
    {
        $hasBody = trim($request->body) !== '';

        if ($hasBody && in_array($request->method, ['POST', 'PUT', 'PATCH'], true)) {
            // « application/json; charset=utf-8 » est accepté : on ne regarde que le type.
            $type = strtolower(trim(explode(';', $request->header('Content-Type') ?? '')[0]));
            if ($type !== 'application/json') {
                throw new HttpException(415, 'UNSUPPORTED_MEDIA_TYPE', 'Le corps doit être envoyé en application/json');
            }
        }

        return $next($request->withAttribute(self::ATTRIBUTE, $request->json()));
    }
}
