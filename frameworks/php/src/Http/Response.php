<?php

declare(strict_types=1);

namespace Framework\Http;

/**
 * Réponse HTTP. L'API ne renvoie que du JSON (exigence B1 du sujet).
 *
 * Toutes les erreurs ont le même format : { "code", "message", "details" }.
 * Le front n'a ainsi qu'une seule façon de lire une erreur.
 */
final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly array $headers = [],
    ) {
    }

    /** Réponse de succès : $data est encodé en JSON. */
    public static function json(mixed $data, int $status = 200): self
    {
        // JSON_UNESCAPED_UNICODE : garde les accents lisibles ("é" au lieu de "\u00e9").
        $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new self($status, $body, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /**
     * Réponse d'erreur au format unique.
     *
     * @param array<mixed> $details précisions utiles au client (ex. champs invalides)
     */
    public static function error(int $status, string $code, string $message, array $details = []): self
    {
        // Un tableau PHP vide s'encode en [] : on force {} pour que « details » soit toujours un objet.
        return self::json(['code' => $code, 'message' => $message, 'details' => $details ?: new \stdClass()], $status);
    }

    /** Copie de la réponse avec un en-tête en plus. */
    public function withHeader(string $name, string $value): self
    {
        return new self($this->status, $this->body, [...$this->headers, $name => $value]);
    }

    /** Envoie la réponse au navigateur. Seul endroit qui appelle header() et echo. */
    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }
}
