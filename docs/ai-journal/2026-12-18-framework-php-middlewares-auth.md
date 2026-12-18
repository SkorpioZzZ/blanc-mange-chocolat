# Journal IA — framework PHP : middlewares, conteneur, validation, erreurs, authentification (18 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.5), à la demande d'Alex.
- **Objectif** : compléter le framework PHP (`frameworks/php/`) avec les briques génériques exigées par B1 : chaîne de middlewares, conteneur d'injection de dépendances, validation des entrées, gestion centralisée des erreurs, authentification.

## Prompt (résumé)

« Compléter le framework PHP sur une branche partant de feat/php-router-database : chaîne de middlewares, conteneur DI, validation des entrées, gestion centralisée des erreurs (réponses JSON propres, aucune fuite d'information) et authentification (inscription, connexion, sessions sécurisées, password_hash, CSRF si pertinent pour l'API). Tout générique, sans règle de l'application, avec des tests. Code clair et commenté, à expliquer au jury. »

## Résultat

- `Middleware` + `Pipeline` (Kernel, groupes, routes), CORS, corps JSON, limitation du débit (fichiers + `flock`).
- `Container` : autowiring par Reflection, `set` / `factory` / `bind` / `instance`, détection des cycles.
- `Validator` : 13 règles, 422 détaillée par champ, `extend()`.
- `ErrorHandler` : HttpException → réponse, autre exception → 500 neutre + journal, avertissements PHP convertis.
- `Auth` : `PasswordHasher`, `TokenService` (jeton opaque, SHA-256 stocké, 8 h), `DatabaseTokenStore` (table et colonnes configurables), `Authenticator`, `AuthMiddleware`.
- 36 nouveaux tests (61 + 6 sur PostgreSQL), test de généricité. Vérifié avec PHP 8.3 en local et PostgreSQL 16, puis à la main avec le serveur intégré (204 CORS, 404, 405, 415, 400).

## Corrections apportées pendant la session

- Le conteneur construisait une classe pour un paramètre optionnel typé (ex. `?Closure $x = null`) : il n'utilise maintenant le conteneur que si le service est déclaré, sinon il garde la valeur par défaut.
- Le test de généricité a révélé des termes de l'application déjà présents dans les commentaires et les tests du socle (« rooms », « manche ») : exemples remplacés par des termes neutres.
- Une expression régulière contenant « | » cassait le découpage des règles : les règles peuvent être données en tableau.

## Analyse critique

- **Code généré** : Alex doit pouvoir expliquer en priorité `Container::get()`/`build()`, `Pipeline::handle()` et `Router::dispatch()` (cœur cité par le sujet).
- **Choix à défendre** : jeton dans l'en-tête `Authorization` plutôt que cookie de session (pas de CSRF, pas de verrou de session PHP qui sérialiserait les requêtes de l'interrogation courte) ; contrepartie : un jeton lisible par le JS est volable par une XSS.
- **Limites connues** : fenêtre fixe pour le débit (jusqu'à 2 × la limite à cheval sur deux fenêtres) ; stockage du débit en fichiers, valable sur un seul serveur ; `X-Forwarded-For` ignoré (derrière un proxy, toutes les requêtes auraient la même IP) ; pas de tests sous PHP 8.4 (image Docker), seulement 8.3.
- **Non fait** : configuration `.env` chargée par le framework, query builder, Repository, migrations, CLI, répartiteur d'événements.
