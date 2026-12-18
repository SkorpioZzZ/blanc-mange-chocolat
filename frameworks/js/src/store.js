/**
 * store.js — état partagé avec abonnements (patron Observateur).
 *
 * Pourquoi un store ?
 *   L'état local d'un composant suffit pour un champ de formulaire. Mais
 *   certaines données sont lues par plusieurs composants éloignés (utilisateur
 *   connecté, données reçues du serveur…). Les faire passer de parent en
 *   enfant devient vite illisible. Le store garde ces données à un seul
 *   endroit et prévient les abonnés quand elles changent.
 *
 * Règles :
 *   - l'état est remplacé, jamais modifié en place (on crée un nouvel objet) ;
 *     il est gelé (Object.freeze) pour qu'une modification directe échoue ;
 *   - les abonnés ne sont prévenus que si quelque chose a réellement changé ;
 *   - les « actions » regroupent les modifications nommées, pour que la
 *     logique de changement ne soit pas dispersée dans les composants.
 *
 * Exemple :
 *
 *   const store = createStore(
 *     { count: 0, user: null },
 *     {
 *       increment: (state, step = 1) => ({ count: state.count + step }),
 *       login: (state, user) => ({ user }),
 *     },
 *   );
 *   const stop = store.subscribe((state, prev) => console.log(state.count));
 *   store.actions.increment(2);   // affiche 2
 *   stop();                       // se désabonne
 */

/** Vrai si les deux objets ont les mêmes clés avec des valeurs identiques (===). */
function shallowEqual(a, b) {
  const keysA = Object.keys(a);
  if (keysA.length !== Object.keys(b).length) return false;
  return keysA.every((key) => Object.is(a[key], b[key]));
}

/**
 * @param {object} initialState
 * @param {Object<string, (state: object, ...args: any[]) => object|null>} [actions]
 */
export function createStore(initialState = {}, actions = {}) {
  let state = Object.freeze({ ...initialState });
  const listeners = new Set();

  /** Renvoie l'état courant (gelé : le lire, ne jamais le modifier). */
  function getState() {
    return state;
  }

  /**
   * Fusionne un morceau d'état. Accepte un objet ou une fonction état => objet.
   * Renvoyer null depuis la fonction annule la modification.
   */
  function setState(partial) {
    const patch = typeof partial === 'function' ? partial(state) : partial;
    if (!patch) return;

    const next = { ...state, ...patch };
    if (shallowEqual(state, next)) return; // rien n'a changé : personne n'est prévenu

    const previous = state;
    state = Object.freeze(next);
    // Copie de la liste : un abonné peut se désabonner pendant la notification.
    for (const listener of [...listeners]) listener(state, previous);
  }

  /**
   * Abonne une fonction (état, ancienÉtat) => void.
   * @returns {() => void} fonction de désabonnement
   */
  function subscribe(listener) {
    listeners.add(listener);
    return () => listeners.delete(listener);
  }

  /**
   * Abonnement à une partie de l'état seulement : listener n'est appelé que
   * si la valeur renvoyée par selector change. Évite des rendus inutiles.
   *
   *   store.select((s) => s.user, (user) => ...)
   */
  function select(selector, listener) {
    let current = selector(state);
    return subscribe((nextState) => {
      const value = selector(nextState);
      if (Object.is(value, current)) return;
      const previous = current;
      current = value;
      listener(value, previous);
    });
  }

  // Chaque action (state, ...args) => morceau devient store.actions.nom(...args).
  const boundActions = {};
  for (const [name, action] of Object.entries(actions)) {
    boundActions[name] = (...args) => setState((current) => action(current, ...args));
  }

  return { getState, setState, subscribe, select, actions: boundActions };
}
