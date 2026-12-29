/** Lien d'invitation /rejoindre/K7P2QX : entre dans la salle, puis y emmène le joueur. */
import { Component, h } from '../framework.js';
import { aller } from '../navigation.js';
import { api, session } from '../services.js';
import { messageErreur } from '../textes.js';

export class PageRejoindre extends Component {
  constructor(props) {
    super(props);
    this.state = { erreur: null };
  }

  async onMount() {
    try {
      // Rejoindre deux fois la même salle est sans effet côté serveur : le lien peut être rouvert.
      const room = await api.rejoindreParCode(this.props.params.code);
      aller(`/salle/${room.id}`, { remplacer: true });
    } catch (erreur) {
      if (erreur.code === 'ALREADY_IN_ROOM') session.entrerDansSalle(erreur.details.roomId);
      this.setState({ erreur: erreur.code === 'VALIDATION_FAILED' ? 'Ce lien d’invitation est incorrect.' : messageErreur(erreur) });
    }
  }

  render() {
    const { erreur } = this.state;
    return h('div', { className: 'l-container j-page j-page--etroite' },
      h('section', { className: 'c-panel' },
        h('div', { className: 'c-panel__body l-stack' },
          h('h1', null, 'Rejoindre une partie'),
          h('p', { role: 'status' }, erreur ?? 'On t’ouvre la porte…'),
          erreur && h('a', { href: '/salon', 'data-link': true, className: 'c-button' }, 'Aller au salon'))));
  }
}
