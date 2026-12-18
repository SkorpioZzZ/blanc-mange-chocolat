<?php

declare(strict_types=1);

namespace Framework\Http;

/**
 * Erreur « prévue » qu'un contrôleur peut lancer pour arrêter la requête
 * avec un statut HTTP précis (400, 403, 404, 409, 422…).
 *
 * Le Kernel l'attrape et la transforme en réponse JSON au format unique.
 * Exemple dans un contrôleur :
 *   throw new HttpException(409, 'VERSION_CONFLICT', 'La ressource a été modifiée entre-temps');
 */
final class HttpException extends \RuntimeException
{
    /**
     * @param array<mixed> $details
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public function toResponse(): Response
    {
        return Response::error($this->status, $this->errorCode, $this->getMessage(), $this->details);
    }
}
