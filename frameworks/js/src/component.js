/**
 * component.js — classe de base des composants.
 *
 * Un composant est une classe qui :
 *   - reçoit des props (données venues du parent, en lecture seule) ;
 *   - peut avoir un état local (this.state), modifié avec setState() ;
 *   - décrit son affichage dans render(), qui renvoie un vnode (voir h()) ;
 *   - peut réagir à son cycle de vie : onMount, onUpdate, onUnmount.
 *
 * Nettoyage automatique : les écouteurs, minuteurs et abonnements créés avec
 * this.listen(), this.setTimeout(), this.setInterval() et this.subscribe()
 * sont retirés automatiquement au démontage. C'est une exigence du sujet :
 * un écouteur oublié continue de tourner (et de consommer) après le départ
 * du composant, et peut tenter de modifier un DOM qui n'existe plus.
 *
 * Exemple :
 *
 *   class Counter extends Component {
 *     static props = { start: 'number' };
 *     constructor(props) {
 *       super(props);
 *       this.state = { count: props.start ?? 0 };
 *     }
 *     render() {
 *       return h('button', { onClick: () => this.setState({ count: this.state.count + 1 }) },
 *         `Compteur : ${this.state.count}`);
 *     }
 *   }
 */

import { checkProps } from './props.js';
import { scheduleRender } from './vdom.js';

export class Component {
  /**
   * Schéma de validation des props (voir props.js). null = pas de validation.
   * @type {object|null}
   */
  static props = null;

  /** @param {object} props */
  constructor(props = {}) {
    checkProps(this.constructor, props);
    this.props = props;
    this.state = {};

    // Champs internes, utilisés par vdom.js. Le préfixe _ signale « ne pas toucher ».
    this._tree = null; // dernier vnode renvoyé par render()
    this._prevState = null; // état avant le premier setState non encore rendu
    this._cleanups = []; // fonctions à appeler au démontage
    this._unmounted = false;
  }

  /* ---------------------------------------------------------------------- */
  /* À redéfinir dans les composants                                         */
  /* ---------------------------------------------------------------------- */

  /** Décrit l'affichage. Doit renvoyer UN vnode racine. */
  render() {
    throw new Error(`${this.constructor.name} doit définir render().`);
  }

  /** Appelé une fois, après l'insertion dans le document. */
  onMount() {}

  /**
   * Appelé après chaque nouveau rendu (pas après le premier).
   * @param {object} prevProps
   * @param {object} prevState
   */
  onUpdate(prevProps, prevState) {}

  /** Appelé juste avant le retrait du document. Le nettoyage automatique suit. */
  onUnmount() {}

  /* ---------------------------------------------------------------------- */
  /* État                                                                    */
  /* ---------------------------------------------------------------------- */

  /**
   * Fusionne un morceau d'état et demande un nouveau rendu.
   * Accepte un objet ou une fonction (état, props) => objet, utile quand le
   * nouvel état dépend de l'ancien.
   *
   * Le rendu n'est pas immédiat : plusieurs setState à la suite sont
   * regroupés en un seul rendu (voir scheduleRender dans vdom.js).
   *
   * @param {object|Function} partial
   */
  setState(partial) {
    if (this._unmounted) return; // ex. réponse réseau arrivée après le départ
    const patch = typeof partial === 'function' ? partial(this.state, this.props) : partial;
    if (!patch) return;

    if (this._prevState === null) this._prevState = this.state;
    // Nouvel objet à chaque fois : on ne modifie jamais l'ancien état en place,
    // ce qui permet de le comparer dans onUpdate(prevProps, prevState).
    this.state = { ...this.state, ...patch };

    // Pas encore monté (setState dans le constructeur) : rien à redessiner.
    if (this._tree) scheduleRender(this);
  }

  /** Force un nouveau rendu sans changer l'état (ex. après un changement du store). */
  update() {
    if (!this._unmounted && this._tree) scheduleRender(this);
  }

  /* ---------------------------------------------------------------------- */
  /* Ressources nettoyées automatiquement au démontage                       */
  /* ---------------------------------------------------------------------- */

  /** Enregistre une fonction à appeler au démontage. */
  addCleanup(fn) {
    this._cleanups.push(fn);
  }

  /** addEventListener retiré automatiquement (ex. sur window ou document). */
  listen(target, type, handler, options) {
    target.addEventListener(type, handler, options);
    this.addCleanup(() => target.removeEventListener(type, handler, options));
  }

  /** setTimeout annulé automatiquement si le composant disparaît avant. */
  setTimeout(fn, delay) {
    const id = setTimeout(fn, delay);
    this.addCleanup(() => clearTimeout(id));
    return id;
  }

  /** setInterval arrêté automatiquement. */
  setInterval(fn, delay) {
    const id = setInterval(fn, delay);
    this.addCleanup(() => clearInterval(id));
    return id;
  }

  /**
   * S'abonne à un store (voir store.js). Par défaut, tout changement du
   * store redessine le composant. Désabonnement automatique.
   */
  subscribe(store, listener = () => this.update()) {
    this.addCleanup(store.subscribe(listener));
  }

  /* ---------------------------------------------------------------------- */
  /* Appelés par vdom.js                                                     */
  /* ---------------------------------------------------------------------- */

  _didMount() {
    if (!this._unmounted) this.onMount();
  }

  _willUnmount() {
    this.onUnmount();
    this._unmounted = true;
    for (const cleanup of this._cleanups) cleanup();
    this._cleanups = [];
  }
}
