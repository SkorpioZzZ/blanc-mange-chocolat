# Journal d'usage de l'IA - Alexandre

Journal des sessions d'IA d'Alexandre ZAPOLSKI, demandé par le sujet (livrable Q3 : « objectif, prompt, résultat, corrections apportées, analyse critique »). Outil utilisé pour toutes les sessions : Claude (Anthropic).

> **Passages non confirmés.** Les passages entre crochets « [ex. …] » sont des propositions écrites par l'IA à partir de faits réels. Alexandre ne les a pas encore confirmés : ils ne doivent pas être lus comme son avis tant que les crochets sont là.

Ce fichier donne la vue d'ensemble, session par session. Le détail technique des sessions de code (prompt complet, corrections, limites) est dans `docs/ai-journal/` :

| Session | Fichier détaillé |
|---|---|
| 7 (18 déc.) | `2026-12-18-framework-js-coeur.md`, `2026-12-18-framework-php-middlewares-auth.md`, `2026-12-18-schema-bdd.md`, `2026-12-18-brouillons-adr.md` |
| 9 (21 déc.) | `2026-12-21-api-comptes.md`, `2026-12-21-api-lobby.md` (branches SKO-29 et SKO-30) |
| 10 (21 déc.) | `2026-12-21-moteur-partie.md` (branche SKO-31) |
| 11 (21 déc.) | `2026-12-21-contrat-webhooks.md` (branche SKO-36) |
| 12 (21 déc.) | `2026-12-21-concurrence-rgpd.md` (branche SKO-23) |

La déclaration d'usage de l'IA (annexe du dossier : outils, usages, prompts principaux) est un document séparé.

Dernière mise à jour : 22 décembre 2026.

## Session 1 - 1er décembre 2026

- **Outil** : Claude (projet Claude, sur l'app desktop)
- **Objectif** : rédiger un fichier d'instructions (CLAUDE.md) à partir du sujet et du cahier des charges, pour que les 3 membres du groupe utilisent l'IA avec les mêmes règles (livrable Q3).
- **Prompt** : « A l'aide des 2 documents présent dans le dossier, créé un CLAUDE.md que je vais envoyé à mes 2 camarades pour notre projet semestriel en commun afin qu'il puissent l'utiliser également » ; dans une autre conversation : « ADR signification ».
- **Résultat (ce que l'IA a produit)** :
    - le CLAUDE.md : règle d'or (les frameworks ne connaissent rien du jeu, avec la liste des mots interdits), stack et interdits du sujet, arborescence proposée, minimum attendu par framework, règles du serveur arbitre, workflow Git, qualité, sécurité et RGAA ;
    - deux incohérences relevées entre le cahier des charges et le sujet : l'angle A avec 3 à 8 joueurs (l'angle A impose 2 à 4), et le mot de passe obligatoire sur toutes les rooms alors que le sujet demande des parties publiques ou privées ;
    - dans une autre conversation le même jour, l'explication de ce qu'est un ADR.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - [ex. j'ai envoyé le fichier tel quel à Axel et Aatish ; les deux incohérences sont restées « décisions ouvertes » pour qu'on les tranche à trois]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - [ex. l'IA a signalé les incohérences sans trancher à notre place, ce qui était le bon comportement]
    - [ex. le fichier n'a pas été tenu à jour : la section 7.1 dit encore « un seul type de room », alors qu'on a décidé le 7 déc. d'avoir des rooms publiques et privées (à corriger dans SKO-17)]

## Session 2 - 1er décembre 2026

- **Outil** : Claude (projet Claude, connecteur Linear)
- **Objectif** : apprendre Linear, que je ne connaissais pas, et mettre en place le suivi du projet ; puis faire le point sur nos premières décisions (angle, rooms, égalité).
- **Prompt** : « Apprend moi à utiliser Linear pour notre projet semestriel », puis « Tu as la possibilité de le faire ? Je ne connais pas Linear et je ne sais pas comment on s'en sert », puis nos décisions prises à l'oral (angle B, rooms, égalité).
- **Résultat (ce que l'IA a produit)** :
    - l'explication des concepts Linear (équipe, ticket, statut, label, projet, jalons, cycle) appliqués à notre projet, et le cycle de vie d'un ticket à 3 ;
    - la structure dans Linear, à ma demande : le projet « Blanc Mangé Chocolat », 6 jalons (J1 à J5, rendu, soutenance), 8 labels et les tickets SKO-5 à SKO-12 ;
    - une analyse de nos 3 décisions : angle B cohérent avec 8 joueurs ; « rooms uniquement publiques » risqué par rapport au sujet ; égalité impossible si la partie se termine au premier à X points, mais possible avec une fin au nombre de manches ;
    - la mise à jour du CLAUDE.md (angle B acté) et des pistes techniques pour l'angle B (compte à rebours avec date limite absolue côté serveur, horodatage serveur, bonus de rapidité, 3 types de manches).
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - [ex. j'ai laissé l'IA créer la structure parce que je ne savais pas me servir de Linear, puis j'ai invité Axel et Aatish]
    - [ex. j'ai gardé l'angle B, qui était notre choix de départ ; j'ai défendu « premier à X points, donc pas d'égalité », et l'IA m'a fait remarquer que le critère « nombre de tours » restait possible]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - l'IA s'est corrigée elle-même sur les rooms : elle a d'abord cru que « publique » voulait dire « sans code », puis a reconnu qu'un code partagé correspondait déjà au cahier des charges ;
    - elle a écrit qu'elle n'avait pas retrouvé l'exigence B4 dans le sujet officiel : elle n'a pas inventé de certitude, mais il fallait vérifier moi-même ;
    - [ex. créer toute la structure par l'IA m'a fait gagner du temps, mais je n'ai pas appris à la faire à la main comme elle le conseillait]

## Session 3 - 7 décembre 2026

- **Outil** : Claude (projet Claude, connecteur Linear)
- **Objectif** : faire un état des lieux du projet et savoir ce qu'il restait pour boucler le J1.
- **Prompt** : « Fait moi un état des lieux du projet », puis la précision sur les rooms (rejointes par lien ou par code).
- **Résultat (ce que l'IA a produit)** :
    - l'état des lieux : aucun ticket terminé à 6 semaines du rendu, J2 pas découpé, Aatish qui porte presque toute la conception, jalons sans dates ;
    - la liste de ce qu'il restait pour le J1 (validation des règles par Aatish, critère de fin de partie, passage des tickets en Done) ;
    - une alerte sur le vocabulaire : ce qu'on appelait « room publique » (rejointe par lien ou code) correspond à ce que le sujet appelle une partie privée, et le sujet demande les deux ;
    - une remarque sur le code d'invitation : contrairement à un mot de passe, il peut être stocké en clair, car l'hôte doit pouvoir le revoir.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - j'ai décidé d'avoir deux types de rooms : publiques (listées dans le salon, ouvertes à tous) et privées (sur invitation, lien ou code) ;
    - j'ai validé les règles d'Axel (SKO-8) le même jour ;
    - [ex. j'ai demandé que l'IA ne modifie rien dans Linear sans mon accord explicite]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - [ex. sans la relecture du sujet (A1), on aurait livré seulement des rooms par code, et il aurait manqué la liste des parties du salon]
    - [ex. l'IA n'a pas pu ouvrir le .docx des règles d'Axel : j'ai dû vérifier moi-même qu'il présentait bien le studio]

## Session 4 - 16 décembre 2026

- **Outil** : Claude (projet Claude, connecteur Linear)
- **Objectif** : clore le J1, découper le J2 et le J3 en tickets, répartir le travail et préparer mes relectures.
- **Prompt** : « Oui, dit moi ce que je dois faire aussi pour avancer » (après un point sur le J2).
- **Résultat (ce que l'IA a produit)** :
    - les tickets SKO-18 à SKO-28 (types de manches, machine à états, parcours, user stories, MCD/MLD, concurrence et RGPD, OpenAPI, risques, maquettes, architecture PHP et SASS), créés avec mon accord, et les réassignations ;
    - le passage de SKO-5 à SKO-8 en Done ;
    - des propositions de commentaires pour SKO-18 (types de manches d'Axel) : l'Éliminatoire contredit la règle « moins de 3 joueurs = pause puis abandon », et les Enchères sont trop lourdes ;
    - un plan de travail en solo, séparé du plan de groupe (mode Juge seul, sprints du 21 déc. au 14 janv.).
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - j'ai choisi moi-même la règle d'égalité de fin de partie : une manche de départage entre les ex æquo ;
    - j'ai décidé de partir du principe que j'avance seul, tout en gardant le plan de groupe intact dans Linear « au cas où » ;
    - [ex. j'ai d'abord validé SKO-18 trop vite, puis j'ai posté une relecture avec les deux problèmes]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - [ex. j'ai tendance à répondre « je valide » sans lire : l'IA me l'a fait remarquer, et j'ai dû apprendre à faire de vraies relectures]
    - [ex. le plan solo reste une proposition de l'IA que je n'ai pas encore validée (hypothèse de ~6 h par jour)]

## Session 5 - 16 décembre 2026

- **Outil** : Claude (projet Claude)
- **Objectif** : initialiser le dépôt (SKO-9), comprendre Git, Docker et le travail par pull request, et rédiger la machine à états (SKO-19).
- **Prompt** : « Oui » (pour préparer les fichiers du dépôt), puis « Tout, je sais juste que l'on doit faire un jeu en ligne. Blanc Mangé coco » (pour comprendre le projet de A à Z).
- **Résultat (ce que l'IA a produit)** :
    - les fichiers de départ du dépôt, testés : arborescence, docker-compose (PHP 8.4, PostgreSQL 18, nginx), .env.example sans secret ;
    - un lexique et une carte de mes tâches dans l'ordre (machine à états, puis MCD, puis concurrence et RGPD, puis architecture PHP) ;
    - l'explication pas à pas des commandes Git et Docker ;
    - la machine à états de la partie et de la manche ;
    - la relecture de la v1 du MCD d'Axel (SKO-22) : 6 corrections (comptes avec mot de passe haché, cartes rattachées à la room, statut « prête », journal des actions illégales, PostgreSQL 18, 3 à 8 joueurs).
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - j'ai refusé de donner à l'IA l'accès en écriture au dépôt : j'ai poussé moi-même ;
    - j'ai cloné le dépôt, lancé Docker et changé le port local de PostgreSQL en 5434 (5432 et 5433 étaient déjà pris sur ma machine) ;
    - j'ai ouvert mes premières PR : #2 (structure du dépôt) et #3 (machine à états), et fusionné la PR #1 d'Aatish ;
    - [ex. j'ai posté la relecture du MCD sous mon nom après l'avoir lue]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - [ex. je me suis senti perdu avec ce mode de travail (Git, Docker, fichiers zip) : il a fallu que l'IA explique chaque étape sans supposer que je savais déjà]
    - [ex. la première version de la machine à états avait des statuts de « révélation » qui ne correspondaient pas au MCD d'Axel : corrigé le 18 déc.]

## Session 6 - 18 décembre 2026

- **Outil** : Claude (projet Claude, connecteur Linear)
- **Objectif** : trancher les types de manches (SKO-18) et finir la relecture du modèle de données (SKO-22) pour débloquer le code.
- **Prompt** : « Oui fait un état des lieux complet du projet », puis ma validation de la proposition SKO-18 et l'accord pour poster les commentaires en mon nom.
- **Résultat (ce que l'IA a produit)** :
    - la proposition pour SKO-18 : tronc commun Classique, Éliminatoire « perte d'1 point » (jamais en dessous de 0), Éclair (pose 20 s, bonus de rapidité +2) ; Enchères et Manche inversée en bonus ;
    - la relecture de la v2 du MCD en 10 points (critère de fin de partie, juge obligatoire en Collectif, table session pour des jetons qui expirent, cartes de secours, mode de contenu, interdiction du vote pour soi, statuts, vote sans trigger) ;
    - les commentaires Linear correspondants, postés en mon nom avec mon accord.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - j'ai validé la proposition SKO-18, et Axel a répondu « moi cela me va » ;
    - j'ai gardé la liste de statuts d'Axel plutôt que celle de ma machine à états ;
    - [ex. j'ai choisi d'interdire le vote pour sa propre réponse, sinon le mode Collectif se transforme en mode Juge]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - [ex. l'IA a rappelé que le sujet exige au moins 3 types de manches : avec 2 types, on aurait été hors sujet]
    - [ex. les commentaires étaient rédigés par l'IA : je dois savoir défendre chaque point moi-même, par exemple pourquoi une table session plutôt qu'un jeton dans la table joueur]

## Session 7 - 18 décembre 2026

- **Outil** : Claude (Claude Code, plusieurs sessions en parallèle)
- **Objectif** : avancer les trois frameworks, la base de données et les ADR, en partant du principe que je travaille seul.
- **Prompt** : résumé, une demande par brique : « Construire le cœur générique du framework JS […] clair et commenté (à défendre devant le jury), avec doc d'usage et tests », « Produire le schéma du jeu en migrations SQL versionnées […] », « Rédiger des brouillons d'ADR […] sans inventer d'argument décisif » (prompts détaillés dans docs/ai-journal/).
- **Résultat (ce que l'IA a produit)** :
    - framework PHP (PR #4 et #10) : cycle de requête, routeur, couche PDO, middlewares (CORS, JSON, limite de débit), conteneur d'injection de dépendances, validation (13 règles), gestion des erreurs, authentification par jeton ; 61 tests sans base, 67 avec PostgreSQL ;
    - framework SASS (PR #5) : architecture ITCSS, tokens, thèmes et 12 composants ;
    - framework JS (PR #6) : DOM virtuel, composants, store, routeur, synchronisation et client HTTP ; 43 tests ;
    - schéma PostgreSQL (PR #11) : 14 tables, migrations, données de démonstration (60 joueurs, 1 000 parties), 19 tests de contraintes ;
    - brouillons des ADR 0002 (base de données), 0003 (injection de dépendances) et 0004 (authentification) (PR #12) ;
    - un journal de chaque session dans docs/ai-journal/.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - j'ai repris les tickets SASS et JS, prévus au départ pour Axel et Aatish ;
    - j'ai créé un fork (SkorpioZzZ/blanc-mange-chocolat) pour que l'IA puisse pousser ses branches sans accès au dépôt d'Aatish ;
    - [ex. je n'ai pas encore réécrit les ADR avec mes mots ni ajouté mon expérience des bases de données]
    - [ex. décisions encore à prendre : ne pas stocker le vainqueur (calculé à partir des scores), pas de bonus en manche de départage, jeton côté navigateur en mémoire ou dans sessionStorage]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - erreurs de l'IA corrigées pendant les sessions : un CHECK SQL qui laissait passer une carte noire sans trou (une condition qui vaut NULL passe), un conteneur DI qui construisait une classe pour un paramètre optionnel, un `render(null)` qui plantait dans le DOM virtuel ;
    - l'IA a relevé une incohérence dans notre machine à états : avec le bonus de rapidité, une manche de départage ne garantit pas un seul gagnant ;
    - limites connues : diff du DOM virtuel par position (sans clés), limite de débit en fenêtre fixe, tests PHP lancés en 8.3 et pas en 8.4, validation des props provisoire au lieu du type_checker du TP ;
    - certains commits sont signés « Claude » ou « Claude (assistant IA) », d'autres à mon nom alors que le code vient aussi de l'IA : à signaler dans les PR comme l'exige le sujet ;
    - [ex. c'est beaucoup de code produit en une journée : je dois pouvoir expliquer ligne par ligne le cœur (rendu, routeur, client HTTP, conteneur) avant la soutenance]

## Session 8 - 18 décembre 2026

- **Outil** : Claude (projet Claude, connecteurs GitHub, Linear et Gmail)
- **Objectif** : ouvrir et fusionner les PR, relire le contrat d'API d'Aatish (PR #8), vérifier l'état de main et rédiger mes journaux.
- **Prompt** : « Tu peux t'en occuper ? » (ouvrir et fusionner les PR), puis « Aatish à fait ce document, il m'en faudrait un aussi ».
- **Résultat (ce que l'IA a produit)** :
    - les textes des PR et les liens pour les ouvrir depuis mon fork ;
    - le diagnostic : l'IA ne pouvait ni ouvrir, ni fusionner, ni approuver de PR sur le dépôt d'Aatish (accès en lecture seule, erreur 403), donc j'ai dû cliquer moi-même ;
    - la vérification de l'état de main après les fusions, à partir des commits de fusion et des mails de notification GitHub ;
    - la relecture de la PR #8 (OpenAPI, 28 opérations) : demande de modifications (codes d'erreur différents de ceux du framework, email exigé par la base mais absent de l'inscription, code de room présenté comme haché alors qu'il est en clair, motifs de signalement différents du schéma, port 8080 au lieu de 8000) ;
    - un correctif pour le test de généricité JS, qui échouait sur main à cause de mots du jeu dans les exemples du routeur PHP ;
    - mon journal de contribution et ce journal, à partir de Linear, GitHub et des conversations.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - j'ai ouvert les PR #10, #11 et #12 et fusionné la PR #3 (machine à états) ;
    - j'ai demandé des changements sur la #8 au lieu de l'approuver comme prévu au départ ; Aatish a corrigé les 6 points bloquants le jour même, puis j'ai approuvé ;
    - [ex. j'ai complété les champs de mes journaux que seul moi pouvais remplir : temps passé, ressenti]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - les PR #4, #5 et #7 ont été fusionnées dans une branche intermédiaire au lieu de main : GitHub affichait « merged » mais le code n'était pas sur main ; Aatish l'a rattrapé avec la PR #9 ;
    - l'IA s'est elle-même trompée en lisant les notifications : elle a d'abord écrit que la PR #3 avait été fermée sans fusion, alors que je l'avais fusionnée ; elle l'a corrigé en lisant les commits de fusion ;
    - on a agi en même temps sur les PR, Aatish et moi, sans se prévenir : [ex. à l'avenir, s'annoncer dans le groupe avant chaque fusion]
    - les PR ont été fusionnées sans relecture formelle d'un coéquipier sur GitHub, alors que le CLAUDE.md impose une relecture avant fusion ;
    - [ex. les tests ont été lancés par l'IA, pas par moi : je dois savoir les relancer moi-même (`node --test "tests/*.test.js"` pour le JS, `php frameworks/php/tests/run.php` pour le PHP)]

## Session 9 - 21 décembre 2026

- **Outil** : Claude (Claude Code, modèle Claude Opus 5.5)
- **Objectif** : coder l'API des comptes (SKO-29 : inscription, connexion, invité, déconnexion, profil) et du lobby (SKO-30 : lister, créer, rejoindre, prêt, lancer, quitter, synchronisation), en suivant le contrat OpenAPI.
- **Prompt** : « Tu peux t'occuper de SKO-29 et SKO-30 ? »
- **Résultat (ce que l'IA a produit)** :
    - game/api/src : App.php (assemble services, routes et middlewares), Compte/ (dépôt des joueurs, 7 routes), Room/ (dépôt, service avec les règles de la machine à états, 9 routes), Journal/ (actions refusées, IP anonymisée) ;
    - la gestion des accès simultanés : chaque action verrouille la room (SELECT … FOR UPDATE) ;
    - la limite de débit (connexion 10 essais par minute et par IP) et la migration 0007 (indicateur « connecté ») ;
    - 38 tests (20 comptes, 18 lobby) contre PostgreSQL 18, dont le parcours complet à 3 joueurs ;
    - les textes des deux PR et une explication de chaque choix.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - l'IA a corrigé deux erreurs pendant la session : un nom de room fait d'espaces passait la validation puis faisait planter la base (erreur 500), et un champ `version` sortait dans la réponse alors que le contrat ne le prévoit pas ;
    - j'ai validé deux écarts avec la machine à états : une room vide est abandonnée tout de suite, et la règle des 120 s sous 3 joueurs ne s'applique pas en salle d'attente ;
    - j'ai testé l'inscription à la main chez moi en PHP 8.4 : 201 à la création, puis 409 pour un pseudo déjà pris ;
    - [ex. j'ai demandé de passer SKO-29 et SKO-30 en « In Review » dans Linear]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - la consigne de test qu'on m'a donnée utilisait un mauvais nom de champ JSON (`motDePasse` au lieu de `password`) : c'est en testant moi-même que je l'ai vu ;
    - les suites de tests ont tourné en PHP 8.3 sur la machine de l'IA, pas dans notre image PHP 8.4 (le dépôt Debian n'était pas joignable) ;
    - failles connues : la limite de connexion est par IP seulement (une attaque répartie sur plusieurs IP n'est pas freinée), le pseudo d'un invité reste pris après l'expiration de son jeton ;
    - [ex. presque tout le code a été généré par l'IA ; mon travail a été de décider, de tester à la main et de relire]

## Session 10 - 21 décembre 2026

- **Outil** : Claude (Claude Code, modèle Claude Opus 5.5)
- **Objectif** : coder le moteur de partie (SKO-31) : distribution des cartes, pose chronométrée, vote ou choix du juge, points et bonus, 3 types de manches, fin de partie, départage, abandon sous 3 joueurs ; puis montrer une partie à l'équipe.
- **Prompt** : « Mets à jour Linear si besoin et passe à la suite »
- **Résultat (ce que l'IA a produit)** :
    - game/api/src/Partie/ : les règles en fonctions pures (testables sans base), le moteur, l'accès SQL, la vue de chaque joueur (il ne voit que ce qu'il a le droit de voir), les routes main, pose et vote ;
    - les minuteurs sans tâche planifiée : l'échéance est stockée en base, et la première requête qui arrive après fait avancer la partie, sous le verrou de la room ;
    - 22 tests, dont des parties complètes en mode Juge et Collectif et un vrai test de concurrence à deux processus ;
    - un script de démo (game/api/demo/partie-demo.php) qui joue une partie entière via l'API, et une page de rejeu de 2 parties réelles à partager à l'équipe.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - un test était faux, pas le moteur : avec le bonus Éclair (+2), deux joueurs finissaient à égalité et le moteur lançait, à raison, une manche de départage ;
    - une pose en retard recevait la mauvaise erreur (`WRONG_PHASE` au lieu de `TIME_UP`) : corrigé ;
    - le mode d'une manche de départage pouvait changer à l'affichage du résultat : il se calcule maintenant avec les scores d'avant la manche ;
    - [ex. choix appliqués par défaut, que je dois encore valider : ordre Classique, Éclair, Éliminatoire ; 8 s d'affichage du résultat ; pas de bonus en départage ; minuteurs non suspendus sous 3 joueurs]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - ces choix de règles ont été faits par l'IA sans décision d'équipe : ils sont listés dans docs/machine-etats.md pour qu'on les tranche ;
    - faille repérée : les identifiants des propositions sont croissants, un joueur attentif pourrait deviner qui a posé quoi ;
    - le contenu « hard » n'a pas encore de cartes ; tests en PHP 8.3 et pas 8.4 ;
    - [ex. je dois savoir expliquer pourquoi deux navigateurs qui voient le minuteur expirer en même temps ne font pas avancer la manche deux fois]

## Session 11 - 21 décembre 2026

- **Outil** : Claude (Claude Code)
- **Objectif** : écrire le contrat entre notre API PHP et n8n (SKO-36), pour qu'Axel puisse brancher ses automatisations seul : événements, format JSON, signature, anti-rejeu, réessais.
- **Prompt** : résumé : « Rédiger un document de contrat (pas de code de production) aligné sur le sujet B7, le CDC 5.3, l'OpenAPI et le schéma de signalement, avec un exemple de signature côté n8n et côté PHP qu'Axel puisse appliquer seul, et une explication simple de HMAC et de l'anti-rejeu. »
- **Résultat (ce que l'IA a produit)** :
    - docs/contrat-webhooks.md : 3 événements (carte signalée, partie terminée, joueur inscrit) et un ping de test, signature HMAC-SHA256 dans les deux sens, fenêtre de 300 s contre le rejeu, 5 tentatives en cas d'échec ;
    - 3 variables ajoutées dans .env.example, sans valeur ;
    - des vecteurs de test vérifiés avec PHP, Node.js et openssl ;
    - un message prêt à envoyer à Axel avec 4 questions.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - l'IA s'est trompée sur un horodatage de test (il ne correspondait pas au 21 décembre) : recalculé, vecteurs régénérés ;
    - elle a abandonné sa première idée (vérifier la signature avec le nœud Crypto de n8n), parce que ce nœud peut modifier les octets signés ;
    - [ex. j'attends la validation d'Axel avant de coder les webhooks (SKO-37)]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - le code n8n n'a pas été exécuté dans un vrai n8n (connecteur indisponible) : deux points restent « à vérifier » chez Axel ;
    - une option de comparaison n'est pas en temps constant : risque faible mais réel, écrit dans le contrat ;
    - les routes ping et stats sont des propositions de l'IA, pas des exigences du sujet : à valider en équipe.

## Session 12 - 21 décembre 2026

- **Outil** : Claude (Claude Code, modèle Claude Opus 5.5)
- **Objectif** : rédiger la stratégie de concurrence et le registre des données personnelles (SKO-23, sections A3 du dossier).
- **Prompt** : « Oui tu peux » (pour lancer SKO-23), avec la consigne de décrire seulement ce qui est vraiment codé, de citer les tests et de signaler les écarts.
- **Résultat (ce que l'IA a produit)** :
    - docs/concurrence.md : verrou pessimiste sur la room, comparaison avec le verrou optimiste, codes 409, minuteurs, idempotence, deux schémas de séquence ;
    - docs/registre-donnees-personnelles.md : chaque donnée avec sa finalité, sa durée et ses destinataires (joueurs, IA, n8n), et 9 écarts à corriger ;
    - un nouveau test (LOB-19) : 6 vrais processus demandent les 2 dernières places en même temps, exactement 2 entrent ; 61 tests verts.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - la consigne citait un test « 6 joueurs pour 2 places » qui n'existait pas : l'IA l'a écrit, puis a vérifié qu'il échoue bien sans le verrou ;
    - la consigne présentait `room.version` comme un verrou optimiste : c'est faux, ce champ ne sert qu'à la synchronisation. Trois textes du dépôt disent encore le contraire (migration 0002, ADR-0001, CLAUDE.md) ;
    - un commentaire annonce Argon2id alors que le code utilise bcrypt : signalé ;
    - [ex. je dois décider si on crée des tickets pour les écarts RGPD les plus graves (E1 à E3)]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - hallucination évitée : un registre écrit « de mémoire » aurait annoncé l'export, la purge et l'anonymisation des données comme faits, alors que le code ne les fait pas encore ;
    - l'erreur sur `room.version` venait d'une consigne et de documents écrits avec l'IA : une erreur recopiée d'un document à l'autre finit par passer pour vraie ;
    - la base légale choisie est raisonnable pour un service fictif, ce n'est pas un avis juridique.

## Session 13 - 21 décembre 2026

- **Outil** : Claude (projet Claude, connecteurs Google Drive et Google Docs)
- **Objectif** : avoir une fiche de révisions pour comprendre et expliquer à l'oral tout ce qui a été fait.
- **Prompt** : « A partir de maintenant : explique moi chaque chose que l'on fait et écrit le dans un document à part que je pourrais relire et utiliser comme fiche de révisions. Hesite pas à mettre des commentaires simple mais compréhensible dans le code. »
- **Résultat (ce que l'IA a produit)** :
    - le Google Doc « Fiche de révisions - Blanc Mangé Chocolat » : 20 sections (lexique, Docker, frameworks PHP, JS et SASS, base de données, SKO-29, 30, 31, ADR, SKO-36, SKO-23) ;
    - pour chaque sujet : en bref, pourquoi ça existe, comment ça marche avec un extrait du vrai code, les pièges, les questions probables du jury avec la réponse ;
    - une section 20 qui liste les incohérences entre les documents et le code.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - j'en ai fait une règle permanente du projet : tout expliquer simplement et tout consigner dans la fiche ;
    - j'ai choisi de relire tout le code une fois le projet fini, avant l'oral ;
    - [ex. ce que j'ai déjà relu ou reformulé dans la fiche]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - la fiche est écrite par l'IA : la lire ne suffit pas, je dois savoir réexpliquer sans elle ;
    - elle a fait apparaître des incohérences qui ne sont pas encore corrigées dans le dépôt (table auth_token au lieu de session dans l'ADR-0004, Apache au lieu du serveur intégré PHP dans l'ADR-0001, verrou optimiste) ;
    - [ex. un seul « non acquis » invalide le bloc : je garde la dernière semaine avant la soutenance pour la relecture du code]

## Session 14 - 21 décembre 2026

- **Outil** : Claude (projet Claude, connecteur Linear)
- **Objectif** : remettre Linear à jour pour qu'il reflète l'état réel du projet.
- **Prompt** : « Mets à jour Linear si besoin » ; puis mon accord pour les statuts, les relations et les échéances.
- **Résultat (ce que l'IA a produit)** :
    - SKO-29, 30, 31, 23 et 36 passés en « In Review » avec les liens vers les branches et un commentaire sur les choix par défaut du moteur ;
    - les relations de blocage (29 avant 30 avant 31 ; 29 et 30 avant 32 ; 31 et 32 avant 33 ; 36 avant 37 et 38) ;
    - les échéances de SKO-34 à 38, et l'annulation des tickets d'exemple SKO-1 à 4.
- **Corrections apportées (ce que j'ai gardé, modifié ou corrigé)** :
    - rien n'est modifié dans Linear sans mon accord explicite (règle posée dès le 7 décembre) ;
    - [ex. dates que j'ai acceptées ou changées]
- **Analyse critique (erreurs, hallucinations, failles détectées)** :
    - Linear et GitHub ne sont toujours pas reliés : les statuts sont changés à la main, ils peuvent diverger du dépôt ;
    - au 21 décembre, seules les PR de SKO-29 (#14) et SKO-30 (#15) sont ouvertes sur le dépôt d'Aatish : SKO-31, 23 et 36 sont « In Review » sans PR, il faut que je les ouvre.

## Ce qui manque encore pour le livrable Q3

- La comparaison argumentée entre une solution produite avec l'IA et une solution écrite sans IA sur une même brique d'un framework : pas encore faite. [ex. réécrire moi-même une petite brique, par exemple une règle du Validator PHP, et comparer]
- La déclaration d'usage de l'IA (outils, usages, prompts principaux) : document séparé (Google Doc « Déclaration d'usage de l'IA générative - Alexandre »), à verser en annexe du dossier.
