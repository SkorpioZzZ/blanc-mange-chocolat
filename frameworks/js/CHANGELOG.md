# Changelog — framework JS

Format : [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/), versions [SemVer](https://semver.org/lang/fr/). Tags : `js-vX.Y.Z`.

## [Non publié] — prévu js-v0.1.0

### Ajouté
- DOM virtuel `h()` / `render()` avec comparaison par position et application des seules différences.
- Classe `Component` : props validées, état local, `setState` regroupé en micro-tâche, cycle de vie (`onMount`, `onUpdate`, `onUnmount`), nettoyage automatique des écouteurs, minuteurs et abonnements.
- `createStore()` : état gelé, abonnements, `select()`, actions nommées.
- `createRouter()` : History API, paramètres d'URL, query, gardes avec redirection, page 404, interception des liens `data-link`.
- `createPoller()` et `createServerClock()` : interrogation courte adaptative de l'ADR-0001 (version, pause onglet masqué, nouvelles tentatives 1/2/4/8 s, horloge serveur).
- `createHttpClient()` : client HTTP sur fetch avec délai maximal (AbortController), nouvelles tentatives à délais croissants limitées aux méthodes idempotentes et aux erreurs temporaires, annulation par signal, `HttpError` (http, timeout, network, abort, parse) qui reprend le format d'erreur `{ code, message, details }`, état de chargement observable.
- `announce()` (région ARIA live) et `focusElement()`.
- Protections XSS : pas d'`innerHTML`, URL `javascript:` refusées, écouteurs en chaîne refusés.
- Routeur : une redirection de garde conserve ses paramètres d'URL (`/connexion?suite=…`), et la route courante expose `url`.
- 45 tests (lanceur intégré de Node, faux DOM sans dépendance), dont un test de généricité.

### Corrigé
- `createPoller().refresh()` annule la requête déjà programmée. Avant, chaque appel ajoutait une boucle d'interrogation, jusqu'à dépasser la limite de requêtes du serveur (429).
