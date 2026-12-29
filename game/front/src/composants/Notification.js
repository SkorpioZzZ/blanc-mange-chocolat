/** Message temporaire en bas de l'écran. L'annonce vocale est faite par notifier(). */
import { Component, h } from '../framework.js';
import { notification } from '../services.js';

const DUREE = 7000; // ms : assez long pour lire une phrase

export class Notification extends Component {
  onMount() {
    this.subscribe(notification, ({ message }) => {
      this.update();
      // Un nouveau message relance le compte à rebours du précédent.
      clearTimeout(this.minuteur);
      if (message) this.minuteur = this.setTimeout(() => notification.setState({ message: null }), DUREE);
    });
  }

  render() {
    const { message } = notification.getState();
    return h('div', { className: 'c-notification-stack' },
      message && h('div', { className: `c-notification c-notification--${message.type}` },
        h('p', { className: 'c-notification__title' }, message.texte)));
  }
}
