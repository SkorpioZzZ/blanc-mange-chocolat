<?php

declare(strict_types=1);

use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Routing\Router;

/** Renvoie une réponse qui contient les paramètres reçus, pour les vérifier. */
$echoParams = static fn (Request $r): Response => Response::json($r->params);

return [
    'trouve une route fixe' => function () {
        $router = new Router();
        $router->get('/ping', fn () => Response::json(['pong' => true]));

        $response = $router->dispatch(new Request('GET', '/ping'));

        assertSame(200, $response->status);
        assertSame('{"pong":true}', $response->body);
    },

    'convertit un paramètre {id:int} en entier' => function () use ($echoParams) {
        $router = new Router();
        $router->get('/articles/{id:int}', $echoParams);

        $response = $router->dispatch(new Request('GET', '/articles/42'));

        assertSame('{"id":42}', $response->body, 'id doit être un nombre, pas "42"');
    },

    'refuse un texte pour un paramètre {id:int} (404)' => function () use ($echoParams) {
        $router = new Router();
        $router->get('/articles/{id:int}', $echoParams);

        $e = assertThrows(HttpException::class, fn () => $router->dispatch(new Request('GET', '/articles/abc')));

        assertSame(404, $e->status);
    },

    'garde un paramètre texte en chaîne' => function () use ($echoParams) {
        $router = new Router();
        $router->get('/articles/code/{code}', $echoParams);

        $response = $router->dispatch(new Request('GET', '/articles/code/AB12CD'));

        assertSame('{"code":"AB12CD"}', $response->body);
    },

    'lit plusieurs paramètres' => function () use ($echoParams) {
        $router = new Router();
        $router->get('/articles/{article:int}/pages/{page:int}', $echoParams);

        $response = $router->dispatch(new Request('GET', '/articles/3/pages/7'));

        assertSame('{"article":3,"page":7}', $response->body);
    },

    'renvoie 404 pour une adresse inconnue' => function () {
        $router = new Router();
        $router->get('/ping', fn () => Response::json([]));

        $e = assertThrows(HttpException::class, fn () => $router->dispatch(new Request('GET', '/inconnue')));

        assertSame(404, $e->status);
        assertSame('NOT_FOUND', $e->errorCode);
    },

    'renvoie 405 avec les méthodes permises' => function () {
        $router = new Router();
        $router->get('/articles', fn () => Response::json([]));
        $router->post('/articles', fn () => Response::json([], 201));

        $e = assertThrows(HttpException::class, fn () => $router->dispatch(new Request('DELETE', '/articles')));

        assertSame(405, $e->status);
        assertSame(['GET', 'POST'], $e->details['allowed']);
    },

    'distingue GET et POST sur le même chemin' => function () {
        $router = new Router();
        $router->get('/articles', fn () => Response::json(['action' => 'lister']));
        $router->post('/articles', fn () => Response::json(['action' => 'créer'], 201));

        $response = $router->dispatch(new Request('POST', '/articles'));

        assertSame(201, $response->status);
        assertSame('{"action":"créer"}', $response->body);
    },

    'applique le préfixe d\'un groupe, même imbriqué' => function () {
        $router = new Router();
        $router->group('/api', function (Router $r) {
            $r->group('/articles', function (Router $r) {
                $r->get('/{id:int}', fn (Request $req) => Response::json(['id' => $req->param('id')]));
            });
            $r->get('/health', fn () => Response::json(['ok' => true]));
        });

        assertSame('{"id":5}', $router->dispatch(new Request('GET', '/api/articles/5'))->body);
        assertSame('{"ok":true}', $router->dispatch(new Request('GET', '/api/health'))->body);
    },

    'le préfixe ne déborde pas hors du groupe' => function () {
        $router = new Router();
        $router->group('/api', fn (Router $r) => $r->get('/a', fn () => Response::json([])));
        $router->get('/b', fn () => Response::json(['hors groupe' => true]));

        assertSame(200, $router->dispatch(new Request('GET', '/b'))->status);
    },

    'le chemin doit correspondre en entier' => function () {
        $router = new Router();
        $router->get('/articles', fn () => Response::json([]));

        $e = assertThrows(HttpException::class, fn () => $router->dispatch(new Request('GET', '/articles/extra')));

        assertSame(404, $e->status);
    },

    'refuse un type de paramètre inconnu' => function () {
        $router = new Router();

        assertThrows(InvalidArgumentException::class, fn () => $router->get('/x/{id:float}', fn () => Response::json([])));
    },
];
