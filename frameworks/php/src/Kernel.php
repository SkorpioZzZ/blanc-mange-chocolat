<?php

declare(strict_types=1);

namespace Framework;

use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Routing\Router;

/**
 * Cœur du cycle de requête :
 *
 *   index.php → Request::fromGlobals() → Kernel::handle() → Router::dispatch()
 *             → contrôleur → Response → Response::send()
 *
 * Le Kernel garantit qu'une requête produit TOUJOURS une réponse JSON,
 * même en cas d'erreur, et qu'aucun détail interne ne fuit vers le client.
 */
final class Kernel
{
    public function __construct(
        private readonly Router $router,
        private readonly bool $debug = false,
    ) {
    }

    public function handle(Request $request): Response
    {
        try {
            return $this->router->dispatch($request);
        } catch (HttpException $e) {
            // Erreur prévue (404, 405, 409…) : on la renvoie telle quelle.
            $response = $e->toResponse();
            if ($e->status === 405 && isset($e->details['allowed'])) {
                // La norme HTTP impose l'en-tête Allow sur une réponse 405.
                $response = $response->withHeader('Allow', implode(', ', $e->details['allowed']));
            }

            return $response;
        } catch (\Throwable $e) {
            // Erreur imprévue : on la journalise côté serveur, jamais dans la réponse.
            // Un message brut peut contenir un chemin de fichier, une requête SQL ou un mot de passe.
            error_log(sprintf('[%s] %s in %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));

            $details = $this->debug ? ['exception' => $e::class, 'message' => $e->getMessage()] : [];

            return Response::error(500, 'INTERNAL_ERROR', 'Erreur interne du serveur', $details);
        }
    }
}
