# Journal IA — Front : comptes, salon, salle d'attente, SKO-32 (28 décembre 2026)

- **Outil** : Claude (Claude Code, Claude Opus 5.6), à la demande d'Alex.
- **Objectif** : coder dans `game/front` les écrans de connexion, du salon, de création et de la salle d'attente, avec nos frameworks JS et SASS, branchés sur l'API. Critère de fin du ticket : un joueur s'inscrit, crée ou rejoint une room et voit les autres arriver, sur 3 navigateurs.

## Prompt (résumé)

« Il faut que l'on avance, je vais leur envoyer mais en parallèle on continue », à partir des maquettes validées le 28 décembre.

## Résultat

- `src/` : `services.js` (session, client de l'API, notification), `routeur.js` (pages et gardes), `pages/` (6 pages), `composants/`, `textes.js` (phrases, sans DOM ni réseau).
- `styles/` : la charte passée au framework SASS par `@forward … with (…)`, puis les classes du jeu (`j-`).
- Docker : service `styles` (Dart Sass) qui compile le CSS dans un volume lu par nginx.
- Jeton dans `sessionStorage` (ADR-0004), CSP dans `index.html`.
- Tests : 11 tests du front, 44 du framework JS. Parcours joué dans Chromium avec 3 navigateurs contre la vraie API : 22 contrôles réussis (inscription, invité par lien, code, filtres, prêt, lancement, rechargement, coupure réseau, session expirée, nom contenant du HTML).

## Corrections apportées pendant la session

- **Bug du framework JS** : une redirection de garde perdait ses paramètres (`/connexion?suite=…` devenait `/connexion`), donc un lien d'invitation était oublié après un rechargement. Corrigé dans `router.js`, test JS-44.
- Sur téléphone, un pseudo à côté de deux étiquettes s'affichait deux lettres par ligne : les étiquettes sont passées sous le pseudo.
- Se déconnecter sans quitter la salle bloquait les autres (voir ci-dessous) : la déconnexion quitte maintenant la salle d'abord.
- Test d'Alex : « Le serveur est injoignable » à l'inscription alors que l'API répondait 200 à `curl`. Cause probable : `CORS_ALLOWED_ORIGINS` absente d'un `.env` créé avant le 18 décembre. Valeur par défaut ajoutée dans `docker-compose.yml`, puis inscription réussie chez Alex.

## Analyse critique

- **À savoir expliquer** : pourquoi `sessionStorage` et pas `localStorage` ; pourquoi les gardes du routeur ne protègent rien (c'est l'API qui protège) ; comment on voit les autres arriver sans recharger ; pourquoi `?suite=` est vérifié.
- **Trou trouvé dans l'API** : un joueur qui ferme son onglet reste dans la salle d'attente, « pas prêt », et personne ne peut plus lancer. À décider : retirer les absents, ou permettre à l'hôte d'exclure.
- **Limites** : l'écran de jeu est un message provisoire (SKO-33) ; les avatars sont choisis d'après l'id du joueur, l'API n'en stocke pas ; pas de page Profil ; pas de Docker disponible pour l'IA, tests faits en PHP 8.3 et PostgreSQL 16.
