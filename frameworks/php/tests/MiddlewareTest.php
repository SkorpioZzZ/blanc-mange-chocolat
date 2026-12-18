<?php

declare(strict_types=1);

use Framework\Container\Container;
use Framework\Error\ErrorHandler;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Kernel;
use Framework\Middleware\CorsMiddleware;
use Framework\Middleware\FileRateLimitStore;
use Framework\Middleware\JsonBodyMiddleware;
use Framework\Middleware\Middleware;
use Framework\Middleware\Pipeline;
use Framework\Middleware\RateLimitMiddleware;
use Framework\Routing\Router;

/** Middleware de test : note son passage à l'aller et au retour. */
final class TraceMiddlewareTest implements Middleware
{
    /** @param ArrayObject<int, string> $trace */
    public function __construct(private string $name, private ArrayObject $trace)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        $this->trace[] = "{$this->name}:aller";
        $response = $next($request);
        $this->trace[] = "{$this->name}:retour";

        return $response;
    }
}

/** Middleware de test construit par le conteneur. */
final class EnTeteMiddlewareTest implements Middleware
{
    public function process(Request $request, callable $next): Response
    {
        return $next($request)->withHeader('X-Test', 'ok');
    }
}

/** Contrôleur de test : une classe avec une méthode, comme dans l'application. */
final class ControleurTest
{
    public function __construct(private Container $container)
    {
    }

    public function index(Request $request): Response
    {
        return Response::json(['ok' => $this->container instanceof Container]);
    }
}

$rateStore = static fn (): FileRateLimitStore => new FileRateLimitStore(sys_get_temp_dir() . '/rl-test-' . bin2hex(random_bytes(4)));

return [
    'pipeline : ordre aller puis retour (oignon)' => function () {
        $trace = new ArrayObject();
        $pipeline = new Pipeline(
            [new TraceMiddlewareTest('A', $trace), new TraceMiddlewareTest('B', $trace)],
            function () use ($trace) { $trace[] = 'cœur'; return Response::json([]); },
        );

        $pipeline->handle(new Request('GET', '/'));

        assertSame(['A:aller', 'B:aller', 'cœur', 'B:retour', 'A:retour'], $trace->getArrayCopy());
    },

    'pipeline : avec ErrorHandler, une exception devient une réponse pour les middlewares précédents' => function () {
        $trace = new ArrayObject();
        $pipeline = new Pipeline(
            [new TraceMiddlewareTest('A', $trace)],
            fn () => throw new HttpException(403, 'FORBIDDEN', 'Interdit'),
            new ErrorHandler(),
        );

        $response = $pipeline->handle(new Request('GET', '/'));

        assertSame(403, $response->status);
        assertSame(['A:aller', 'A:retour'], $trace->getArrayCopy(), 'A a bien reçu une réponse');
    },

    'middleware de groupe et de route, construits par le conteneur' => function () {
        $router = new Router(new Container());
        $router->group('/api', function (Router $r) {
            $r->get('/ping', fn () => Response::json(['pong' => true]));
        }, middleware: [EnTeteMiddlewareTest::class]);
        $router->get('/libre', fn () => Response::json([]));

        assertSame('ok', $router->dispatch(new Request('GET', '/api/ping'))->headers['X-Test'] ?? null);
        assertSame(null, $router->dispatch(new Request('GET', '/libre'))->headers['X-Test'] ?? null, 'hors du groupe');
    },

    'contrôleur [Classe, méthode] construit par le conteneur' => function () {
        $router = new Router(new Container());
        $router->get('/test', [ControleurTest::class, 'index']);

        assertSame('{"ok":true}', $router->dispatch(new Request('GET', '/test'))->body);
    },

    'CORS : pré-vérification OPTIONS d\'une origine autorisée → 204 avec en-têtes' => function () {
        $kernel = new Kernel(new Router(), middleware: [new CorsMiddleware(['http://localhost:8080'])]);

        $response = $kernel->handle(new Request('OPTIONS', '/api/x', headers: [
            'origin' => 'http://localhost:8080',
            'access-control-request-method' => 'POST',
        ]));

        assertSame(204, $response->status);
        assertSame('http://localhost:8080', $response->headers['Access-Control-Allow-Origin']);
        assertSame(true, str_contains($response->headers['Access-Control-Allow-Headers'], 'Authorization'));
    },

    'CORS : origine inconnue → aucun en-tête d\'autorisation' => function () {
        $router = new Router();
        $router->get('/x', fn () => Response::json([]));
        $kernel = new Kernel($router, middleware: [new CorsMiddleware(['http://localhost:8080'])]);

        $response = $kernel->handle(new Request('GET', '/x', headers: ['origin' => 'https://pirate.example']));

        assertSame(false, isset($response->headers['Access-Control-Allow-Origin']));
    },

    'CORS : les réponses d\'erreur portent aussi les en-têtes (le front peut lire l\'erreur)' => function () {
        $kernel = new Kernel(new Router(), middleware: [new CorsMiddleware(['http://localhost:8080'])]);

        $response = $kernel->handle(new Request('GET', '/inconnu', headers: ['origin' => 'http://localhost:8080']));

        assertSame(404, $response->status);
        assertSame('http://localhost:8080', $response->headers['Access-Control-Allow-Origin']);
    },

    'corps JSON : décodé dans l\'attribut « body »' => function () {
        $router = new Router();
        $router->post('/x', fn (Request $r) => Response::json($r->attribute('body')));
        $kernel = new Kernel($router, middleware: [new JsonBodyMiddleware()]);

        $response = $kernel->handle(new Request('POST', '/x', headers: ['content-type' => 'application/json; charset=utf-8'], body: '{"a":1}'));

        assertSame('{"a":1}', $response->body);
    },

    'corps JSON : mauvais Content-Type → 415' => function () {
        $kernel = new Kernel(new Router(), middleware: [new JsonBodyMiddleware()]);

        $response = $kernel->handle(new Request('POST', '/x', headers: ['content-type' => 'application/x-www-form-urlencoded'], body: 'a=1'));

        assertSame(415, $response->status);
    },

    'débit : la requête au-delà de la limite → 429 avec Retry-After' => function () use ($rateStore) {
        $router = new Router();
        $router->get('/x', fn () => Response::json([]));
        $limiter = new RateLimitMiddleware($rateStore(), limit: 2, windowSeconds: 60, clock: fn () => 1000);
        $kernel = new Kernel($router, middleware: [$limiter]);
        $request = new Request('GET', '/x', ip: '203.0.113.7');

        assertSame(200, $kernel->handle($request)->status);
        assertSame('0', $kernel->handle($request)->headers['X-RateLimit-Remaining']);
        $blocked = $kernel->handle($request);

        assertSame(429, $blocked->status);
        assertSame('60', $blocked->headers['Retry-After']);
    },

    'débit : compteurs séparés par client et remis à zéro à la fenêtre suivante' => function () use ($rateStore) {
        $now = 1000;
        $store = $rateStore();
        $limiter = new RateLimitMiddleware($store, limit: 1, windowSeconds: 10, clock: function () use (&$now) { return $now; });
        $ok = fn () => Response::json([]);
        $run = fn (string $ip) => (new Pipeline([$limiter], $ok, new ErrorHandler()))->handle(new Request('GET', '/', ip: $ip))->status;

        assertSame(200, $run('198.51.100.1'));
        assertSame(200, $run('198.51.100.2'), 'autre client');
        assertSame(429, $run('198.51.100.1'));
        $now = 1010;
        assertSame(200, $run('198.51.100.1'), 'nouvelle fenêtre');
    },
];
