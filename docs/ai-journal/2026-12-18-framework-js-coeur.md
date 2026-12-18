# Journal IA — cœur du framework JS (18 décembre 2026)

- **Outil** : Claude (Claude Code), à la demande d'Alex.
- **Objectif** : poser le cœur générique du framework JS (`frameworks/js/`) pour débloquer le front : DOM virtuel, composants, store, routeur, point d'accroche de la synchronisation décrite dans l'ADR-0001.

## Prompt (résumé)

« Construire le cœur générique du framework JS dans frameworks/js/, en vanilla, sans dépendance : store d'état, rendu réactif, composants, routeur côté client et point d'accroche pour la synchronisation de l'ADR. Indépendant des règles de l'application, clair et commenté (à défendre devant le jury), avec doc d'usage et tests. »

## Résultat

- 8 modules dans `frameworks/js/src/`, README, CHANGELOG, démo dans `examples/demo/`.
- 34 tests avec `node --test` et un faux DOM écrit pour l'occasion (jsdom écarté : bibliothèque interdite par la stack).
- Démo vérifiée dans Chrome headless : rendu, store partagé, nettoyage du minuteur, focus après navigation, texte HTML non interprété.

## Corrections apportées pendant la session

- `render(null)` sur un conteneur vide plantait (création d'un nœud à partir de `null`) : ajout d'un cas « rien à faire ».
- Un `render()` de composant renvoyant `null` produisait une erreur peu lisible : ajout d'un message explicite.
- `node --test tests/` ne fonctionne pas avec Node 22 (dossier non accepté) : passage à un motif `"tests/*.test.js"`.

## Analyse critique

- **Code généré, pas écrit par l'équipe** : le sujet exige que chacun puisse l'expliquer ligne par ligne. À relire en équipe avant fusion, en particulier `patch()` dans `vdom.js`, `rerender()`/`scheduleRender()` et `resolve()` dans `router.js`.
- **Choix discutables** : comparaison des enfants par position (pas de clés) ; validation des props provisoire au lieu du type_checker du TP ; le routeur expose la route via un store au lieu de dessiner lui-même.
- **Non couvert** : client HTTP (timeout, nouvelles tentatives, états de chargement), comparaison par clé, intégration du type_checker.
- **Limite des tests** : le faux DOM n'est pas un navigateur (pas de propagation d'événements, pas de CSS). La démo dans Chrome complète, sans remplacer des tests en navigateur.

## Suite de la session : client HTTP

- **Prompt** : « Ajoute le client HTTP du framework JS (timeout, nouvelles tentatives, erreurs), avec ses tests. »
- **Résultat** : `src/http.js` (`createHttpClient`, `HttpError`), 9 tests (JS-35 à JS-43) avec un faux `fetch`, vérification rapide dans Chrome (JSON, 404, réseau injoignable, annulation).
- **Choix à défendre** : POST/PATCH non rejoués par défaut (risque de double application) ; nouvelles tentatives seulement sur erreurs temporaires ; un compteur de requêtes en cours plutôt qu'un booléen (plusieurs requêtes simultanées).
- **Analyse critique** : le délai maximal ne couvre que l'attente de la réponse et la lecture du corps, pas une limite globale toutes tentatives comprises ; `Retry-After` (429/503) n'est pas lu. À discuter en équipe si besoin.
