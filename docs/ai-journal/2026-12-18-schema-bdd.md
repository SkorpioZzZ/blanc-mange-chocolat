# Journal IA : schéma PostgreSQL du jeu (SKO-22)

- **Date** : 18 décembre 2026
- **Outil** : Claude (Claude Code), à la demande d'Alexandre
- **Objectif** : traduire le MCD v2 d'Axel et la relecture du 18 déc. en migrations PostgreSQL 18, avec un seed d'au moins 1 000 parties terminées, branché sur Docker.

## Prompt (résumé)

Produire le schéma du jeu en migrations SQL versionnées, intégrer les corrections de la relecture SKO-22 et la décision SKO-18 (Classique, Éliminatoire « perte d'1 point », Éclair), respecter la 3FN avec CHECK et clés étrangères, ajouter un seed de 1 000 parties et un document MCD/MLD.

## Résultat

- 5 migrations, 14 tables et une vue `classement`.
- Seed qui simule les parties en suivant la machine à états (mains, pose, votes, égalités, bonus, départage).
- Script de tests de contraintes (19 écritures interdites refusées) et contrôles des règles sur les données générées (0 anomalie).

## Corrections apportées pendant la session

- Un CHECK `nb_trous BETWEEN 1 AND 3` acceptait une carte noire sans trou (un CHECK qui vaut NULL passe). Découvert par le script de tests, corrigé par `IS NOT NULL`.
- Conflit de noms entre une variable PL/pgSQL `i` et une colonne `generate_series(...) AS i` dans le seed.

## Analyse critique

- L'IA a supprimé `room.vainqueur_id` (déductible des scores) : choix à valider par l'équipe.
- Elle a relevé une incohérence de la machine à états : avec le bonus de rapidité, une manche de départage ne garantit pas un gagnant unique.
- Le seed copie les cartes de secours (cartes générées par combinaison) : il ne teste pas la génération par IA.
- Non testé ici : la construction de l'image PHP (réseau de l'environnement de l'IA bloqué), seulement la base et les migrations.
