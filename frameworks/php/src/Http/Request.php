<?php

declare(strict_types=1);

namespace Framework\Http;

/**
 * Requête HTTP reçue par l'API, sous forme d'objet immuable.
 *
 * Pourquoi un objet plutôt que $_SERVER / $_GET directement ?
 * - le reste du code ne dépend plus des variables globales de PHP ;
 * - on peut fabriquer une requête à la main dans les tests, sans serveur web.
 */
final class Request
{
    /**
     * @param array<string, string> $query   paramètres de l'URL (?page=2)
     * @param array<string, string> $headers en-têtes, noms en minuscules
     * @param array<string, string> $params  paramètres extraits de la route (/rooms/{id})
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly array $params = [],
    ) {
    }

    /** Construit la requête courante à partir des variables globales de PHP. */
    public static function fromGlobals(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        // parse_url retire la partie ?query de l'URI : seul le chemin sert au routage.
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            // PHP range les en-têtes dans $_SERVER sous la forme HTTP_CONTENT_TYPE.
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }

        return new self(
            method: $method,
            path: $path,
            query: array_map('strval', $_GET),
            headers: $headers,
            body: (string) file_get_contents('php://input'),
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Décode le corps JSON. Un corps vide donne un tableau vide.
     *
     * @return array<mixed>
     * @throws HttpException 400 si le JSON est invalide ou n'est pas un objet/tableau
     */
    public function json(): array
    {
        if (trim($this->body) === '') {
            return [];
        }

        try {
            $data = json_decode($this->body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new HttpException(400, 'INVALID_JSON', 'Le corps de la requête n\'est pas un JSON valide');
        }

        if (!is_array($data)) {
            throw new HttpException(400, 'INVALID_JSON', 'Le corps JSON doit être un objet');
        }

        return $data;
    }

    /** Paramètre de route, déjà converti dans son type (int pour {id:int}). */
    public function param(string $name): string|int|null
    {
        return $this->params[$name] ?? null;
    }

    /**
     * Copie de la requête avec les paramètres de la route trouvée.
     * On renvoie une copie au lieu de modifier l'objet : il reste immuable.
     *
     * @param array<string, string|int> $params
     */
    public function withParams(array $params): self
    {
        return new self($this->method, $this->path, $this->query, $this->headers, $this->body, $params);
    }
}
