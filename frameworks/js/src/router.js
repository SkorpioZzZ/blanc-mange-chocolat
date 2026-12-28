/**
 * router.js — routeur côté client basé sur l'History API.
 *
 * Pourquoi ?
 *   Le sujet impose une application sans rechargement de page. Le routeur
 *   change l'URL avec history.pushState() (pas de requête au serveur), puis
 *   indique quelle route afficher. Les boutons Précédent/Suivant du navigateur
 *   déclenchent l'événement « popstate », que le routeur écoute aussi.
 *
 * Le routeur ne dessine rien lui-même : il tient la route courante dans un
 * store (voir store.js). Le composant racine de l'application s'y abonne et
 * affiche le composant de la route. Le routeur reste ainsi indépendant du
 * DOM virtuel et testable seul.
 *
 * Exemple :
 *
 *   const router = createRouter({
 *     routes: [
 *       { path: '/', component: Accueil },
 *       { path: '/profil/:id', component: Profil, guard: () => estConnecte() || '/connexion' },
 *     ],
 *     notFound: PageIntrouvable,
 *   });
 *   router.start();
 *   router.navigate('/profil/42');
 *   router.current();   // { path: '/profil/42', params: { id: '42' }, query: {}, route, component }
 *
 * Les liens <a href="/profil/42" data-link> sont interceptés automatiquement.
 *
 * Note : le serveur web doit renvoyer index.html pour toutes les URL du front
 * (sinon un rechargement sur /profil/42 donne une 404 du serveur).
 */

import { createStore } from './store.js';

/**
 * Compare un motif ('/profil/:id') à un chemin ('/profil/42').
 * Renvoie les paramètres ({ id: '42' }) ou null si le chemin ne correspond pas.
 *
 * @param {string} pattern
 * @param {string} path
 * @returns {Object<string,string>|null}
 */
export function matchPath(pattern, path) {
  const patternParts = trimSlashes(pattern).split('/');
  const pathParts = trimSlashes(path).split('/');
  if (patternParts.length !== pathParts.length) return null;

  const params = {};
  for (let i = 0; i < patternParts.length; i++) {
    const expected = patternParts[i];
    const actual = pathParts[i];
    if (expected.startsWith(':')) {
      if (actual === '') return null; // un paramètre ne peut pas être vide
      try {
        params[expected.slice(1)] = decodeURIComponent(actual);
      } catch {
        return null; // encodage invalide (ex. "%E0") : on considère que ça ne correspond pas
      }
    } else if (expected !== actual) {
      return null;
    }
  }
  return params;
}

function trimSlashes(path) {
  return path.replace(/^\/+|\/+$/g, '');
}

/** Transforme "?a=1&b=2" en { a: '1', b: '2' }. */
function parseQuery(search) {
  return Object.fromEntries(new URLSearchParams(search));
}

// Au-delà, une garde qui redirige vers une route qui redirige… est une boucle.
const MAX_REDIRECTS = 5;

/**
 * @param {object} options
 * @param {Array<{path: string, component?: any, guard?: Function, meta?: object}>} options.routes
 * @param {any} [options.notFound]   composant affiché quand aucune route ne correspond (page 404)
 * @param {Window} [options.window]  injectable pour les tests
 */
export function createRouter({ routes, notFound = null, window: win = globalThis.window }) {
  const store = createStore({ route: null });
  const cleanups = [];

  /**
   * Cherche la route d'une URL et applique sa garde.
   * Une garde renvoie true (accès autorisé) ou un chemin de redirection.
   */
  function resolve(url, redirects = 0) {
    const { pathname, search } = new URL(url, 'http://local');

    for (const route of routes) {
      const params = matchPath(route.path, pathname);
      if (!params) continue;

      const match = { path: pathname, url: pathname + search, params, query: parseQuery(search), route, component: route.component };

      if (route.guard) {
        const verdict = route.guard(match);
        if (verdict !== true) {
          if (typeof verdict !== 'string') {
            throw new TypeError(`Garde de ${route.path} : true ou un chemin de redirection attendu.`);
          }
          if (redirects >= MAX_REDIRECTS) throw new Error(`Boucle de redirection depuis ${pathname}.`);
          return { redirect: verdict, ...resolve(verdict, redirects + 1) };
        }
      }
      return match;
    }

    // Aucune route : page 404 du front.
    return { path: pathname, url: pathname + search, params: {}, query: parseQuery(search), route: null, component: notFound };
  }

  /** Met à jour la route courante d'après l'URL affichée. */
  function sync() {
    const match = resolve(win.location.pathname + win.location.search);
    if (match.redirect) {
      // On remplace l'entrée d'historique : « Précédent » ne doit pas ramener
      // sur la page refusée, qui redirigerait à nouveau.
      // match.url (et non match.path) : garde les paramètres de la redirection (?suite=…).
      win.history.replaceState(null, '', match.url);
    }
    store.setState({ route: match });
  }

  /**
   * Change de page sans rechargement.
   * @param {string} path
   * @param {{replace?: boolean}} [options] replace : ne crée pas d'entrée d'historique
   */
  function navigate(path, { replace = false } = {}) {
    if (replace) win.history.replaceState(null, '', path);
    else win.history.pushState(null, '', path);
    sync();
  }

  /** Intercepte les clics sur <a data-link> pour éviter le rechargement. */
  function onClick(event) {
    // On laisse faire le navigateur pour Ctrl/Cmd+clic (nouvel onglet), clic milieu, etc.
    if (event.defaultPrevented || event.button !== 0) return;
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    const link = event.target.closest?.('a[data-link]');
    if (!link || link.target === '_blank') return;

    const url = new URL(link.href, win.location.href);
    if (url.origin !== win.location.origin) return; // lien externe : comportement normal

    event.preventDefault();
    navigate(url.pathname + url.search);
  }

  /** Démarre l'écoute de l'historique et des liens, puis lit l'URL initiale. */
  function start() {
    win.addEventListener('popstate', sync);
    win.document.addEventListener('click', onClick);
    cleanups.push(
      () => win.removeEventListener('popstate', sync),
      () => win.document.removeEventListener('click', onClick),
    );
    sync();
  }

  /** Arrête l'écoute (utile pour les tests ou un démontage complet). */
  function stop() {
    for (const cleanup of cleanups.splice(0)) cleanup();
  }

  return {
    start,
    stop,
    navigate,
    resolve,
    /** Route courante : { path, url, params, query, route, component }. */
    current: () => store.getState().route,
    /** S'abonne aux changements de route. Renvoie la fonction de désabonnement. */
    subscribe: (listener) => store.subscribe((state) => listener(state.route)),
  };
}
