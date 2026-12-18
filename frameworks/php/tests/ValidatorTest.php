<?php

declare(strict_types=1);

use Framework\Http\HttpException;
use Framework\Validation\Validator;

return [
    'des données valides sont renvoyées, sans les champs inattendus' => function () {
        $data = (new Validator())->validate(
            ['pseudo' => 'alex_91', 'age' => 20, 'is_admin' => true],
            ['pseudo' => 'required|string|min:3|max:20', 'age' => 'integer|between:13,120'],
        );

        assertSame(['pseudo' => 'alex_91', 'age' => 20], $data);
    },

    'champ obligatoire absent → 422 avec le détail par champ' => function () {
        $e = assertThrows(HttpException::class, fn () => (new Validator())->validate([], ['pseudo' => 'required|string']));

        assertSame(422, $e->status);
        assertSame('VALIDATION_FAILED', $e->errorCode);
        assertSame(['fields' => ['pseudo' => ['est obligatoire']]], $e->details);
    },

    'champ facultatif absent : aucune autre règle appliquée' => function () {
        assertSame([], (new Validator())->errors([], ['bio' => 'string|max:5']));
    },

    'nullable accepte null même avec required' => function () {
        assertSame([], (new Validator())->errors(['email' => null], ['email' => 'required|nullable|email']));
    },

    'types : string, integer, boolean, array' => function () {
        $errors = (new Validator())->errors(
            ['a' => 12, 'b' => '12', 'c' => 'oui', 'd' => 'x'],
            ['a' => 'string', 'b' => 'integer', 'c' => 'boolean', 'd' => 'array'],
        );

        assertSame(['a', 'b', 'c', 'd'], array_keys($errors), 'aucune conversion implicite');
    },

    'min et max : longueur pour un texte (accents comptés une fois), valeur pour un nombre' => function () {
        $v = new Validator();

        assertSame([], $v->errors(['p' => 'été'], ['p' => 'min:3|max:3']));
        assertSame(['n' => ['doit valoir au plus 5']], $v->errors(['n' => 6], ['n' => 'max:5']));
        assertSame(['t' => ['doit contenir au moins 2 éléments']], $v->errors(['t' => [1]], ['t' => 'min:2']));
    },

    'email, in, uuid' => function () {
        $errors = (new Validator())->errors(
            ['mail' => 'pas-un-mail', 'theme' => 'rose', 'id' => '123'],
            ['mail' => 'email', 'theme' => 'in:clair,sombre', 'id' => 'uuid'],
        );

        assertSame(['mail', 'theme', 'id'], array_keys($errors));
        assertSame([], (new Validator())->errors(['id' => '0b7e7dee-87b4-4d5c-9b3a-1f2e3d4c5b6a'], ['id' => 'uuid']));
    },

    'regex, y compris avec « | » en écrivant les règles en tableau' => function () {
        $v = new Validator();

        assertSame([], $v->errors(['r' => 'non'], ['r' => ['required', 'regex:/^(oui|non)$/']]));
        assertSame(['p' => ['a un format invalide']], $v->errors(['p' => 'a b'], ['p' => 'regex:/^\w+$/']));
    },

    'extend() ajoute une règle personnalisée' => function () {
        $v = new Validator();
        $v->extend('pair', fn ($value) => is_int($value) && $value % 2 === 0 ? null : 'doit être pair');

        assertSame(['n' => ['doit être pair']], $v->errors(['n' => 3], ['n' => 'integer|pair']));
    },

    'une règle inconnue est une erreur de développeur' => function () {
        assertThrows(InvalidArgumentException::class, fn () => (new Validator())->errors(['a' => 1], ['a' => 'inexistante']));
    },
];
