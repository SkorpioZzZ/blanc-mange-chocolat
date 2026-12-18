<?php

declare(strict_types=1);

use Framework\Auth\Authenticator;
use Framework\Auth\AuthMiddleware;
use Framework\Auth\DatabaseTokenStore;
use Framework\Auth\IdentifierTakenException;
use Framework\Auth\PasswordHasher;
use Framework\Auth\TokenService;
use Framework\Auth\TokenStore;
use Framework\Auth\UserStore;
use Framework\Database\Database;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Response;
use Framework\Kernel;
use Framework\Routing\Router;

/** Comptes en mémoire : remplace la base dans les tests. */
final class MemoireUserStoreTest implements UserStore
{
    /** @var array<string, array{id: int, password_hash: ?string}> */
    public array $comptes = [];

    public function findByIdentifier(string $identifier): ?array
    {
        return $this->comptes[$identifier] ?? null;
    }

    public function create(string $identifier, string $passwordHash, array $extra = []): int
    {
        if (isset($this->comptes[$identifier])) {
            throw new IdentifierTakenException();
        }
        $id = count($this->comptes) + 1;
        $this->comptes[$identifier] = ['id' => $id, 'password_hash' => $passwordHash];

        return $id;
    }

    public function updatePasswordHash(int|string $userId, string $passwordHash): void
    {
        foreach ($this->comptes as $identifier => $compte) {
            if ($compte['id'] === $userId) {
                $this->comptes[$identifier]['password_hash'] = $passwordHash;
            }
        }
    }
}

/** Jetons en mémoire. */
final class MemoireTokenStoreTest implements TokenStore
{
    /** @var array<string, array{0: int|string, 1: int}> empreinte => [utilisateur, expiration] */
    public array $jetons = [];

    public function save(string $tokenHash, int|string $userId, int $expiresAt): void
    {
        $this->jetons[$tokenHash] = [$userId, $expiresAt];
    }

    public function find(string $tokenHash, int $now): int|string|null
    {
        [$user, $expires] = $this->jetons[$tokenHash] ?? [null, 0];

        return $expires > $now ? $user : null;
    }

    public function delete(string $tokenHash): void
    {
        unset($this->jetons[$tokenHash]);
    }

    public function purgeExpired(int $now): int
    {
        $before = count($this->jetons);
        $this->jetons = array_filter($this->jetons, fn ($j) => $j[1] > $now);

        return $before - count($this->jetons);
    }
}

/**
 * Fabrique un ensemble complet. $now est passé par référence : le test peut
 * « avancer l'horloge » pour simuler l'expiration d'un jeton.
 */
$setup = static function (int &$now = 1_000_000): array {
    $users = new MemoireUserStoreTest();
    $store = new MemoireTokenStoreTest();
    $tokens = new TokenService($store, ttlSeconds: 3600, clock: function () use (&$now) { return $now; });

    return [new Authenticator($users, new PasswordHasher(), $tokens), $users, $store, $tokens];
};

return [
    'password_hash : le hachage n\'est pas le mot de passe et se vérifie' => function () {
        $hasher = new PasswordHasher();
        $hash = $hasher->hash('correct horse');

        assertSame(false, str_contains($hash, 'correct horse'));
        assertSame(true, $hasher->verify('correct horse', $hash));
        assertSame(false, $hasher->verify('Correct horse', $hash));
        assertSame(false, $hash === $hasher->hash('correct horse'), 'sel aléatoire : deux hachages différents');
    },

    'inscription puis connexion : un jeton de 64 caractères est délivré' => function () use ($setup) {
        [$auth, $users, $store] = $setup();
        $id = $auth->register('alex', 'motdepasse-solide');

        $session = $auth->login('alex', 'motdepasse-solide');

        assertSame($id, $session['user_id']);
        assertSame(1, preg_match('/^[0-9a-f]{64}$/', $session['token']));
        assertSame(false, isset($store->jetons[$session['token']]), 'le jeton en clair n\'est pas stocké');
        assertSame(true, isset($store->jetons[hash('sha256', $session['token'])]), 'seule son empreinte l\'est');
    },

    'inscription : identifiant déjà pris → 409' => function () use ($setup) {
        [$auth] = $setup();
        $auth->register('alex', 'motdepasse-solide');

        $e = assertThrows(HttpException::class, fn () => $auth->register('alex', 'autre-mot-de-passe'));

        assertSame(409, $e->status);
    },

    'inscription : mot de passe trop court ou de plus de 72 octets → 422' => function () use ($setup) {
        [$auth] = $setup();

        assertSame(422, assertThrows(HttpException::class, fn () => $auth->register('a', 'court'))->status);
        assertSame(422, assertThrows(HttpException::class, fn () => $auth->register('b', str_repeat('é', 37)))->status);
    },

    'connexion : même erreur 401 pour un mauvais mot de passe et un compte inconnu' => function () use ($setup) {
        [$auth] = $setup();
        $auth->register('alex', 'motdepasse-solide');

        $wrong = assertThrows(HttpException::class, fn () => $auth->login('alex', 'mauvais'));
        $unknown = assertThrows(HttpException::class, fn () => $auth->login('personne', 'mauvais'));

        assertSame([401, 'INVALID_CREDENTIALS'], [$wrong->status, $wrong->errorCode]);
        assertSame([$wrong->status, $wrong->errorCode, $wrong->getMessage()], [$unknown->status, $unknown->errorCode, $unknown->getMessage()]);
    },

    'connexion : un compte sans mot de passe (invité) est refusé' => function () use ($setup) {
        [$auth, $users] = $setup();
        $users->comptes['invite'] = ['id' => 9, 'password_hash' => null];

        assertSame(401, assertThrows(HttpException::class, fn () => $auth->login('invite', ''))->status);
    },

    'jeton : valide puis expiré après la durée de vie' => function () use ($setup) {
        $now = 1_000_000;
        [$auth, , , $tokens] = $setup($now);
        $id = $auth->register('alex', 'motdepasse-solide');
        $token = $auth->login('alex', 'motdepasse-solide')['token'];

        assertSame($id, $tokens->resolve($token));
        $now += 3600;
        assertSame(null, $tokens->resolve($token));
    },

    'déconnexion : le jeton est révoqué immédiatement' => function () use ($setup) {
        [$auth, , , $tokens] = $setup();
        $auth->register('alex', 'motdepasse-solide');
        $token = $auth->login('alex', 'motdepasse-solide')['token'];

        $auth->logout($token);

        assertSame(null, $tokens->resolve($token));
    },

    'AuthMiddleware : sans jeton → 401 avec WWW-Authenticate, avec jeton → identifiant transmis' => function () use ($setup) {
        [$auth, , , $tokens] = $setup();
        $id = $auth->register('alex', 'motdepasse-solide');
        $token = $auth->login('alex', 'motdepasse-solide')['token'];

        $router = new Router();
        $router->get('/moi', fn (Request $r) => Response::json(['id' => $r->attribute(AuthMiddleware::USER_ID)]))
            ->middleware(new AuthMiddleware($tokens));
        $kernel = new Kernel($router);

        $anonymous = $kernel->handle(new Request('GET', '/moi'));
        $forged = $kernel->handle(new Request('GET', '/moi', headers: ['authorization' => 'Bearer ' . str_repeat('a', 64)]));
        $ok = $kernel->handle(new Request('GET', '/moi', headers: ['authorization' => 'Bearer ' . $token]));

        assertSame([401, 'Bearer'], [$anonymous->status, $anonymous->headers['WWW-Authenticate']]);
        assertSame(401, $forged->status);
        assertSame(json_encode(['id' => $id]), $ok->body);
    },

    'DatabaseTokenStore : noms configurables, requêtes préparées, expiration (SQLite)' => function () {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            throw new SkipTest('pilote pdo_sqlite absent');
        }
        $db = new Database('sqlite::memory:', '', '');
        $db->execute('CREATE TABLE jeton (empreinte TEXT PRIMARY KEY, compte_id INTEGER NOT NULL, expire_a TEXT NOT NULL)');
        $store = new DatabaseTokenStore($db, 'jeton', [
            'token_hash' => 'empreinte', 'user_id' => 'compte_id', 'expires_at' => 'expire_a',
        ]);

        $store->save(str_repeat('a', 64), 7, 2000);
        $store->save(str_repeat('b', 64), 8, 500);

        assertSame(7, $store->find(str_repeat('a', 64), 1000));
        assertSame(null, $store->find(str_repeat('b', 64), 1000), 'expiré');
        assertSame(1, $store->purgeExpired(1000));
        $store->delete(str_repeat('a', 64));
        assertSame(null, $store->find(str_repeat('a', 64), 1000));
    },

    'DatabaseTokenStore : un nom de table dangereux est refusé' => function () {
        assertThrows(InvalidArgumentException::class, fn () => new DatabaseTokenStore(
            new Database('sqlite::memory:', '', ''),
            'jeton; DROP TABLE x',
        ));
    },
];
