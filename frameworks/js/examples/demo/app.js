/**
 * Démo du framework JS : store partagé, composants, routeur et focus.
 * Lancer depuis la racine du dépôt :  python3 -m http.server 8090
 * puis ouvrir http://localhost:8090/frameworks/js/examples/demo/
 *
 * Le routeur utilise ici des ancres (#/...) pour fonctionner avec un serveur
 * statique simple ; voir la note du README sur les vraies URL.
 */
import { h, render, Component, createStore, focusElement, announce } from '../../src/index.js';

// État partagé entre plusieurs composants.
const store = createStore(
  { total: 0, history: [] },
  {
    add: (state, step) => ({ total: state.total + step, history: [...state.history, step] }),
    reset: () => ({ total: 0, history: [] }),
  },
);

// Composant avec état local (le pas) qui écrit dans le store partagé.
class Stepper extends Component {
  static props = { label: { type: 'string', required: true } };

  constructor(props) {
    super(props);
    this.state = { step: 1 };
  }

  render() {
    return h('fieldset', null,
      h('legend', null, this.props.label),
      h('label', null, 'Pas : ',
        h('input', {
          type: 'number',
          value: String(this.state.step),
          onInput: (event) => this.setState({ step: Number(event.target.value) || 0 }),
        })),
      h('button', { type: 'button', onClick: () => store.actions.add(this.state.step) }, 'Ajouter'),
    );
  }
}

// Composant abonné au store : il se redessine quand le store change.
class Summary extends Component {
  onMount() {
    this.subscribe(store);
  }

  render() {
    const { total, history } = store.getState();
    return h('section', { 'aria-labelledby': 'resume' },
      h('h2', { id: 'resume' }, `Total : ${total}`),
      history.length === 0
        ? h('p', null, 'Aucun ajout.')
        : h('ol', null, history.map((step) => h('li', null, `+${step}`))),
      h('button', { type: 'button', onClick: () => { store.actions.reset(); announce('Total remis à zéro'); } }, 'Remettre à zéro'),
    );
  }
}

// Composant qui nettoie son minuteur au démontage (changer de page pour le vérifier).
class Ticker extends Component {
  constructor(props) {
    super(props);
    this.state = { seconds: 0 };
  }

  onMount() {
    this.setInterval(() => this.setState((s) => ({ seconds: s.seconds + 1 })), 1000);
  }

  render() {
    return h('p', null, `Page ouverte depuis ${this.state.seconds} s.`);
  }
}

class Home extends Component {
  render() {
    return h('div', null,
      h('h1', null, 'Accueil'),
      h(Stepper, { label: 'Compteur A' }),
      h(Stepper, { label: 'Compteur B' }),
      h(Summary),
    );
  }
}

class About extends Component {
  render() {
    return h('div', null,
      h('h1', null, 'À propos'),
      h('p', null, 'Texte affiché tel quel, sans interprétation HTML : <b>pas en gras</b>.'),
      h(Ticker),
    );
  }
}

const pages = { '/': Home, '/a-propos': About };
const currentPath = () => location.hash.slice(1) || '/';

class App extends Component {
  constructor(props) {
    super(props);
    this.state = { path: currentPath() };
  }

  onMount() {
    this.listen(window, 'hashchange', () => this.setState({ path: currentPath() }));
  }

  onUpdate(prevProps, prevState) {
    // Changement de page : focus sur le nouveau titre (accessibilité).
    if (prevState.path !== this.state.path) focusElement(document.querySelector('h1'));
  }

  render() {
    const Page = pages[this.state.path];
    return h('div', null,
      h('nav', null,
        h('a', { href: '#/' }, 'Accueil'), ' | ',
        h('a', { href: '#/a-propos' }, 'À propos'), ' | ',
        h('a', { href: '#/inconnue' }, 'Page inconnue')),
      Page ? h(Page) : h('div', null, h('h1', null, 'Page introuvable')),
    );
  }
}

render(h(App), document.getElementById('app'));
