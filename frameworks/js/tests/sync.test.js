import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createPoller, createServerClock } from '../src/sync.js';

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Faux document : seulement visibilityState et ses écouteurs. */
function fakeDocument() {
  const listeners = new Set();
  return {
    visibilityState: 'visible',
    addEventListener: (_type, fn) => listeners.add(fn),
    removeEventListener: (_type, fn) => listeners.delete(fn),
    setHidden(hidden) {
      this.visibilityState = hidden ? 'hidden' : 'visible';
      for (const fn of listeners) fn();
    },
    get listenerCount() { return listeners.size; },
  };
}

test('JS-27 le poller envoie la dernière version et ne transmet que les changements', async () => {
  const sentVersions = [];
  const responses = [{ version: 1, data: 'A' }, null, { version: 2, data: 'B' }];
  const received = [];
  const doc = fakeDocument();

  const poller = createPoller({
    request: async (version) => { sentVersions.push(version); return responses.shift() ?? null; },
    onData: (data, version) => received.push([data, version]),
    interval: 5,
    document: doc,
  });
  poller.start();
  await wait(40);
  poller.stop();

  assert.deepEqual(sentVersions.slice(0, 3), [null, 1, 1]);
  assert.deepEqual(received, [['A', 1], ['B', 2]]);
  assert.equal(doc.listenerCount, 0, 'stop retire l’écouteur visibilitychange');
});

test('JS-28 après une erreur : délais croissants, statut « reconnecting », état complet redemandé', async () => {
  const sentVersions = [];
  const statuses = [];
  let calls = 0;

  const poller = createPoller({
    request: async (version) => {
      sentVersions.push(version);
      calls++;
      if (calls === 1) return { version: 4, data: 'x' };
      if (calls <= 3) throw new Error('réseau coupé');
      return null;
    },
    onData: () => {},
    onStatus: (status, detail) => statuses.push(status === 'reconnecting' ? `reconnecting:${detail.nextTryIn}` : status),
    interval: 5,
    retryDelays: [5, 10],
    document: fakeDocument(),
  });
  poller.start();
  await wait(60);
  poller.stop();

  assert.deepEqual(statuses.slice(0, 4), ['connected', 'reconnecting:5', 'reconnecting:10', 'connected']);
  assert.deepEqual(sentVersions.slice(0, 4), [null, 4, null, null], 'après une erreur, version oubliée');
});

test('JS-29 onglet masqué : plus aucune requête ; retour : requête immédiate', async () => {
  let calls = 0;
  const statuses = [];
  const doc = fakeDocument();
  const poller = createPoller({
    request: async () => { calls++; return null; },
    onData: () => {},
    onStatus: (s) => statuses.push(s),
    interval: 5,
    document: doc,
  });
  poller.start();
  await wait(12);

  doc.setHidden(true);
  const callsWhenHidden = calls;
  await wait(30);
  assert.equal(calls, callsWhenHidden, 'aucune requête onglet masqué');
  assert.ok(statuses.includes('paused'));

  doc.setHidden(false);
  await wait(1);
  assert.equal(calls, callsWhenHidden + 1, 'requête dès le retour');
  poller.stop();
});

test('JS-30 setInterval change la fréquence (fréquence adaptative)', async () => {
  let calls = 0;
  const poller = createPoller({
    request: async () => { calls++; return null; },
    onData: () => {},
    interval: 1000,
    document: fakeDocument(),
  });
  poller.start();
  await wait(5);
  assert.equal(calls, 1);

  poller.setInterval(5);
  poller.refresh();
  await wait(40);
  poller.stop();
  assert.ok(calls >= 4, `au moins 4 requêtes après accélération (reçu ${calls})`);
});

test('JS-45 refresh() remplace la requête programmée : une seule boucle, même après plusieurs appels', async () => {
  let calls = 0;
  const poller = createPoller({
    request: async () => { calls++; return null; },
    onData: () => {},
    interval: 60,
    document: fakeDocument(),
  });
  poller.start();
  await wait(5);
  for (let i = 0; i < 4; i++) {
    poller.refresh();
    await wait(5);
  }

  calls = 0;
  await wait(150); // au plus 3 intervalles de 60 ms ; avec une boucle par refresh() : 10 requêtes
  poller.stop();
  assert.ok(calls >= 1 && calls <= 3, `une seule boucle attendue (reçu ${calls} requêtes)`);
});

test('JS-31 horloge serveur : décalage, latence et temps restant jamais négatif', () => {
  let local = 1_000_000;
  const clock = createServerClock(() => local);

  clock.update(1_005_000); // le serveur a 5 s d'avance
  assert.equal(clock.offset, 5000);
  assert.equal(clock.remaining(1_015_000), 10_000);

  clock.update(1_005_000, 200); // 200 ms d'aller-retour : +100 ms
  assert.equal(clock.offset, 5100);

  local += 60_000;
  assert.equal(clock.remaining(1_015_000), 0);

  clock.update('1970-01-01T00:16:40.000Z'); // 1 000 000 ms en ISO 8601
  assert.equal(clock.offset, 1_000_000 - local);
  assert.throws(() => clock.update('pas une date'), TypeError);
});
