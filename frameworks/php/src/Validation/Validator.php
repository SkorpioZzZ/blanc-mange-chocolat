<?php

declare(strict_types=1);

namespace Framework\Validation;

use Framework\Http\HttpException;

/**
 * Validation des données d'entrée (corps JSON, paramètres d'URL…).
 *
 * Règle d'or : le serveur ne fait JAMAIS confiance au client. Toute donnée reçue
 * est vérifiée ici avant d'atteindre la logique métier ou la base.
 *
 * Utilisation :
 *
 *   $data = $validator->validate($request->json(), [
 *       'pseudo'   => 'required|string|min:3|max:20|regex:/^[a-zA-Z0-9_]+$/',
 *       'email'    => 'nullable|email',
 *       'age'      => 'integer|between:13,120',
 *       'theme'    => 'in:clair,sombre',
 *   ]);
 *
 * - Les règles d'un champ sont séparées par « | », les paramètres suivent « : ».
 *   Si une expression régulière contient « | », donner les règles en tableau :
 *   'code' => ['required', 'regex:/^(oui|non)$/'].
 * - En cas d'erreur : HttpException 422 VALIDATION_FAILED, avec dans « details »
 *   la liste des messages par champ, pour que le front les affiche sous chaque champ.
 * - En cas de succès : seuls les champs déclarés sont renvoyés. Un champ inattendu
 *   (ex. « is_admin »: true) est ignoré : il ne peut pas se glisser dans un INSERT.
 *
 * Patron « Strategy » : chaque règle est une fonction interchangeable rangée dans
 * un tableau. extend() permet à l'application d'ajouter ses propres règles sans
 * modifier cette classe (principe ouvert/fermé de SOLID).
 */
final class Validator
{
    /**
     * Règle = fonction(valeur, paramètres) qui renvoie null si c'est valide,
     * ou le message d'erreur sinon.
     *
     * @var array<string, callable(mixed, list<string>): ?string>
     */
    private array $rules;

    public function __construct()
    {
        $this->rules = [
            'string' => static fn ($v) => is_string($v) ? null : 'doit être un texte',
            'integer' => static fn ($v) => is_int($v) ? null : 'doit être un nombre entier',
            'boolean' => static fn ($v) => is_bool($v) ? null : 'doit être vrai ou faux',
            'array' => static fn ($v) => is_array($v) ? null : 'doit être une liste',
            'email' => static fn ($v) => is_string($v) && filter_var($v, FILTER_VALIDATE_EMAIL) !== false
                ? null : 'doit être une adresse e-mail valide',
            'min' => static fn ($v, array $p) => self::size($v) >= (float) $p[0]
                ? null : self::sizeMessage($v, 'au moins', $p[0]),
            'max' => static fn ($v, array $p) => self::size($v) <= (float) $p[0]
                ? null : self::sizeMessage($v, 'au plus', $p[0]),
            'between' => static fn ($v, array $p) => self::size($v) >= (float) $p[0] && self::size($v) <= (float) $p[1]
                ? null : self::sizeMessage($v, 'entre ' . $p[0] . ' et', $p[1]),
            'in' => static fn ($v, array $p) => is_scalar($v) && in_array((string) $v, $p, true)
                ? null : 'doit valoir : ' . implode(', ', $p),
            'regex' => static fn ($v, array $p) => is_string($v) && preg_match($p[0], $v) === 1
                ? null : 'a un format invalide',
            'uuid' => static fn ($v) => is_string($v)
                && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $v) === 1
                ? null : 'doit être un identifiant UUID',
        ];
    }

    /**
     * Ajoute une règle personnalisée.
     *
     * @param callable(mixed, list<string>): ?string $rule
     */
    public function extend(string $name, callable $rule): void
    {
        $this->rules[$name] = $rule;
    }

    /**
     * Valide et renvoie les données filtrées, ou lance une 422.
     *
     * @param array<mixed>          $data
     * @param array<string, string|list<string>> $schema champ => règles
     * @return array<string, mixed>
     * @throws HttpException 422
     */
    public function validate(array $data, array $schema): array
    {
        $errors = $this->errors($data, $schema);
        if ($errors !== []) {
            throw new HttpException(422, 'VALIDATION_FAILED', 'Certaines données sont invalides', ['fields' => $errors]);
        }

        // Ne garder que les champs déclarés et présents.
        return array_intersect_key($data, $schema);
    }

    /**
     * Comme validate(), mais renvoie les erreurs au lieu de lancer une exception.
     *
     * @param array<mixed>          $data
     * @param array<string, string|list<string>> $schema
     * @return array<string, list<string>> champ => messages (vide si tout est valide)
     */
    public function errors(array $data, array $schema): array
    {
        $errors = [];

        foreach ($schema as $field => $definition) {
            $rules = $this->parse($definition);
            $present = array_key_exists($field, $data);
            $value = $data[$field] ?? null;

            // « required » et « nullable » ne sont pas des règles comme les autres :
            // ils décident si les autres règles doivent s'appliquer.
            if (!$present || $value === null || $value === '') {
                if (isset($rules['required']) && !($present && $value === null && isset($rules['nullable']))) {
                    $errors[$field][] = 'est obligatoire';
                }
                continue; // champ absent ou vide et facultatif : rien d'autre à vérifier
            }

            unset($rules['required'], $rules['nullable']);
            foreach ($rules as $name => $params) {
                $rule = $this->rules[$name]
                    ?? throw new \InvalidArgumentException("Règle de validation inconnue : {$name}");
                $message = $rule($value, $params);
                if ($message !== null) {
                    $errors[$field][] = $message;
                    break; // une erreur par champ suffit (« doit être un texte » rend « min » inutile)
                }
            }
        }

        return $errors;
    }

    /**
     * « required|min:3|in:a,b » → ['required' => [], 'min' => ['3'], 'in' => ['a', 'b']]
     *
     * @return array<string, list<string>>
     */
    private function parse(string|array $definition): array
    {
        $rules = [];
        foreach (is_array($definition) ? $definition : explode('|', $definition) as $part) {
            [$name, $params] = array_pad(explode(':', $part, 2), 2, null);
            // Une expression régulière peut contenir des virgules : on ne la découpe pas.
            $rules[$name] = $params === null ? [] : ($name === 'regex' ? [$params] : explode(',', $params));
        }

        return $rules;
    }

    /** « Taille » d'une valeur : longueur d'un texte, valeur d'un nombre, nombre d'éléments d'une liste. */
    private static function size(mixed $value): float
    {
        return match (true) {
            is_string($value) => (float) mb_strlen($value),
            is_int($value), is_float($value) => (float) $value,
            is_array($value) => (float) count($value),
            default => 0.0,
        };
    }

    private static function sizeMessage(mixed $value, string $comparison, string $limit): string
    {
        return match (true) {
            is_string($value) => "doit contenir {$comparison} {$limit} caractères",
            is_array($value) => "doit contenir {$comparison} {$limit} éléments",
            default => "doit valoir {$comparison} {$limit}",
        };
    }
}
