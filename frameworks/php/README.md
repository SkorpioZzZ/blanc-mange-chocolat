# Framework PHP

Framework d'API maison, sans dépendance à l'exécution. Il ne connaît rien de l'application qui l'utilise.

## Cycle d'une requête

```
index.php de l'application (point d'entrée unique)
  → Request::fromGlobals()        la requête devient un objet immuable
  → Kernel::handle()              filet de sécurité : toujours une réponse JSON
      → middlewares globaux       CORS → limitation du débit → corps JSON
      → Router::dispatch()        trouve la route, paramètres typés, sinon 404 ou 405
          → middlewares de route  ex. AuthMiddleware (401 sans jeton valide)
          → contrôleur            fonction ou [Classe::class, 'méthode'] construit par le conteneur
  → Response::send()              statut, en-têtes, corps JSON
```

Toute exception est transformée en réponse par `ErrorHandler` : une `HttpException` garde son statut et son message, une autre exception devient un 500 neutre (le détail part dans le journal du serveur, jamais dans la réponse).

## Contenu

| Fichier | Rôle |
|---|---|
| `autoload.php` | Autoloader PSR-4 : `Framework\Http\Request` → `src/Http/Request.php` |
| `src/Kernel.php` | Front Controller : middlewares globaux, routeur, conversion des erreurs |
| `src/Http/Request.php` | Requête immuable, corps JSON, attributs ajoutés par les middlewares, IP |
| `src/Http/Response.php` | Réponse JSON, format d'erreur unique `code`, `message`, `details` |
| `src/Http/HttpException.php` | Erreur prévue avec un statut HTTP (401, 404, 409, 422…) |
| `src/Error/ErrorHandler.php` | Gestion centralisée des exceptions, en-têtes `Allow`, `Retry-After`, `WWW-Authenticate` |
| `src/Routing/Route.php` | Modèle de chemin (`/articles/{id:int}`) compilé en expression régulière, middlewares de la route |
| `src/Routing/Router.php` | Routes, groupes de préfixes et de middlewares, 404 et 405, contrôleurs via le conteneur |
| `src/Container/Container.php` | Injection de dépendances, autowiring par Reflection, détection des cycles |
| `src/Middleware/*` | Interface `Middleware`, `Pipeline`, CORS, corps JSON, limitation du débit |
| `src/Validation/Validator.php` | 13 règles, erreurs 422 détaillées par champ, règles personnalisées |
| `src/Auth/*` | Mots de passe (`password_hash`), jetons à durée limitée, inscription, connexion, middleware |
| `src/Database/Database.php` | PDO : requêtes préparées, transactions, connexion paresseuse |

## Exemple d'utilisation

```php
$container = new Container();
$container->set(Database::class, fn () => Database::fromEnvironment());
$container->bind(TokenStore::class, DatabaseTokenStore::class);
$container->bind(UserStore::class, MonDepotDeComptes::class);       // fourni par l'application
$container->bind(RateLimitStore::class, FileRateLimitStore::class);

$router = new Router($container);
$router->group('/api', function (Router $r): void {
    $r->post('/auth/login', [AuthController::class, 'login'])
        ->middleware(new RateLimitMiddleware(new FileRateLimitStore(), limit: 5, windowSeconds: 60, name: 'login'));
    $r->group('', function (Router $r): void {
        $r->get('/profil', [ProfilController::class, 'show']);
    }, middleware: [AuthMiddleware::class]);
});

$kernel = new Kernel($router, middleware: [
    new CorsMiddleware(['http://localhost:8080']),
    RateLimitMiddleware::class,
    JsonBodyMiddleware::class,
], container: $container);
```

## Validation

```php
$data = $validator->validate($request->attribute('body'), [
    'pseudo' => 'required|string|min:3|max:20|regex:/^\w+$/',
    'email'  => 'nullable|email',
]);
```

Règles : `required`, `nullable`, `string`, `integer`, `boolean`, `array`, `email`, `min`, `max`, `between`, `in`, `regex`, `uuid`. En cas d'erreur : 422 `VALIDATION_FAILED`, `details.fields` liste les messages par champ. Seuls les champs déclarés sont renvoyés.

## Authentification

- Mot de passe : `password_hash` (`PASSWORD_DEFAULT`, bcrypt), 8 caractères minimum, 72 octets maximum (limite de bcrypt).
- Jeton : 32 octets aléatoires (`random_bytes`) en hexadécimal, envoyé dans `Authorization: Bearer <jeton>`. Seule son empreinte SHA-256 est stockée, avec une expiration (8 h par défaut). Déconnexion = suppression de la ligne.
- Connexion ratée : toujours 401 `INVALID_CREDENTIALS`, que le compte existe ou non.
- Pas de protection CSRF dédiée : le jeton ne voyage pas dans un cookie, le navigateur ne l'envoie donc jamais tout seul vers l'API. En contrepartie, le front doit empêcher toute faille XSS.
- L'application implémente `UserStore` (sa table de comptes). `DatabaseTokenStore` accepte un nom de table et des noms de colonnes personnalisés.

## Tests

```bash
php frameworks/php/tests/run.php                              # sans base : les tests PostgreSQL sont ignorés
docker compose exec api php frameworks/php/tests/run.php      # avec la base du docker compose
```

`GenericityTest.php` échoue si un terme propre à l'application apparaît dans `frameworks/php`.

## Patrons de conception documentés dans le code

Front Controller (`Kernel`), Chaîne de responsabilité (`Middleware`, `Pipeline`), Injection de dépendances (`Container`), Strategy (règles du `Validator`, `RateLimitStore`), Façade (`Authenticator`), objet immuable (`Request`, `Response`).

## Pas encore fait

Configuration par fichier `.env` chargé par le framework, constructeur de requêtes, Repository et hydratation, migrations et CLI, répartiteur d'événements.
