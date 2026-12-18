<?php

declare(strict_types=1);

namespace Framework\Routing;

/**
 * Une route : une méthode HTTP, un modèle de chemin et la fonction à appeler.
 *
 * Modèle de chemin :
 *   /articles             chemin fixe
 *   /articles/{slug}      paramètre texte (tout sauf "/")
 *   /articles/{id:int}    paramètre entier, converti en int
 *
 * Le modèle est transformé une seule fois en expression régulière :
 *   /articles/{id:int}  →  #^/articles/(?P<id>\d+)$#
 */
final class Route
{
    /** Types de paramètres reconnus et leur expression régulière. */
    private const TYPES = [
        'int' => '\d+',
        'string' => '[^/]+',
    ];

    private readonly string $regex;

    /** @var array<string, string> nom du paramètre => type */
    private array $paramTypes = [];

    /** @var list<\Framework\Middleware\Middleware|class-string> middlewares propres à cette route */
    private array $middleware = [];

    /**
     * @param callable|array{class-string, string} $handler fonction, ou [Classe::class, 'méthode']
     *        (la classe est alors construite par le conteneur)
     */
    public function __construct(
        public readonly string $method,
        public readonly string $pattern,
        public readonly mixed $handler,
    ) {
        $this->regex = $this->compile($pattern);
    }

    /**
     * Ajoute des middlewares à cette route seulement. Renvoie la route pour chaîner :
     *   $router->post('/profil', ...)->middleware(AuthMiddleware::class);
     *
     * @param \Framework\Middleware\Middleware|class-string ...$middleware
     */
    public function middleware(object|string ...$middleware): self
    {
        array_push($this->middleware, ...$middleware);

        return $this;
    }

    /** @return list<\Framework\Middleware\Middleware|class-string> */
    public function middlewares(): array
    {
        return $this->middleware;
    }

    /**
     * Teste un chemin. Renvoie les paramètres typés si le chemin correspond, sinon null.
     *
     * @return array<string, string|int>|null
     */
    public function match(string $path): ?array
    {
        if (preg_match($this->regex, $path, $matches) !== 1) {
            return null;
        }

        $params = [];
        foreach ($this->paramTypes as $name => $type) {
            $value = rawurldecode($matches[$name]);
            $params[$name] = $type === 'int' ? (int) $value : $value;
        }

        return $params;
    }

    private function compile(string $pattern): string
    {
        // On découpe le modèle autour des {paramètres} : le texte fixe est échappé
        // avec preg_quote (un "." doit rester un point, pas « n'importe quel caractère »).
        $parts = preg_split('#(\{[^}]+\})#', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $regex = '';

        foreach ($parts as $part) {
            if (preg_match('#^\{(\w+)(?::(\w+))?\}$#', $part, $m) !== 1) {
                $regex .= preg_quote($part, '#');
                continue;
            }

            $name = $m[1];
            $type = $m[2] ?? 'string';
            if (!isset(self::TYPES[$type])) {
                throw new \InvalidArgumentException("Type de paramètre inconnu « {$type} » dans {$pattern}");
            }
            if (isset($this->paramTypes[$name])) {
                throw new \InvalidArgumentException("Paramètre « {$name} » en double dans {$pattern}");
            }

            $this->paramTypes[$name] = $type;
            $regex .= '(?P<' . $name . '>' . self::TYPES[$type] . ')';
        }

        // ^ et $ : le chemin entier doit correspondre, pas seulement un morceau.
        return '#^' . $regex . '$#';
    }
}
