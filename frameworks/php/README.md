# Framework PHP

Framework d'API maison, sans dépendance à l'exécution. Il ne connaît rien du jeu.

## Cycle d'une requête

```
game/api/public/index.php
  → Request::fromGlobals()      la requête devient un objet (méthode, chemin, en-têtes, corps)
  → Kernel::handle()            filet de sécurité : toujours une réponse JSON
      → Router::dispatch()      trouve la route, extrait les paramètres typés, sinon 404 ou 405
          → contrôleur          fonction déclarée par l'application, renvoie une Response
  → Response::send()            statut, en-têtes, corps JSON
```

## Contenu

| Fichier | Rôle |
|---|---|
| `autoload.php` | Autoloader PSR-4 : `Framework\Http\Request` → `src/Http/Request.php` |
| `src/Http/Request.php` | Requête immuable, lecture du corps JSON (400 si invalide) |
| `src/Http/Response.php` | Réponse JSON, format d'erreur unique `code`, `message`, `details` |
| `src/Http/HttpException.php` | Erreur prévue avec un statut HTTP (404, 409, 422…) |
| `src/Routing/Route.php` | Modèle de chemin (`/rooms/{id:int}`) compilé en expression régulière |
| `src/Routing/Router.php` | Déclaration des routes, groupes de préfixes, 404 et 405 |
| `src/Kernel.php` | Transforme toute exception en réponse JSON, sans fuite d'information |
| `src/Database/Database.php` | PDO : requêtes préparées, transactions, connexion paresseuse |

## Tests

```bash
php frameworks/php/tests/run.php                              # sans base : les tests SQL sont ignorés
docker compose exec api php frameworks/php/tests/run.php      # avec la base du docker compose
```

## Pas encore fait

Conteneur d'injection de dépendances, validation des entrées, CORS, authentification, limitation du débit (SKO-27).
