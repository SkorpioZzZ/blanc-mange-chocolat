# ADR-0002 : Choix de la base de données

- Date : 18 décembre 2026
- Statut : brouillon (à relire et reformuler par Alexandre)
- Auteur : Alexandre (premier jet rédigé avec Claude, IA)
- Ticket : SKO-10

## Contexte

Le sujet laisse le choix entre MySQL, MariaDB et PostgreSQL, à justifier par un ADR. Le cahier des charges v1.1 propose PostgreSQL, sans le justifier.

Ce que le jeu attend de la base :

- des transactions sur toute action qui touche plusieurs tables (poser une carte, voter, changer de phase) ;
- un numéro de version par partie pour refuser les actions concurrentes (verrou optimiste, voir ADR-0001) ;
- des dates précises pour horodater les réponses côté serveur et stocker la fin de chaque phase ;
- des migrations versionnées et un seed d'au moins 50 joueurs et 1 000 parties ;
- un accès par PDO avec requêtes préparées uniquement, sans ORM.

Volume attendu : quelques parties simultanées de 3 à 8 joueurs, environ 8 requêtes par seconde par partie. Les trois bases tiennent cette charge sans difficulté : la performance ne départage pas.

## Options étudiées

Les trois répondent à l'essentiel : transactions, verrous de ligne, clés étrangères, contraintes CHECK, fractions de seconde sur les dates, pilote PDO officiel. Les différences sont secondaires.

### 1. PostgreSQL

- Avantages : les migrations s'exécutent dans une transaction (un `CREATE TABLE` ou `ALTER TABLE` raté est annulé en entier) ; `INSERT … RETURNING` renvoie la ligne créée en une requête ; type `TIMESTAMPTZ` (date avec fuseau) ; index partiels (ex. unicité seulement sur les lignes actives).
- Inconvénients : moins présent que MySQL chez les hébergeurs mutualisés et dans les tutoriels PHP ; quelques syntaxes propres (`SERIAL`/`IDENTITY`, guillemets doubles pour les noms).

### 2. MySQL

- Avantages : très répandu avec PHP, beaucoup de documentation et d'outils (phpMyAdmin) ; probablement la base la plus vue en cours.
- Inconvénients : une instruction de structure (`CREATE`, `ALTER`) valide automatiquement la transaction en cours, donc une migration ratée peut laisser la base à moitié modifiée ; pas de `RETURNING` (il faut `lastInsertId()` puis un `SELECT`).

### 3. MariaDB

- Avantages : très proche de MySQL (mêmes outils), libre, et accepte `INSERT … RETURNING`.
- Inconvénients : même limite que MySQL sur les instructions de structure dans une transaction ; s'éloigne de MySQL au fil des versions, donc la documentation MySQL n'est pas toujours valable.

## Décision

Nous retenons **PostgreSQL** (image Docker `postgres:18`).

Raisons, par ordre d'importance :

1. Les migrations versionnées sont un livrable : avec PostgreSQL, une migration échoue ou réussit en entier, ce qui évite de réparer la base à la main.
2. C'est la base proposée par le cahier des charges et déjà en place dans le `docker-compose.yml` et la classe `Database` du framework PHP (SKO-9).
3. `RETURNING` et `TIMESTAMPTZ` simplifient un peu le code de l'API, sans être indispensables.

Ces raisons ne sont pas décisives à elles seules : MySQL ou MariaDB conviendraient aussi pour ce projet. Le choix se fait surtout sur la sécurité des migrations et l'existant.

> À compléter par Alexandre : ton expérience avec chaque base (si tu connais mieux MySQL, le dire et expliquer pourquoi PostgreSQL reste acceptable).

## Conséquences

- Le pilote PDO utilisé est `pdo_pgsql` (déjà installé dans l'image PHP). Le DSN `pgsql:` est construit dans `Database::fromEnvironment()`.
- Le SQL des migrations est écrit pour PostgreSQL. Passer à MySQL plus tard demanderait de réécrire les migrations et les requêtes qui utilisent `RETURNING`.
- Les dates sont stockées en `TIMESTAMPTZ` et en UTC ; le serveur calcule les fins de phase, jamais le client.
- Il faut savoir lire les messages d'erreur PostgreSQL et utiliser `psql` (ou un client graphique) pour la démonstration.
