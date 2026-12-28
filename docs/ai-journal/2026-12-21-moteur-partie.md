# Journal IA — Moteur de partie côté serveur, SKO-31 (21 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.5), à la demande d'Alex.
- **Objectif** : faire vivre dans `game/api` la machine à états de `docs/machine-etats.md` : distribution des cartes, pose chronométrée, vote ou choix du juge, points et bonus, types de manches, fin de partie et départage, abandon sous 3 joueurs.

## Prompt (résumé)

« Mets à jour Linear si besoin et passe à la suite » (la suite = SKO-31 ; critère de fin du ticket : une partie complète se joue via l'API, prouvée par des tests).

## Résultat

- `Partie/Regles` : les règles en fonctions pures (types de manches, durées, désignation du gagnant avec les égalités, points et bonus). Testées sans base.
- `Partie/MoteurPartie` : enchaînement des étapes, minuteurs, transactions. `Partie/PartieRepository` (SQL seul), `Partie/PartieVue` (ce que chaque joueur a le droit de voir), `Partie/PartieController` (main, pose, vote).
- Minuteurs : l'échéance est stockée en base ; la première requête qui arrive après elle (interrogation courte ou action) fait avancer la partie, sous le verrou de la room. Heure de PostgreSQL uniquement.
- Migration 0008 (`room.sous_effectif_depuis`) pour la règle des 120 s. Le jeu de cartes de secours est maintenant chargé à chaque `migrate` (sans lui, impossible de lancer une partie).
- 22 tests (6 `ReglesTest`, 16 `PartieTest`) : parties complètes en mode Juge (par manches et par points), Collectif, Éliminatoire, départage, victoire partagée, abandon, actions illégales, idempotence, et un vrai test de concurrence à deux processus (une pose bloquée par le verrou, qui voit ensuite l'échéance passée et reçoit `TIME_UP`).

## Corrections apportées pendant la session

- Un test supposait qu'un joueur restait seul en tête après 3 manches : avec le bonus Éclair (+2), deux joueurs finissaient à égalité et le moteur lançait, à raison, une manche de départage. C'était le test qui avait tort.
- Une pose en retard recevait `WRONG_PHASE` au lieu de `TIME_UP` quand une autre interrogation avait constaté l'échéance juste avant. Règle corrigée : un joueur attendu dont l'étape est passée reçoit `TIME_UP`.
- Le mode effectif d'une manche de départage (Juge ou Collectif) se recalculait après l'attribution des points et pouvait changer à l'affichage du résultat. Il se calcule maintenant avec les scores d'avant la manche.

## Analyse critique

- **À savoir expliquer à l'oral** : pourquoi il n'y a pas de tâche planifiée pour les minuteurs ; pourquoi deux navigateurs qui voient le minuteur expirer en même temps ne font pas avancer la manche deux fois (verrou + relecture) ; pourquoi `clock_timestamp()` et pas `now()` ; pourquoi les auteurs ne sortent que dans `dernierResultat`.
- **Choix faits sans décision d'équipe** (listés dans `docs/machine-etats.md`, réglables dans `Regles.php`) : ordre des types (Classique, Éclair, Éliminatoire), 8 s d'affichage du résultat, pas de bonus en départage, manches annulées comptées dans « nombre de manches », minuteurs non suspendus sous 3 joueurs.
- **Limites connues** : les identifiants de propositions sont croissants ; un joueur qui note l'ordre d'apparition dans `aPose` pourrait deviner qui a posé quoi. Le contenu « hard » n'a pas encore de cartes (le moteur prend le jeu classique). Tests lancés en PHP 8.3 hors de l'image PHP 8.4.
