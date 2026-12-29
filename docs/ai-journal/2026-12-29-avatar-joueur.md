# Journal IA — avatar du joueur, côté serveur, SKO-41 (29 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.6), à la demande d'Alex.
- **Objectif** : enregistrer l'avatar choisi par le joueur et le montrer aux autres, pour qu'Aatish puisse faire l'écran de choix.

## Demande (résumé)

Message d'Aatish transmis par Alex : « faut une colonne avatar en base + PATCH /api/me ». Répartition : Alex la base et l'API, Aatish l'écran.

## Résultat

- Migration 0013 : `joueur.avatar`, un numéro d'image. Au hasard par défaut ; les joueurs existants gardent le visage que le front leur donnait (`id % 6`).
- `PATCH /api/me` accepte `pseudo`, `avatar`, ou les deux.
- `avatar` ajouté partout où l'API renvoie un joueur : session, profil, participants de la room, classement final.
- Supprimer son compte efface aussi le choix d'avatar.
- Tests CPT-24 à CPT-27, CPT-01, CPT-15 et LOB-01 adaptés.

## Analyse critique

- **Contrat modifié** : l'OpenAPI prévoyait un texte (`bonbon-rose`), jamais codé. Remplacé par un numéro, car les images s'appellent déjà `0.webp` à `5.webp`. L'avatar est aussi retiré du contrat à l'inscription, où il n'était pas géré.
- **Limite** : changer d'avatar n'augmente pas `room.version`. Dans une room, les autres le voient au prochain changement de la room (même comportement que le pseudo).
- **Limite** : tests lancés en PHP 8.3 et PostgreSQL 16, pas dans les images Docker du projet.
