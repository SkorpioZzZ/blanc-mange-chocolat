# Journal IA : dictionnaire des données et architecture du framework PHP (SKO-22, SKO-27)

- **Date** : 22 décembre 2026
- **Outil** : Claude (Claude Code), à la demande d'Alexandre
- **Objectif** : écrire les deux documents de conception manquants (A2 et A3).

## Prompt (résumé)

Compléter les tickets ouverts : dictionnaire des données, schéma du cycle de requête et UML d'au moins 15 classes pour le framework PHP.

## Résultat

- `docs/dictionnaire-donnees.md` : 14 tables, 88 colonnes.
- `docs/architecture-framework-php.md` : cycle de requête, points d'arrêt, diagramme de 26 classes et interfaces.

## Vérifications

- Types, valeurs vides et défauts comparés par script à une base PostgreSQL 18 créée avec les migrations 0001 à 0007 : aucun écart. Les colonnes « règles » et « validation » ont été relues à la main.
- Liste des classes du diagramme comparée au code : identique.
- Requêtes envoyées au vrai Kernel : 204, 400, 401, 404, 405, 415 et 422 conformes au schéma. Le 429 et le 500 n'ont pas été rejoués ici.

## Analyse critique

- Bug trouvé en écrivant le dictionnaire : supprimer un compte qui a déjà été juge est refusé par la base. Documenté, pas corrigé ici.
- Les validations du moteur viennent d'une branche pas encore fusionnée (SKO-31) : à revérifier après la fusion.
- Le framework n'a ni classe abstraite ni trait, alors que le sujet en demande un usage justifié.
