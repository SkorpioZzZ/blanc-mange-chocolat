import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRouter, matchPath } from '../src/router.js';

/** Faux window : juste location, history et les écouteurs. */
function fakeWindow(initialPath = '/') {
  const listeners = {};
  const docListeners = {};
  const win = {
    location: { pathname: initialPath, search: '', origin: 'http://local', href: `http://local${initialPath}` },
    history: {
      entries: [initialPath],
      pushState(_state, _title, url) { this.entries.push(url); setUrl(url); },
      replaceState(_state, _title, url) { this.entries[this.entries.length - 1] = url; setUrl(url); },
    },
    addEventListener: (type, fn) => { listeners[type] = fn; },
    removeEventListener: (type) => { delete listeners[type]; },
    document: {
      addEventListener: (type, fn) => { docListeners[type] = fn; },
      removeEventListener: (type) => { delete docListeners[type]; },
    },
    listeners,
    docListeners,
  };
  function setUrl(url) {
    const parsed = new URL(url, 'http://local');
    win.location.pathname = parsed.pathname;
    win.location.search = parsed.search;
    win.location.href = parsed.href;
  }
  return win;
}

const Home = 'Home';
const Profile = 'Profile';
const Login = 'Login';
const NotFound = 'NotFound';

test('JS-21 matchPath extrait les paramètres et refuse les chemins différents', () => {
  assert.deepEqual(matchPath('/profil/:id', '/profil/42'), { id: '42' });
  assert.deepEqual(matchPath('/a/:x/b/:y', '/a/1/b/2/'), { x: '1', y: '2' });
  assert.deepEqual(matchPath('/profil/:id', '/profil/caf%C3%A9'), { id: 'café' });
  assert.equal(matchPath('/profil/:id', '/profil'), null);
  assert.equal(matchPath('/profil/:id', '/profil/1/plus'), null);
  assert.equal(matchPath('/', '/autre'), null);
});

test('JS-22 navigate change l’URL sans rechargement et met à jour la route', () => {
  const win = fakeWindow('/');
  const router = createRouter({ routes: [{ path: '/', component: Home }, { path: '/profil/:id', component: Profile }], window: win });
  const seen = [];
  router.subscribe((route) => seen.push(route.component));
  router.start();

  router.navigate('/profil/7?onglet=infos');
  assert.equal(router.current().component, Profile);
  assert.deepEqual(router.current().params, { id: '7' });
  assert.deepEqual(router.current().query, { onglet: 'infos' });
  assert.deepEqual(win.history.entries, ['/', '/profil/7?onglet=infos']);
  assert.deepEqual(seen, [Home, Profile]);
});

test('JS-23 route inconnue = composant 404', () => {
  const router = createRouter({ routes: [{ path: '/', component: Home }], notFound: NotFound, window: fakeWindow('/nulle-part') });
  router.start();
  assert.equal(router.current().component, NotFound);
  assert.equal(router.current().route, null);
});

test('JS-24 une garde refuse l’accès et redirige en remplaçant l’historique', () => {
  let loggedIn = false;
  const win = fakeWindow('/');
  const router = createRouter({
    routes: [
      { path: '/', component: Home },
      { path: '/connexion', component: Login },
      { path: '/profil/:id', component: Profile, guard: () => loggedIn || '/connexion' },
    ],
    window: win,
  });
  router.start();

  router.navigate('/profil/1');
  assert.equal(router.current().component, Login);
  assert.equal(win.location.pathname, '/connexion');
  assert.deepEqual(win.history.entries, ['/', '/connexion'], 'la page refusée ne reste pas dans l’historique');

  loggedIn = true;
  router.navigate('/profil/1');
  assert.equal(router.current().component, Profile);
});

test('JS-25 une boucle de redirection est détectée', () => {
  const router = createRouter({
    routes: [
      { path: '/a', guard: () => '/b' },
      { path: '/b', guard: () => '/a' },
    ],
    window: fakeWindow('/'),
  });
  assert.throws(() => router.resolve('/a'), /Boucle/);
});

test('JS-26 popstate (bouton Précédent) resynchronise la route ; stop retire les écouteurs', () => {
  const win = fakeWindow('/');
  const router = createRouter({ routes: [{ path: '/', component: Home }, { path: '/profil/:id', component: Profile }], window: win });
  router.start();
  router.navigate('/profil/3');

  win.location.pathname = '/'; // le navigateur a reculé dans l'historique
  win.listeners.popstate();
  assert.equal(router.current().component, Home);

  router.stop();
  assert.equal(win.listeners.popstate, undefined);
  assert.equal(win.docListeners.click, undefined);
});

test('JS-44 une redirection de garde garde ses paramètres dans l\'adresse affichée', () => {
  const win = fakeWindow('/profil/42');
  const router = createRouter({
    routes: [
      { path: '/connexion', component: Login },
      { path: '/profil/:id', component: Profile, guard: ({ path }) => `/connexion?suite=${encodeURIComponent(path)}` },
    ],
    window: win,
  });
  router.start();
  assert.equal(router.current().component, Login);
  assert.equal(router.current().query.suite, '/profil/42');
  // Sans cela, un rechargement de la page oublierait où aller ensuite.
  assert.equal(win.location.search, '?suite=%2Fprofil%2F42');
});
