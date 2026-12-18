<?php

declare(strict_types=1);

namespace Framework\Error;

use Framework\Http\HttpException;
use Framework\Http\Response;

/**
 * Gestion centralisée des erreurs : UN seul endroit décide comment une exception
 * devient une réponse HTTP.
 *
 * Deux familles d'erreurs :
 * - HttpException : erreur prévue (404, 401, 422…). Son message est destiné au client,
 *   on le renvoie tel quel au format { code, message, details }.
 * - toute autre exception : bug ou panne (base injoignable, division par zéro…).
 *   Son message peut contenir un chemin, une requête SQL, un mot de passe : il part
 *   dans le journal du serveur, JAMAIS dans la réponse. Le client reçoit un 500 neutre.
 */
final class ErrorHandler
{
    /** @var callable(string): void */
    private $logger;

    /**
     * @param bool $debug en développement seulement : ajoute la classe et le message de
     *                    l'exception dans « details » pour déboguer plus vite.
     * @param (callable(string): void)|null $logger où écrire le journal (error_log par défaut)
     */
    public function __construct(
        private readonly bool $debug = false,
        ?callable $logger = null,
    ) {
        $this->logger = $logger ?? static fn (string $line) => error_log($line);
    }

    /** Transforme n'importe quelle exception en réponse JSON au format unique. */
    public function toResponse(\Throwable $e): Response
    {
        if ($e instanceof HttpException) {
            $response = $e->toResponse();
            if ($e->status === 405 && isset($e->details['allowed'])) {
                // La norme HTTP impose l'en-tête Allow sur une réponse 405.
                $response = $response->withHeader('Allow', implode(', ', $e->details['allowed']));
            }
            if ($e->status === 401) {
                // Norme HTTP : un 401 indique le schéma d'authentification attendu.
                $response = $response->withHeader('WWW-Authenticate', 'Bearer');
            }
            if ($e->status === 429 && isset($e->details['retry_after'])) {
                // Indique au client combien de secondes attendre avant de réessayer.
                $response = $response->withHeader('Retry-After', (string) $e->details['retry_after']);
            }

            return $response;
        }

        ($this->logger)(sprintf('[%s] %s in %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));

        $details = $this->debug ? ['exception' => $e::class, 'message' => $e->getMessage()] : [];

        return Response::error(500, 'INTERNAL_ERROR', 'Erreur interne du serveur', $details);
    }

    /**
     * À appeler une fois dans index.php. Couvre ce que le try/catch du Kernel ne voit pas :
     * - les avertissements PHP (« Undefined array key »…) deviennent des exceptions,
     *   au lieu d'écrire du texte HTML au milieu de la réponse JSON ;
     * - une erreur fatale avant ou après le Kernel produit quand même un JSON 500.
     */
    public function register(): void
    {
        ini_set('display_errors', '0');

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ((error_reporting() & $severity) === 0) {
                return false; // erreur masquée volontairement avec @ : on la laisse passer
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        set_exception_handler(function (\Throwable $e): void {
            $this->toResponse($e)->send();
        });
    }
}
