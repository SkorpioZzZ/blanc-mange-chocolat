# ADR-0001 : Mécanisme de synchronisation des parties

- Date : 2 décembre 2026
- Statut : proposé (à valider par l'équipe)
- Auteur : Aatish
- Ticket : SKO-11

## Contexte

Blanc Mangé Chocolat est un jeu d'ambiance en temps limité (angle B) : de 3 à 8 joueurs agissent en même temps pendant des phases chronométrées (pose des cartes, choix ou vote). Chaque navigateur doit voir le même état de la partie : arrivée et départ des joueurs, phase en cours, cartes révélées, scores.

Contraintes du sujet :

- mécanisme à choisir entre interrogation courte, interrogation longue et Server-Sent Events ; le WebSocket n'est autorisé qu'en fonctionnalité supplémentaire ;
- compte à rebours synchronisé par le serveur, avec moins d'1 seconde d'écart entre les joueurs ;
- réponses horodatées par le serveur, aucune acceptée après la fin de la phase ;
- pause des échanges quand l'onglet est masqué et fréquence adaptative ;
- gestion des versions de l'état et comportement en cas de perte de connexion ;
- jeu utilisable avec un réseau lent (profil « 3G lente ») ;
- au moins une mesure de sobriété.

Contexte technique : API en PHP orienté objet servie par Apache, front en JavaScript natif avec notre framework maison.

## Options étudiées

### 1. Interrogation courte (short polling)

Le navigateur demande l'état de la partie à intervalle régulier.

- Avantages : requêtes courtes, sans impact particulier sur PHP et Apache ; simple à écrire avec `fetch`, les Promises et `setTimeout` ; pause de l'onglet et fréquence adaptative faciles à mettre en place ; robuste sur un réseau lent.
- Inconvénients : un changement est vu avec un retard maximal égal à l'intervalle ; des requêtes inutiles quand rien ne change.

### 2. Interrogation longue (long polling)

Le navigateur envoie une requête, et le serveur ne répond qu'au premier changement ou après un délai.

- Avantages : changements vus presque immédiatement, moins de requêtes inutiles.
- Inconvénients : chaque joueur bloque un processus PHP en attente ; gestion des délais et des requêtes qui se croisent plus délicate ; fragile sur un réseau lent.

### 3. Server-Sent Events (SSE)

Le serveur garde une connexion ouverte et pousse les changements au navigateur.

- Avantages : changements immédiats, reconnexion automatique prévue par le navigateur.
- Inconvénients : une connexion PHP ouverte en permanence par joueur ; écriture d'un flux côté PHP plus complexe ; la pause quand l'onglet est masqué est moins naturelle.

## Décision

Nous retenons l'**interrogation courte adaptative**, avec un numéro de version de l'état.

### Fréquence

| Situation | Intervalle |
|---|---|
| Partie : phase de pose, de choix ou de vote | 1 seconde |
| Lobby et salle d'attente | 3 secondes |
| Onglet masqué | arrêt ; reprise immédiate au retour (événement `visibilitychange`) |

### Versions de l'état

- Chaque partie a un numéro de version qui augmente à chaque changement d'état (arrivée d'un joueur, carte posée, changement de phase…).
- Le navigateur envoie la dernière version qu'il connaît : `GET /api/rooms/{roomId}/state?since=12`.
- Si la version n'a pas changé, le serveur renvoie une réponse minimale sans l'état complet. Sinon, il renvoie l'état complet et la nouvelle version.
- Les cartes des autres joueurs ne sont jamais incluses avant la révélation.

### Compte à rebours

Le chrono ne dépend pas de la fréquence d'interrogation :

1. Le serveur envoie l'heure de fin de la phase (`phaseEndsAt`) et son heure actuelle (`serverTime`).
2. Le navigateur calcule le décalage entre son horloge et celle du serveur.
3. Le navigateur affiche le compte à rebours lui-même, corrigé de ce décalage.

Tous les joueurs voient donc la même fin de phase, à moins d'1 seconde près. Le serveur reste l'arbitre : il horodate chaque carte ou vote à sa réception et refuse ceux qui arrivent après `phaseEndsAt`.

### Perte de connexion

- En cas d'échec, nouvelles tentatives espacées de 1, 2, 4 puis 8 secondes (8 secondes au maximum ensuite), avec un message « Reconnexion… » visible et annoncé aux lecteurs d'écran.
- Au retour de la connexion, le navigateur redemande l'état complet (sans `since`).
- Côté règles, un joueur a 60 secondes pour revenir avant que ses cartes soient retirées de la manche en cours.

## Conséquences

- L'API doit prévoir la route de synchronisation `GET /api/rooms/{roomId}/state?since={version}` et une colonne de version sur la table des parties. Ce numéro sert aussi à gérer les actions concurrentes.
- Le client HTTP du framework JS doit gérer le délai maximal, les nouvelles tentatives et les états de chargement.
- Le framework JS fournit un service de synchronisation générique (intervalle réglable, pause onglet masqué, nouvelles tentatives), sans aucune notion du jeu.
- Mesure de sobriété : pas de renvoi de l'état complet quand rien ne change, et aucune requête quand l'onglet est masqué.
- Charge estimée : 8 joueurs à 1 requête par seconde, soit environ 8 requêtes par seconde par partie en cours, ce qui convient au périmètre du projet.
- Évolution possible : passer aux Server-Sent Events, ou au WebSocket en fonctionnalité supplémentaire, en remplaçant seulement le service de synchronisation.
