/**
 * sync.js — synchronisation générique avec le serveur (voir docs/adr/0001-synchronisation.md).
 *
 * L'ADR retient l'interrogation courte adaptative avec un numéro de version.
 * Ce fichier en fournit les deux briques, sans rien savoir des données
 * échangées ni de l'API appelée :
 *
 *   1. createPoller : interroge le serveur à intervalle réglable, s'arrête
 *      quand l'onglet est masqué (Page Visibility API), réessaie après une
 *      erreur avec des délais croissants (1, 2, 4 puis 8 s) et redemande
 *      l'état complet au retour de la connexion.
 *
 *   2. createServerClock : calcule le décalage entre l'horloge du navigateur
 *      et celle du serveur, pour afficher un compte à rebours fidèle à
 *      l'heure du serveur (l'heure du client n'est jamais une référence).
 *
 * Le poller ne fait pas lui-même la requête HTTP : on lui donne une fonction
 * `request`. On peut ainsi changer de client HTTP, ou passer plus tard aux
 * Server-Sent Events, sans toucher à cette logique.
 */

/**
 * @typedef {object} PollResult
 * @property {number|string} version  version de l'état côté serveur
 * @property {any} data              données à transmettre à onData
 */

/**
 * @param {object} options
 * @param {(version: number|string|null) => Promise<PollResult|null>} options.request
 *        Appelle le serveur avec la dernière version connue (null = état complet demandé).
 *        Renvoie null si rien n'a changé, sinon { version, data }.
 *        Doit rejeter la Promise en cas d'erreur réseau ou HTTP.
 * @param {(data: any, version: number|string) => void} options.onData
 *        Appelé seulement quand la version change.
 * @param {(status: 'connected'|'reconnecting'|'paused'|'stopped', detail?: object) => void} [options.onStatus]
 *        Permet d'afficher « Reconnexion… » et de l'annoncer aux lecteurs d'écran.
 * @param {number} [options.interval]       intervalle normal en ms (modifiable avec setInterval)
 * @param {number[]} [options.retryDelays]  délais successifs après erreur ; le dernier est répété
 * @param {Document} [options.document]     injectable pour les tests
 */
export function createPoller({
  request,
  onData,
  onStatus = () => {},
  interval = 3000,
  retryDelays = [1000, 2000, 4000, 8000],
  document: doc = globalThis.document,
}) {
  let version = null; // dernière version reçue ; null = on veut l'état complet
  let currentInterval = interval;
  let timer = null;
  let running = false;
  let inFlight = false; // empêche deux requêtes simultanées
  let failures = 0;

  const isHidden = () => doc?.visibilityState === 'hidden';

  function schedule(delay) {
    clearTimeout(timer);
    timer = setTimeout(tick, delay);
  }

  async function tick() {
    // refresh() peut arriver alors qu'une requête est déjà programmée : on l'annule.
    // Sinon chaque refresh() ajouterait une boucle, jusqu'à dépasser la limite du serveur (429).
    clearTimeout(timer);
    timer = null;
    if (!running || inFlight) return;
    if (isHidden()) return; // reprise gérée par onVisibilityChange

    inFlight = true;
    try {
      const result = await request(version);
      if (!running) return; // arrêté pendant la requête : on ignore la réponse

      if (result && result.version !== version) {
        version = result.version;
        onData(result.data, version);
      }
      failures = 0;
      onStatus('connected');
      schedule(currentInterval);
    } catch (error) {
      if (!running) return;
      failures++;
      // Après une coupure, on ne se fie plus à la version connue : on
      // redemandera l'état complet (exigence de l'ADR).
      version = null;
      const delay = retryDelays[Math.min(failures - 1, retryDelays.length - 1)];
      onStatus('reconnecting', { attempt: failures, nextTryIn: delay, error });
      schedule(delay);
    } finally {
      inFlight = false;
    }
  }

  function onVisibilityChange() {
    if (!running) return;
    if (isHidden()) {
      clearTimeout(timer);
      timer = null;
      onStatus('paused');
    } else {
      tick(); // retour sur l'onglet : on rafraîchit tout de suite
    }
  }

  return {
    /** Démarre l'interrogation (première requête immédiate). */
    start() {
      if (running) return;
      running = true;
      doc?.addEventListener('visibilitychange', onVisibilityChange);
      tick();
    },

    /** Arrête tout : minuteur et écouteur. À appeler au démontage. */
    stop() {
      running = false;
      clearTimeout(timer);
      timer = null;
      doc?.removeEventListener('visibilitychange', onVisibilityChange);
      onStatus('stopped');
    },

    /** Change la fréquence (fréquence adaptative). Prise en compte au prochain cycle. */
    setInterval(ms) {
      currentInterval = ms;
    },

    /** Force une requête immédiate (ex. juste après une action de l'utilisateur). */
    refresh() {
      if (running) tick();
    },

    /** Dernière version reçue (null si aucune ou après une erreur). */
    get version() {
      return version;
    },
  };
}

/**
 * Horloge alignée sur celle du serveur.
 *
 *   const clock = createServerClock();
 *   clock.update(reponse.serverTime);                  // à chaque réponse du serveur
 *   const ms = clock.remaining(reponse.phaseEndsAt);   // temps restant, en ms
 *
 * @param {() => number} [now] horloge locale en ms (injectable pour les tests)
 */
export function createServerClock(now = () => Date.now()) {
  let offset = 0; // heure serveur - heure locale, en ms

  /** Accepte un horodatage en ms ou une date ISO 8601. */
  const toMs = (time) => (typeof time === 'number' ? time : Date.parse(time));

  return {
    /**
     * Recalcule le décalage à partir de l'heure renvoyée par le serveur.
     * @param {number|string} serverTime
     * @param {number} [latency] durée aller-retour de la requête en ms ; la
     *        moitié est ajoutée, car l'heure a été lue pendant le trajet.
     */
    update(serverTime, latency = 0) {
      const ms = toMs(serverTime);
      if (Number.isNaN(ms)) throw new TypeError(`Heure serveur invalide : ${serverTime}`);
      offset = ms + latency / 2 - now();
    },

    /** Heure actuelle estimée du serveur, en ms. */
    now() {
      return now() + offset;
    },

    /** Millisecondes restantes avant une échéance (jamais négatif). */
    remaining(deadline) {
      return Math.max(0, toMs(deadline) - this.now());
    },

    /** Décalage actuel en ms (utile pour le débogage). */
    get offset() {
      return offset;
    },
  };
}
