# Journal IA — API des comptes, SKO-29 (21 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.5), à la demande d'Alex.
- **Objectif** : coder dans `game/api` les routes de comptes du contrat OpenAPI (inscription, connexion, invité, déconnexion, profil), en s'appuyant sur l'authentification du framework PHP.

## Prompt (résumé)

« Tu peux t'occuper de SKO-29 ? » (ticket : pseudo 3 à 20 caractères, mot de passe haché, codes d'erreur identiques à `docs/openapi.yaml`, routes testées contre la base Docker).

## Résultat

- `game/api/autoload.php` : autoloader PSR-4 du préfixe `Game\`.
- `game/api/src/App.php` : services, routes et middlewares réunis, pour que les tests montent exactement la même application que `public/index.php`.
- `Compte/JoueurRepository` (implémente `UserStore` du framework, table `joueur`) et `Compte/CompteController` (7 routes).
- `DatabaseTokenStore` branché sur la table `session` (colonnes `jeton_hash`, `joueur_id`, `expire_a`).
- Limitation du débit : connexion 10 essais/min/IP, inscription et invité 20/h/IP.
- 20 tests (`game/api/tests/run.php`) contre PostgreSQL 18, dans une base `<DB_NAME>_test` séparée.

## Corrections apportées pendant la session

- Vérifié que les tests échouent vraiment quand on retire la règle de format du pseudo (2 tests passent au rouge, la base renvoie une erreur de contrainte → 500).

## Analyse critique

- **À savoir expliquer** : pourquoi la connexion renvoie la même erreur pour un pseudo inconnu et un mauvais mot de passe ; pourquoi l'inscription, elle, dit forcément « pseudo déjà pris » (impossible autrement, d'où la limite de débit sur l'inscription) ; pourquoi le jeton est stocké en SHA-256 et le mot de passe en bcrypt.
- **Limites connues** : limite de connexion par IP seulement (une attaque répartie sur plusieurs IP contre un même pseudo n'est pas freinée) ; un invité ne peut pas se reconnecter après expiration de son jeton (8 h) et son pseudo reste pris ; l'avatar du contrat n'est pas géré (pas de colonne, marqué Should) ; tests lancés en PHP 8.3 sur la machine de l'assistant, pas dans l'image PHP 8.4 (le dépôt Debian n'était pas joignable pour construire l'image).
- **Non fait (hors ticket)** : `GET /api/me/export` et `GET /api/me/history` (RGPD, dépendent des parties).
