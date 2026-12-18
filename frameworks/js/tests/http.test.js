import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createHttpClient, HttpError } from '../src/http.js';

/** Réponse JSON (Response est fourni par Node 18+, comme dans le navigateur). */
const json = (status, body) =>
  new Response(body === undefined ? null : JSON.stringify(body), {
    status,
    headers: { 'content-type': 'application/json' },
  });

/**
 * Faux fetch : rejoue une liste de comportements, un par appel, et note les appels.
 * Un comportement est une Response, une Error (échec réseau) ou 'hang' (ne répond
 * jamais, sauf annulation : comme un vrai fetch, il rejette alors avec AbortError).
 */
function fakeFetch(...behaviours) {
  const calls = [];
  const impl = (url, init) => {
    calls.push({ url, init });
    const next = behaviours.length > 1 ? behaviours.shift() : behaviours[0];
    if (next === 'hang') {
      return new Promise((_resolve, reject) => {
        init.signal.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')));
      });
    }
    if (next instanceof Error) return Promise.reject(next);
    return Promise.resolve(next.clone());
  };
  impl.calls = calls;
  return impl;
}

const noDelay = () => 0;

test('JS-35 GET : URL, query, en-têtes et corps JSON', async () => {
  const fetch = fakeFetch(json(200, { id: 42 }));
  const api = createHttpClient({ baseUrl: '/api', fetch, headers: () => ({ 'X-CSRF-Token': 'abc' }) });

  const result = await api.get('/items', { query: { page: 2, filtre: undefined, q: 'a b' } });

  assert.deepEqual(result, { id: 42 });
  assert.equal(fetch.calls[0].url, '/api/items?page=2&q=a+b');
  assert.equal(fetch.calls[0].init.method, 'GET');
  assert.equal(fetch.calls[0].init.headers['X-CSRF-Token'], 'abc');
  assert.equal(fetch.calls[0].init.headers.Accept, 'application/json');
});

test('JS-36 POST : un objet est envoyé en JSON ; 204 renvoie null', async () => {
  const fetch = fakeFetch(new Response(null, { status: 204 }));
  const api = createHttpClient({ fetch });

  const result = await api.post('/messages', { body: { texte: 'Bonjour' } });

  assert.equal(result, null);
  assert.equal(fetch.calls[0].init.body, '{"texte":"Bonjour"}');
  assert.equal(fetch.calls[0].init.headers['Content-Type'], 'application/json');
});

test('JS-37 une réponse 4xx devient une HttpError avec code, message et details', async () => {
  const fetch = fakeFetch(json(422, { code: 'VALIDATION', message: 'Champ invalide', details: { nom: 'requis' } }));
  const api = createHttpClient({ fetch });

  await assert.rejects(api.post('/x', { body: {} }), (error) => {
    assert.ok(error instanceof HttpError);
    assert.equal(error.kind, 'http');
    assert.equal(error.status, 422);
    assert.equal(error.code, 'VALIDATION');
    assert.equal(error.message, 'Champ invalide');
    assert.deepEqual(error.details, { nom: 'requis' });
    return true;
  });
  assert.equal(fetch.calls.length, 1, 'une 422 n’est pas rejouée');
});

test('JS-38 délai dépassé : HttpError « timeout » après le nombre de tentatives prévu', async () => {
  const fetch = fakeFetch('hang');
  const api = createHttpClient({ fetch, timeout: 10, retries: 2, retryDelay: noDelay });

  await assert.rejects(api.get('/lent'), (error) => error.kind === 'timeout');
  assert.equal(fetch.calls.length, 3, '1 essai + 2 nouvelles tentatives');
});

test('JS-39 erreur réseau puis 503 puis succès : les nouvelles tentatives réussissent', async () => {
  const fetch = fakeFetch(new TypeError('Failed to fetch'), json(503, { message: 'indisponible' }), json(200, { ok: true }));
  const delays = [];
  const api = createHttpClient({ fetch, retries: 3, retryDelay: (attempt) => { delays.push(attempt); return 0; } });

  assert.deepEqual(await api.get('/instable'), { ok: true });
  assert.equal(fetch.calls.length, 3);
  assert.deepEqual(delays, [1, 2]);
});

test('JS-40 POST n’est pas rejoué par défaut (non idempotent), sauf demande explicite', async () => {
  const failing = fakeFetch(new TypeError('Failed to fetch'));
  const api = createHttpClient({ fetch: failing, retries: 3, retryDelay: noDelay });
  await assert.rejects(api.post('/action', { body: { a: 1 } }), (error) => error.kind === 'network');
  assert.equal(failing.calls.length, 1);

  const flaky = fakeFetch(new TypeError('Failed to fetch'), json(200, { ok: true }));
  const api2 = createHttpClient({ fetch: flaky, retryDelay: noDelay });
  assert.deepEqual(await api2.post('/action', { body: { a: 1 }, retries: 1 }), { ok: true });
  assert.equal(flaky.calls.length, 2);
});

test('JS-41 annulation par l’appelant : HttpError « abort », sans nouvelle tentative', async () => {
  const fetch = fakeFetch('hang');
  const api = createHttpClient({ fetch, timeout: 1000, retries: 3, retryDelay: noDelay });
  const controller = new AbortController();

  const pending = api.get('/long', { signal: controller.signal });
  controller.abort();

  await assert.rejects(pending, (error) => error.kind === 'abort');
  assert.equal(fetch.calls.length, 1);
});

test('JS-42 état de chargement : loading vrai pendant les requêtes, faux après, même en cas d’échec', async () => {
  const fetch = fakeFetch(json(200, {}), json(500, {}));
  const api = createHttpClient({ fetch, retries: 0 });
  const seen = [];
  api.status.subscribe((s) => seen.push(s.pending));

  const a = api.get('/a');
  const b = api.get('/b');
  assert.equal(api.status.getState().loading, true);
  assert.equal(api.status.getState().pending, 2);

  await a;
  await assert.rejects(b);
  assert.equal(api.status.getState().loading, false);
  assert.deepEqual(seen, [1, 2, 1, 0]);
});

test('JS-43 JSON illisible : HttpError « parse »', async () => {
  const fetch = fakeFetch(new Response('{pas du json', { status: 200, headers: { 'content-type': 'application/json' } }));
  const api = createHttpClient({ fetch });
  await assert.rejects(api.get('/casse'), (error) => error.kind === 'parse' && error.body === '{pas du json');
});
