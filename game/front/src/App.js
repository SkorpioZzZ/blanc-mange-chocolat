/** Composant racine : en-tête, page de la route courante, notification. */
import { Component, focusElement, h } from './framework.js';
import { EnTete } from './composants/EnTete.js';
import { Notification } from './composants/Notification.js';

export class App extends Component {
  static props = { routeur: { type: 'object', required: true } };

  onMount() {
    const { routeur } = this.props;
    this.addCleanup(routeur.subscribe(() => this.update()));
    this.chemin = routeur.current().path;
    this.changerTitre();
  }

  onUpdate() {
    const { path } = this.props.routeur.current();
    if (path === this.chemin) return; // simple mise à jour : ne pas voler le focus au joueur
    this.chemin = path;
    this.changerTitre();
    // Sans rechargement, le focus resterait sur un bouton disparu : on le met sur le titre
    // de la nouvelle page, que le lecteur d'écran annonce.
    focusElement(document.querySelector('h1'));
    window.scrollTo(0, 0);
  }

  changerTitre() {
    const titre = this.props.routeur.current().route?.meta.titre ?? 'Page introuvable';
    document.title = `${titre} · Blanc Mangé Chocolat`;
  }

  render() {
    const { component: Page, params, path, query, route } = this.props.routeur.current();
    return h('div', { className: 'j-app' },
      h('a', { href: '#contenu', className: 'u-skip-link' }, 'Aller au contenu'),
      // Toujours une <div> ici, même vide : le DOM virtuel compare par position, la page
      // garde ainsi la même place que l'en-tête soit affiché ou non.
      h('div', null, route?.meta.entete && h(EnTete, { chemin: path })),
      h('main', { id: 'contenu', tabindex: '-1' }, h(Page, { params, query })),
      h(Notification),
    );
  }
}
