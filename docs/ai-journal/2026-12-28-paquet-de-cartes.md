# Journal IA — Paquet de cartes du jeu, SKO-35 (28 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.6), à la demande d'Alex.
- **Objectif** : remplacer les cartes provisoires, fabriquées par combinaison (« un hamster en trottinette »), par un vrai paquet rédigé, chargé en base et utilisé par le moteur.

## Prompt (résumé)

« Il faut que l'on avance » : reprendre SKO-35. Consigne : textes originaux en français, sans reprendre les cartes d'un jeu existant.

## Résultat

- `seeds/001_cartes_secours.sql` réécrit : 100 cartes noires et 304 blanches classiques, 30 noires et 80 blanches « hard ». Une ligne = une carte.
- Le fichier fait foi : il vide `carte_secours` puis la recharge, dans une transaction. Les parties gardent leur propre copie.
- `PartieRepository::preparerCartes` : une room « hard » reçoit les cartes classiques et les cartes hard. Avant, elle n'aurait reçu que les cartes hard dès la première écrite.
- 7 tests (`CartesTest.php`) : taille du paquet, trous, grammaire, doublons, séparation classique / hard, rechargement.

## Corrections apportées pendant la session

- L'ancien paquet contenait « tout le monde parlait de ____ », qui donnait « de le facteur ». Ces tournures sont maintenant interdites par un test.
- `PAR-01` attendait 80 cartes noires, nombre écrit en dur. Il compare maintenant la partie au paquet.
- Quelques cartes retirées à la relecture : une marque, un cliché régional, une faute de genre.

## Analyse critique

- **Taille** : le paquet tient environ 24 manches à 8 joueurs en Collectif. Une room accepte jusqu'à 50 manches : au-delà, les mains ne se remplissent plus. Baisser cette limite ou écrire plus de cartes est une décision d'équipe.
- **Originalité** : les textes ont été écrits pour ce projet, mais n'ont pas été comparés carte par carte aux jeux du commerce.
- **Humour et cartes hard** : aucun test ne peut juger si une carte est drôle ou déplacée. L'équipe doit relire le paquet, surtout la partie hard.
- Tests lancés avec PHP 8.3 et PostgreSQL 16, hors de l'image Docker (PHP 8.4, PostgreSQL 18).
