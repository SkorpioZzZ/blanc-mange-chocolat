# Journal IA : mesures SQL et index (30 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.6), à la demande d'Alex.
- **Objectif** : optimiser au moins 3 requêtes avec EXPLAIN avant / après (SKO-50, sujet B2).

## Prompt (résumé)

Avancer sans attendre sur les mesures SQL prévues pour le 10 janvier.

## Résultat

- Migration 0015 (3 index ajoutés, 1 supprimé), historique et classement général réécrits, script de mesure rejouable, document `docs/mesures-sql.md`.

## Corrections apportées pendant la session

- Deux idées de l'IA pour accélérer la vue `participation_jouee` ont dégradé d'autres requêtes. Elles semblaient bonnes sur le papier : seule la mesure sur PostgreSQL 18 l'a montré. Rejetées.
- Un index prévu sur `participation` a été retiré : gain trop faible.

## Analyse critique

- **À savoir expliquer** : lire un plan (Seq Scan, Index Scan, Index Only Scan, Sort) ; index partiel ; `INCLUDE` ; pourquoi un index ralentit les écritures ; pourquoi il n'aide pas quand on lit toute la table.
- **Limite** : la base « volume » est artificielle (1 manche par partie). Elle montre une tendance, pas les temps d'un vrai jeu.
