# Journal IA — Écrans du chat et de la revanche (30 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.6), à la demande d'Alex.
- **Objectif** : coder l'écran du chat (SKO-42) et le bouton de revanche (SKO-43), dont l'API existait déjà.

## Prompt (résumé)

Aatish n'a pas répondu : avancer sur les écrans du chat et de la revanche, sans toucher aux écrans hors partie.

## Résultat

- `composants/Chat.js` : bouton en bas de l'écran et panneau, disponibles en salle d'attente, pendant la partie et à la fin.
- `PageSalle.js` : bouton « Revanche » ou « Rejoindre la revanche » sur l'écran de fin.
- Aucun changement de l'API ni du contrat OpenAPI.

## Vérifications

- 109 tests de l'API et 12 tests du front réussis.
- Script joué dans Chromium à trois joueurs (deux ordinateurs, un téléphone) : discussion, message contenant du HTML, limite d'envoi, partie complète, deux clics « Revanche » en même temps.

## Analyse critique

- **À savoir expliquer** : pourquoi `dernierMessageId` est lu à chaque réponse et pas seulement quand la version change ; pourquoi `onMount` n'est pas rappelé en passant de `/salle/12` à `/salle/13` ; pourquoi le texte d'un joueur ne peut pas s'exécuter.
- **Choix faits sans décision d'équipe** : le chat est fermé à l'arrivée ; fermé, il affiche « Nouveau » sans compter les messages, ce qui évite une requête par message et par joueur.
- **Limites** : on ne peut pas signaler un message. Après un rechargement de la page, « Nouveau » réapparaît même si tout était lu.
