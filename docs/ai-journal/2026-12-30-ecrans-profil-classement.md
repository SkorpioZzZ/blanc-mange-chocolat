# Journal IA — Écrans Profil et Classement (30 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.6), à la demande d'Alex.
- **Objectif** : afficher l'historique (SKO-44) et le classement général (SKO-45), et ajouter le bouton d'export des données (SKO-51).

## Prompt (résumé)

Avancer sur les écrans hors partie, sans toucher au choix de l'avatar ni aux écrans de partie.

## Résultat

- Pages `/profil` et `/classement`, composant partagé `ListePaginee`, fichier `telecharger.js`, menu dans l'en-tête (barre du bas sur téléphone).
- 4 tests Node (FR-20 à FR-23) et un parcours complet lancé par l'IA dans Chromium (ordinateur, 390 px, 320 px).

## Corrections apportées pendant la session

- `PageClassement` était d'abord une simple fonction : notre framework n'accepte que des classes `Component`. Les tests Node passaient, seul le navigateur a montré l'erreur.
- Une partie dépliée en page 1 laissait dépliée une autre partie en page 2 : le DOM virtuel compare par position, sans clé. Les lignes sont refermées à chaque changement de page.
- À 320 px, le menu et le tableau débordaient.

## Analyse critique

- **À savoir expliquer** : pourquoi un lien simple ne peut pas télécharger l'export (jeton) ; à quoi sert un `Blob` ; pourquoi une seule requête à la fois dans `ListePaginee`.
- **Limites** : 20 lignes par page est écrit à deux endroits (API et front). Le classement ne dit pas à un joueur sur quelle page il se trouve. L'avatar affiché est encore calculé d'après l'identifiant.
