# 2026-12-28 — Salle d'attente : joueurs absents

- **Objectif** : un onglet fermé ne doit plus bloquer le lancement d'une partie.
- **Prompt** : « Salle d'attente : retirer les joueurs absents depuis 60 secondes », en traitant l'hôte absent et le joueur qui revient.
- **Résultat** : les absents (aucun appel à `/state` depuis 60 s) ne comptent plus pour « tous prêts » ; ils sont retirés au lancement. Hôte absent : le rôle passe au joueur connecté arrivé le plus tôt. 6 tests (ABS-01 à 06), 66/66.
- **Corrections** : la première version laissait relancer une partie déjà en cours (LOB-12 en échec, 500 au lieu de 409) ; ajout du contrôle du statut avant le calcul.
- **Analyse critique** : retirer les absents au bout de 60 s *pendant* l'attente aurait été dangereux : le front arrête d'interroger quand l'onglet est masqué, donc un joueur parti copier le code dans une autre appli aurait été exclu. Limite qui reste : un hôte qui masque son onglet plus de 60 s perd le rôle d'hôte.
