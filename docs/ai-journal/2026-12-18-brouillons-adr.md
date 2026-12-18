# Journal IA — brouillons d'ADR base de données, DI et authentification (18 décembre 2026)

- **Outil** : Claude (Claude Code), à la demande d'Alex.
- **Objectif** : préparer trois ADR exigés par le sujet (A2) et le ticket SKO-10/SKO-27, pour qu'Alex les reprenne avec ses mots.

## Prompt (résumé)

« Rédiger des brouillons d'ADR dans docs/adr/ : la base de données (PostgreSQL face à MySQL et MariaDB, comparés honnêtement, sans inventer d'argument décisif), puis l'injection de dépendances et l'authentification du framework PHP, cohérents avec le code. Une page chacun : contexte, options, décision, conséquences. »

## Résultat

- `0002-base-de-donnees.md`, `0003-conteneur-injection-dependances.md`, `0004-authentification-api.md`, au format de l'ADR-0001.
- Noms de classes et choix des ADR 0003 et 0004 alignés sur la branche `feat/php-middleware-auth` (en cours au moment de la rédaction).

## Corrections apportées pendant la session

- Première version de l'ADR-0004 sans la durée de vie du jeton ni la défense CSRF par `Content-Type` : complétée d'après le code du framework.

## Analyse critique

- **Choix de la base** : l'écart entre les trois bases est faible pour ce projet. L'ADR le dit ; l'argument principal (migrations transactionnelles) est réel mais pas décisif. Il manque l'expérience personnelle d'Alex, à ajouter.
- **À vérifier** : les noms de classes cités dans les ADR 0003 et 0004 doivent être revérifiés une fois la branche du framework fusionnée.
- **Décisions laissées ouvertes** : stockage du jeton côté front (mémoire ou `sessionStorage`).
- **Risque pour la soutenance** : un ADR rédigé par une IA se reconnaît et se défend mal. Alex doit le reformuler et savoir justifier chaque option écartée.
