# Framework JS

Framework front maison, en JavaScript natif (modules ES), **sans aucune dépendance**. Il ne connaît rien de l'application qui l'utilise : la règle de généricité est vérifiée par un test (`tests/genericity.test.js`).

| Fichier | Rôle |
|---|---|
| `src/vdom.js` | DOM virtuel `h()`, comparaison et application des différences, `render()` |
| `src/component.js` | Classe `Component` : props, état local, cycle de vie, nettoyage automatique |
| `src/store.js` | `createStore()` : état partagé, abonnements, actions |
| `src/router.js` | `createRouter()` : History API, paramètres, gardes, page 404 |
| `src/sync.js` | `createPoller()` et `createServerClock()` : synchronisation de l'ADR-0001 |
| `src/a11y.js` | `announce()` (région ARIA live) et `focusElement()` |
| `src/security.js` | `isSafeUrl()`, `escapeHtml()` |
| `src/props.js` | Validation des props (provisoire, à remplacer par notre type_checker) |
| `src/index.js` | Point d'entrée : tout s'importe d'ici |

## Utilisation

```js
import { h, render, Component, createStore } from '/frameworks/js/src/index.js';

const store = createStore({ total: 0 }, {
  add: (state, step) => ({ total: state.total + step }),
});

class Total extends Component {
  onMount() {
    this.subscribe(store); // se redessine à chaque changement du store ; désabonnement automatique
  }
  render() {
    return h('p', null, `Total : ${store.getState().total}`);
  }
}

class Adder extends Component {
  static props = { step: { type: 'number', required: true } };
  render() {
    return h('button', { onClick: () => store.actions.add(this.props.step) }, `+${this.props.step}`);
  }
}

render(h('div', null, h(Adder, { step: 2 }), h(Total)), document.getElementById('app'));
```

### Décrire l'interface : `h(type, props, ...enfants)`

- `type` : nom de balise (`'button'`) ou classe de composant (`Adder`).
- `props` : attributs (`className` devient `class`), écouteurs (`onClick`, `onInput`…), ou props du composant.
- enfants : vnodes, textes, nombres, tableaux (`items.map(...)`). `null`, `false` et `true` sont ignorés.

### Composants

| Méthode | Quand |
|---|---|
| `render()` | obligatoire, renvoie **un** vnode racine |
| `onMount()` | une fois, après l'insertion dans le document |
| `onUpdate(prevProps, prevState)` | après chaque nouveau rendu |
| `onUnmount()` | avant le retrait ; le nettoyage automatique suit |
| `setState(objet ou fonction)` | modifie l'état ; plusieurs appels = un seul rendu (micro-tâche) |
| `update()` | force un rendu sans changer l'état |
| `listen(cible, type, fn)`, `setTimeout`, `setInterval`, `subscribe(store)`, `addCleanup(fn)` | ressources **retirées automatiquement** au démontage |

### Routeur

```js
const router = createRouter({
  routes: [
    { path: '/', component: Home },
    { path: '/profil/:id', component: Profile, guard: () => isLoggedIn() || '/connexion' },
  ],
  notFound: NotFound,
});

class App extends Component {
  onMount() { this.addCleanup(router.subscribe(() => this.update())); }
  onUpdate() { focusElement(document.querySelector('h1')); } // focus sur le titre de la nouvelle page
  render() {
    const { component: Page, params } = router.current();
    return h(Page, { params });
  }
}
router.start(); // avant le premier render
```

- Liens internes : `<a href="/profil/42" data-link>` (interceptés, pas de rechargement).
- Une garde renvoie `true` ou un chemin de redirection ; la redirection remplace l'entrée d'historique.
- Le serveur web doit renvoyer `index.html` pour toutes les URL du front (à configurer dans nginx, `try_files $uri /index.html;`), sinon un rechargement sur `/profil/42` donne une 404 du serveur.

### Synchronisation (ADR-0001)

```js
const clock = createServerClock();
const poller = createPoller({
  // La requête HTTP est fournie par l'application : le poller ne connaît pas l'API.
  request: async (version) => {
    const res = await fetch(`/api/ressource/state${version === null ? '' : `?since=${version}`}`);
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const body = await res.json();
    clock.update(body.serverTime);
    return body.changed ? { version: body.version, data: body.state } : null;
  },
  onData: (data) => store.setState({ remote: data }),
  onStatus: (status) => status === 'reconnecting' && announce('Reconnexion…'),
  interval: 3000,
});
poller.start();          // pause automatique quand l'onglet est masqué
poller.setInterval(1000); // fréquence adaptative
clock.remaining(deadline); // ms restantes selon l'heure du serveur
```

## Sécurité

- Le framework n'utilise **jamais** `innerHTML` : textes via `createTextNode`, attributs via `setAttribute`. Une donnée contenant `<script>` s'affiche comme du texte.
- Les URL `javascript:`, `vbscript:` et `data:` sont refusées dans `href`, `src`, `action`.
- Un écouteur donné sous forme de chaîne (`onClick: "alert(1)"`) lève une erreur.

## Limites connues (v0.1.0)

- Comparaison des enfants **par position** : correcte, mais moins efficace sur une liste réordonnée ; un composant à état déplacé dans une liste garde l'état de sa position. Évolution possible : comparaison par clé (`key`).
- `render()` d'un composant doit renvoyer un seul élément (pas de fragment ni de `null`).
- Validation des props provisoire : à brancher sur notre type_checker (TP, v3 minimum) dès qu'il est dans le dépôt.
- Pas encore de client HTTP (timeout, nouvelles tentatives, états de chargement) : prochaine étape. Le poller l'utilisera via sa fonction `request`.

## Tests

Prérequis : Node.js 20 ou plus (uniquement pour lancer les tests ; le framework lui-même tourne dans le navigateur sans Node).

```bash
cd frameworks/js
node --test "tests/*.test.js"
```

Les tests s'exécutent avec le lanceur intégré à Node et un faux DOM minimal (`tests/helpers/fake-dom.js`), sans bibliothèque.

## Démo

```bash
python3 -m http.server 8090   # depuis la racine du dépôt
```

Puis ouvrir http://localhost:8090/frameworks/js/examples/demo/ : deux composants à état local écrivent dans un store partagé, un troisième s'y abonne, un minuteur est nettoyé au changement de page, et le focus passe au titre après navigation.
