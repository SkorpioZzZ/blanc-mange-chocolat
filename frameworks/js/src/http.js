/**
 * http.js — client HTTP à base de Promises, construit sur fetch().
 *
 * Pourquoi ne pas appeler fetch() directement partout ?
 *   fetch() seul ne gère ni délai maximal (une requête peut rester bloquée
 *   indéfiniment sur un réseau lent), ni nouvelles tentatives, et il ne
 *   considère PAS une réponse 404 ou 500 comme une erreur : la Promise est
 *   résolue normalement. Ce client ajoute ces comportements à un seul endroit :
 *
 *   - délai maximal (timeout) avec AbortController ;
 *   - nouvelles tentatives avec délais croissants, seulement quand c'est sans
 *     risque (voir isRetryable) ;
 *   - une seule classe d'erreur, HttpError, qui dit ce qui s'est passé
 *     (réponse d'erreur du serveur, délai dépassé, réseau, annulation, JSON
 *     illisible) ;
 *   - un état de chargement observable (nombre de requêtes en cours), pour
 *     afficher un indicateur et désactiver les boutons pendant l'envoi.
 *
 * Exemple :
 *
 *   const api = createHttpClient({ baseUrl: '/api', timeout: 8000 });
 *   api.status.subscribe(({ loading }) => indicateur.hidden = !loading);
 *
 *   try {
 *     const profil = await api.get('/profils/42', { query: { details: 1 } });
 *     await api.post('/messages', { body: { texte: 'Bonjour' } });
 *   } catch (error) {
 *     if (error instanceof HttpError && error.status === 422) afficher(error.details);
 *   }
 */

import { createStore } from './store.js';

/**
 * Erreur unique du client. `kind` indique la catégorie :
 *   'http'    : le serveur a répondu avec un statut d'erreur (4xx, 5xx) ;
 *   'timeout' : pas de réponse dans le délai ;
 *   'network' : la requête n'a pas pu partir ou aboutir (hors ligne, DNS, CORS…) ;
 *   'abort'   : annulée volontairement par l'appelant (signal) ;
 *   'parse'   : réponse annoncée en JSON mais illisible.
 *
 * Pour 'http', si le corps suit le format d'erreur { code, message, details },
 * ces champs sont recopiés sur l'erreur.
 */
export class HttpError extends Error {
  constructor(kind, message, { status = null, code = null, details = null, body = null, cause } = {}) {
    super(message, { cause });
    this.name = 'HttpError';
    this.kind = kind;
    this.status = status;
    this.code = code;
    this.details = details;
    this.body = body;
  }
}

// Méthodes idempotentes : les rejouer donne le même résultat que les envoyer
// une fois. POST et PATCH ne le sont pas : une nouvelle tentative après un
// délai dépassé pourrait appliquer l'action deux fois (la première requête a
// pu arriver au serveur). On ne les rejoue donc que si l'appelant le demande
// explicitement (options.retries), par exemple avec une clé d'idempotence.
const IDEMPOTENT_METHODS = new Set(['GET', 'HEAD', 'OPTIONS', 'PUT', 'DELETE']);

// Statuts temporaires : réessayer a une chance de réussir. Une 400 ou une 404
// échouera pareil à chaque fois, inutile d'insister.
const RETRYABLE_STATUSES = new Set([408, 429, 502, 503, 504]);

/** Une erreur vaut-elle une nouvelle tentative ? */
function isRetryable(error) {
  if (error.kind === 'timeout' || error.kind === 'network') return true;
  return error.kind === 'http' && RETRYABLE_STATUSES.has(error.status);
}

/** Délai par défaut avant la tentative n° attempt (1, 2…) : 300 ms, 600 ms, 1,2 s… */
const defaultRetryDelay = (attempt) => 300 * 2 ** (attempt - 1);

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** Construit l'URL finale avec la query (les valeurs null/undefined sont ignorées). */
function buildUrl(baseUrl, path, query) {
  const url = baseUrl + path;
  if (!query) return url;
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) {
    if (value !== undefined && value !== null) params.append(key, String(value));
  }
  const search = params.toString();
  if (!search) return url;
  return url + (url.includes('?') ? '&' : '?') + search;
}

/** Lit le corps de la réponse selon son type. */
async function readBody(response) {
  if (response.status === 204 || response.status === 205) return null;
  const type = response.headers.get('content-type') ?? '';
  if (!type.includes('json')) return response.text();

  const text = await response.text();
  if (text === '') return null;
  try {
    return JSON.parse(text);
  } catch (cause) {
    throw new HttpError('parse', 'Réponse JSON illisible.', { status: response.status, body: text, cause });
  }
}

/**
 * @param {object} [options]
 * @param {string} [options.baseUrl]   préfixe de toutes les URL (ex. '/api')
 * @param {number} [options.timeout]   délai maximal par tentative, en ms
 * @param {number} [options.retries]   nouvelles tentatives pour les méthodes idempotentes
 * @param {(attempt: number) => number} [options.retryDelay]  délai avant chaque nouvelle tentative
 * @param {object|(() => object)} [options.headers]  en-têtes ajoutés à chaque requête ; une
 *        fonction est rappelée à chaque fois (utile pour un jeton qui change : CSRF, session…)
 * @param {RequestCredentials} [options.credentials] envoi des cookies ('same-origin' par défaut)
 * @param {typeof fetch} [options.fetch] injectable pour les tests
 */
export function createHttpClient({
  baseUrl = '',
  timeout = 8000,
  retries = 2,
  retryDelay = defaultRetryDelay,
  headers: defaultHeaders = {},
  credentials = 'same-origin',
  fetch: fetchImpl = (...args) => globalThis.fetch(...args),
} = {}) {
  // État de chargement observable : pending = requêtes en cours.
  const status = createStore({ pending: 0, loading: false });
  const changePending = (delta) =>
    status.setState((s) => ({ pending: s.pending + delta, loading: s.pending + delta > 0 }));

  /**
   * UNE tentative : fetch avec délai maximal, puis lecture et vérification du statut.
   */
  async function attemptOnce(url, init, timeoutMs, outerSignal) {
    const controller = new AbortController();
    let timedOut = false;
    const timer = setTimeout(() => {
      timedOut = true;
      controller.abort();
    }, timeoutMs);
    // Si l'appelant annule (ex. composant démonté), on annule aussi la requête en cours.
    const forwardAbort = () => controller.abort();
    outerSignal?.addEventListener('abort', forwardAbort);

    try {
      let response;
      try {
        response = await fetchImpl(url, { ...init, signal: controller.signal });
      } catch (cause) {
        if (timedOut) throw new HttpError('timeout', `Pas de réponse après ${timeoutMs} ms.`, { cause });
        if (outerSignal?.aborted) throw new HttpError('abort', 'Requête annulée.', { cause });
        throw new HttpError('network', 'Le serveur est injoignable.', { cause });
      }

      const body = await readBody(response);
      if (!response.ok) {
        const isErrorFormat = body !== null && typeof body === 'object';
        throw new HttpError('http', (isErrorFormat && body.message) || `Erreur HTTP ${response.status}.`, {
          status: response.status,
          code: isErrorFormat ? (body.code ?? null) : null,
          details: isErrorFormat ? (body.details ?? null) : null,
          body,
        });
      }
      return body;
    } finally {
      clearTimeout(timer);
      outerSignal?.removeEventListener('abort', forwardAbort);
    }
  }

  /**
   * Envoie une requête et renvoie le corps de la réponse (objet JSON, texte ou null).
   * Rejette avec une HttpError en cas d'échec.
   *
   * @param {string} method
   * @param {string} path
   * @param {object} [options]
   * @param {any} [options.body]       objet (envoyé en JSON), FormData, ou chaîne
   * @param {object} [options.query]   paramètres ajoutés à l'URL
   * @param {object} [options.headers] en-têtes propres à cette requête
   * @param {number} [options.timeout]
   * @param {number} [options.retries] remplace la valeur par défaut (seul moyen de rejouer un POST)
   * @param {AbortSignal} [options.signal] pour annuler la requête
   */
  async function request(method, path, options = {}) {
    method = method.toUpperCase();
    const { body, query, signal } = options;
    const timeoutMs = options.timeout ?? timeout;
    const maxRetries = options.retries ?? (IDEMPOTENT_METHODS.has(method) ? retries : 0);

    const headers = {
      Accept: 'application/json',
      ...(typeof defaultHeaders === 'function' ? defaultHeaders() : defaultHeaders),
      ...options.headers,
    };

    // Un objet simple ou un tableau est envoyé en JSON. Le reste (FormData,
    // Blob, URLSearchParams, chaîne) est envoyé tel quel : fetch sait le faire.
    let payload = body;
    const isJson =
      Array.isArray(body) || (body !== null && typeof body === 'object' && Object.getPrototypeOf(body) === Object.prototype);
    if (isJson) {
      payload = JSON.stringify(body);
      headers['Content-Type'] = 'application/json';
    }

    const url = buildUrl(baseUrl, path, query);
    const init = { method, headers, body: payload, credentials };

    changePending(+1);
    try {
      for (let attempt = 0; ; attempt++) {
        try {
          return await attemptOnce(url, init, timeoutMs, signal);
        } catch (error) {
          if (attempt >= maxRetries || !isRetryable(error) || signal?.aborted) throw error;
          await sleep(retryDelay(attempt + 1));
        }
      }
    } finally {
      changePending(-1); // toujours exécuté, succès ou échec : le compteur ne dérive pas
    }
  }

  return {
    request,
    get: (path, options) => request('GET', path, options),
    post: (path, options) => request('POST', path, options),
    put: (path, options) => request('PUT', path, options),
    patch: (path, options) => request('PATCH', path, options),
    delete: (path, options) => request('DELETE', path, options),
    /** Store { pending, loading } : s'y abonner pour afficher un état de chargement. */
    status,
  };
}
