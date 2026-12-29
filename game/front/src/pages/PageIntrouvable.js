/** Page 404 du front : aucune route ne correspond à l'adresse. */
import { Component, h } from '../framework.js';

export class PageIntrouvable extends Component {
  render() {
    return h('div', { className: 'l-container j-page j-page--etroite' },
      h('section', { className: 'c-panel' },
        h('div', { className: 'c-panel__body l-stack' },
          h('h1', null, 'Page introuvable'),
          h('p', null, 'Cette adresse ne mène nulle part. Le canard a dû manger la page.'),
          h('a', { href: '/salon', 'data-link': true, className: 'c-button' }, 'Retour au salon'))));
  }
}
