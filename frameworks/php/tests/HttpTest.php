<?php

declare(strict_types=1);

use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Kernel;
use Framework\Routing\Router;

return [
    'décode un corps JSON' => function () {
        $request = new Request('POST', '/articles', body: '{"titre":"Bonjour","places":6}');

        assertSame(['titre' => 'Bonjour', 'places' => 6], $request->json());
    },

    'un corps vide donne un tableau vide' => function () {
        assertSame([], (new Request('POST', '/articles'))->json());
    },

    'un JSON invalide donne une erreur 400' => function () {
        $e = assertThrows(HttpException::class, fn () => (new Request('POST', '/articles', body: '{nom:'))->json());

        assertSame(400, $e->status);
        assertSame('INVALID_JSON', $e->errorCode);
    },

    'les noms d\'en-têtes ignorent la casse' => function () {
        $request = new Request('GET', '/', headers: ['authorization' => 'Bearer abc']);

        assertSame('Bearer abc', $request->header('Authorization'));
    },

    'une erreur a toujours le format code, message, details' => function () {
        $response = Response::error(422, 'INVALID_FIELD', 'Pseudo trop court', ['field' => 'pseudo']);

        assertSame(422, $response->status);
        assertSame('{"code":"INVALID_FIELD","message":"Pseudo trop court","details":{"field":"pseudo"}}', $response->body);
        assertSame('application/json; charset=utf-8', $response->headers['Content-Type']);
    },

    'details est un objet JSON même vide' => function () {
        assertSame('{"code":"NOT_FOUND","message":"Adresse inconnue","details":{}}', Response::error(404, 'NOT_FOUND', 'Adresse inconnue')->body);
    },

    'le Kernel transforme un 405 en réponse avec en-tête Allow' => function () {
        $router = new Router();
        $router->get('/articles', fn () => Response::json([]));

        $response = (new Kernel($router))->handle(new Request('PUT', '/articles'));

        assertSame(405, $response->status);
        assertSame('GET', $response->headers['Allow']);
    },

    'le Kernel cache le détail d\'une erreur imprévue (500)' => function () {
        $router = new Router();
        $router->get('/bug', fn () => throw new RuntimeException('mot de passe SQL secret'));

        // error_log écrirait dans la sortie des tests : on le redirige vers un fichier jetable.
        $log = ini_set('error_log', tempnam(sys_get_temp_dir(), 'log'));
        $response = (new Kernel($router, debug: false))->handle(new Request('GET', '/bug'));
        ini_set('error_log', (string) $log);

        assertSame(500, $response->status);
        assertSame(false, str_contains($response->body, 'secret'), 'le message interne ne doit pas fuir');
    },
];
