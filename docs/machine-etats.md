# Machine à états (SKO-19)

Le serveur utilise ces états pour savoir si une action est permise.
Une action hors de son état est refusée (erreur 409) et journalisée.
Seuls deux déclencheurs existent : une action de joueur validée par le serveur, ou la fin d'un minuteur.

Les noms d'états sont ceux des colonnes `room.statut` et `manche.statut` du modèle de données (SKO-22).

## Partie (`room.statut`)

| Depuis | Déclencheur | Vers |
|---|---|---|
| attente | au moins 3 joueurs, tous prêts | prete |
| prete | un joueur quitte la room (moins de 3 ou pas tous prêts) | attente |
| prete | l'hôte lance la partie | en_cours |
| en_cours | critère de fin atteint, un seul joueur en tête | terminee |
| attente / en_cours | moins de 3 joueurs pendant 120 s | abandonnee |

États finaux : terminee, abandonnee.

Si le critère de fin est atteint avec plusieurs joueurs à égalité en tête, la partie reste `en_cours` et une manche de départage est jouée (voir plus bas).

## Manche (`manche.statut`)

Les trois types de manches (Classique, Éliminatoire, Éclair) suivent les mêmes états.
Seuls la durée de pose et le calcul des points changent.

| Depuis | Déclencheur | Vers |
|---|---|---|
| pose | tous ont posé, ou fin du minuteur de pose | vote |
| pose | fin du minuteur sans aucune proposition | annulee |
| vote | le juge a choisi (mode Juge) ou tous ont voté (mode Collectif) | resultat |
| vote | fin des 45 s avec au moins une voix | resultat |
| vote | fin des 45 s sans aucune voix | annulee |
| resultat | points et bonus enregistrés | terminee |

États finaux d'une manche : terminee, annulee.
Après une manche finie : si le critère de fin est atteint, fin de partie, sinon nouvelle manche avec le juge suivant.

La révélation de la carte noire et des propositions est une animation côté navigateur, pas un état du serveur.
Le serveur n'envoie les propositions, toujours anonymes, qu'à partir de l'état `vote`.

Minuteur de pose : 60 s, plus 20 s par trou supplémentaire de la carte noire (20 s en manche Éclair).

## Qui pose, qui vote

- **Mode Juge** : tous posent sauf le juge. Seul le juge choisit.
- **Mode Collectif** : tous posent, juge compris. Tous votent. Le juge existe aussi dans ce mode (CDC 2.3) : sa voix départage les égalités.
- Personne ne vote pour sa propre proposition (proposé sur SKO-22, à confirmer : les règles v1 l'autorisaient).

## Égalités pendant une manche

Chaque manche désigne exactement un gagnant (ou un perdant en Éliminatoire), pour que la partie ne puisse jamais rester bloquée.

**Classique et Éclair, mode Collectif** : la proposition avec le plus de voix gagne. En cas d'égalité :

1. si le juge a voté pour l'une des propositions à égalité, elle gagne ;
2. sinon (le juge a voté pour une autre proposition, n'a pas voté ou est déconnecté), la proposition posée en premier gagne, selon l'heure de réception enregistrée par le serveur.

**Éliminatoire, mode Collectif** : on vote pour la proposition la plus nulle, son auteur perd 1 point (jamais en dessous de 0). En cas d'égalité, la même règle s'applique à l'envers : la voix du juge d'abord, sinon le plus lent à poser perd le point.

En mode Juge, il n'y a pas d'égalité possible : le juge choisit une seule proposition.

## Fin de partie et manche de départage

Si le critère de fin est atteint et que plusieurs joueurs sont à égalité en tête, on joue une manche de départage (`manche.est_departage`) :

- type Classique ;
- seuls les joueurs à égalité posent ;
- mode Juge : le juge est le prochain joueur qui n'est pas à égalité. Si tous les joueurs sont à égalité, la manche se joue en mode Collectif ;
- mode Collectif : tous votent, avec les règles d'égalité ci-dessus.

Comme chaque manche a un seul gagnant, une manche de départage suffit.
Si elle est annulée (aucune proposition ou aucune voix), on en rejoue une. Après deux annulations de suite, les joueurs à égalité partagent la victoire.

## Bonus de rapidité

Pendant la pose, le serveur enregistre l'heure de réception de chaque pose complète.
À l'attribution des points, le premier à avoir posé gagne +1 (+2 en manche Éclair) si sa proposition reçoit au moins une voix (en mode Juge : si elle est choisie).
Pas de bonus en manche Éliminatoire.

## En attente de décision

- Types de manches : Classique, Éliminatoire « perte d'1 point » et Éclair, proposés sur SKO-18 le 18 déc. et pas encore validés par Axel.
- Délai sous 3 joueurs : 120 s ici, 60 s dans l'analyse des risques (SKO-25). Une seule valeur à reporter partout.
