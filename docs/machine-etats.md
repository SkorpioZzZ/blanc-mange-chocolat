# Machine à états (SKO-19)

Le serveur utilise ces états pour savoir si une action est permise.
Une action hors de son état est refusée (erreur 409) et journalisée.
Seuls deux déclencheurs existent : une action de joueur validée par le serveur, ou la fin d'un minuteur.

## Partie

| Depuis | Déclencheur | Vers |
|---|---|---|
| en attente | au moins 3 joueurs, tous prêts | prête |
| prête | l'hôte lance la partie | en cours |
| en cours | critère de fin atteint | terminée |
| en attente / en cours | moins de 3 joueurs pendant 120 s | abandonnée |

États finaux : terminée, abandonnée.

## Manche Classique (mode Juge)

| Depuis | Déclencheur | Vers |
|---|---|---|
| révélation carte noire | pause de 3 s | pose des cartes |
| pose des cartes | tous ont posé, ou fin du minuteur | révélation des propositions |
| pose des cartes | fin du minuteur sans aucune proposition | annulée |
| révélation des propositions | affichage terminé | choix du juge |
| choix du juge | le juge choisit | attribution des points |
| choix du juge | fin des 45 s | annulée |
| attribution des points | points et bonus calculés | terminée |

Après « terminée » ou « annulée » : si le critère de fin est atteint, fin de partie (manche de départage en cas d'égalité), sinon nouvelle manche avec le juge suivant.

En mode Collectif : « choix du juge » devient « vote ». En cas d'égalité, la voix du juge départage.

## Bonus de rapidité

Pendant la pose, le serveur enregistre l'heure de réception de chaque pose complète.
À l'attribution des points, le premier à avoir posé gagne +1 si sa carte est choisie.

## À compléter

Manches Éliminatoire et Enchères : en attente de la décision sur SKO-18.