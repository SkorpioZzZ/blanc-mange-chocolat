<?php

declare(strict_types=1);

namespace Framework\Middleware;

use Framework\Error\ErrorHandler;
use Framework\Http\Request;
use Framework\Http\Response;

/**
 * Exécute une liste de middlewares dans l'ordre, puis le « cœur » (le routeur
 * ou le contrôleur).
 *
 * Fonctionnement : on construit, de la fin vers le début, une suite de fonctions
 * imbriquées. Pour [A, B] et le cœur C, on obtient :
 *
 *   fn ($r) => A->process($r, fn ($r) => B->process($r, fn ($r) => C($r)))
 *
 * Si un ErrorHandler est fourni, toute exception lancée plus loin dans la chaîne
 * est transformée en réponse AVANT de remonter. Ainsi un middleware placé avant
 * (CORS par exemple) reçoit toujours une Response, même en cas d'erreur, et peut
 * encore y ajouter ses en-têtes. Sans cela, le navigateur cacherait l'erreur au front.
 */
final class Pipeline
{
    /**
     * @param list<Middleware>          $middlewares
     * @param callable(Request): Response $core
     */
    public function __construct(
        private readonly array $middlewares,
        private readonly mixed $core,
        private readonly ?ErrorHandler $errors = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        $next = $this->guard($this->core);

        // array_reverse : le dernier middleware de la liste est le plus proche du cœur.
        foreach (array_reverse($this->middlewares) as $middleware) {
            $inner = $next;
            $next = $this->guard(static fn (Request $r): Response => $middleware->process($r, $inner));
        }

        return $next($request);
    }

    /**
     * Enveloppe une étape : si elle lance une exception et qu'on a un ErrorHandler,
     * l'exception devient une Response.
     *
     * @param callable(Request): Response $step
     * @return callable(Request): Response
     */
    private function guard(callable $step): callable
    {
        if ($this->errors === null) {
            return $step;
        }

        $errors = $this->errors;

        return static function (Request $request) use ($step, $errors): Response {
            try {
                return $step($request);
            } catch (\Throwable $e) {
                return $errors->toResponse($e);
            }
        };
    }
}
