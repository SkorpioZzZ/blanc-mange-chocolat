/**
 * Textes affichés, calculés à partir des données de l'API.
 * Fonctions pures (pas de DOM, pas de réseau) : faciles à tester, voir tests/textes.test.js.
 */

/** Minimum pour lancer. Sert SEULEMENT à l'affichage : c'est le serveur qui décide (LobbyService). */
export const MIN_JOUEURS = 3;

export const MODES = { juge: 'Juge', collectif: 'Collectif' };
export const CONTENUS = { classique: 'Classique', hard: 'Hard 18+' };

/** pluriel(1, 'manche') → « 1 manche » ; pluriel(8, 'manche') → « 8 manches ». */
export const pluriel = (n, mot) => `${n} ${mot}${n > 1 ? 's' : ''}`;

/** { finType: 'manches', finValeur: 8 } → « 8 manches ». */
export const texteFin = ({ finType, finValeur }) => pluriel(finValeur, finType === 'points' ? 'point' : 'manche');

/** ordinal(1) → « 1er » ; ordinal(2) → « 2e ». */
export const ordinal = (n) => (n === 1 ? '1er' : `${n}e`);

/** Lignes par page de l'historique et du classement : même valeur que ClassementController::PAR_PAGE (API). */
export const PAR_PAGE = 20;

/** nombrePages(41) → 3. Au moins 1 : une liste vide a quand même une page. */
export const nombrePages = (total) => Math.max(1, Math.ceil(total / PAR_PAGE));

const FORMAT_DATE = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });

/** « 2026-12-27T20:15:00Z » (heure UTC de l'API) → « 27 déc. 2026 », dans le fuseau du joueur. */
export const dateCourte = (iso) => FORMAT_DATE.format(new Date(iso));

/** ['Lina', 'Noah', 'Enzo'] → « Lina, Noah et Enzo ». */
function enumerer(noms) {
  return noms.length < 2 ? noms.join('') : `${noms.slice(0, -1).join(', ')} et ${noms.at(-1)}`;
}

/** Phrase sous le bouton « Lancer la partie » : dit au joueur ce qu'on attend. */
export function phraseAttente({ participants, hoteId }, joueurId) {
  const manquants = MIN_JOUEURS - participants.length;
  if (manquants > 0) {
    return `Encore ${pluriel(manquants, 'joueur')} à attendre : il faut être ${MIN_JOUEURS} pour lancer.`;
  }

  const pasPrets = participants.filter((p) => !p.pret).map((p) => p.joueur.pseudo);
  if (pasPrets.length > 0) {
    const verbe = pasPrets.length > 1 ? 'ne sont pas prêts' : 'n’est pas prêt';
    return `Encore ${pluriel(pasPrets.length, 'joueur')} à attendre : ${enumerer(pasPrets)} ${verbe}.`;
  }

  if (joueurId === hoteId) return 'Tout le monde est prêt, tu peux lancer !';
  const hote = participants.find((p) => p.joueur.id === hoteId);
  return `Tout le monde est prêt. ${hote?.joueur.pseudo ?? 'L’hôte'} va lancer la partie.`;
}

// Codes d'erreur de l'API (champ « code ») → phrase pour le joueur.
// Un code absent d'ici affiche le message de l'API, déjà en français.
const MESSAGES = {
  ALREADY_IN_ROOM: 'Tu es déjà dans une salle : quitte-la d’abord.',
  INVALID_CODE: 'Aucune partie ouverte avec ce code.',
  INVALID_CREDENTIALS: 'Pseudo ou mot de passe incorrect.',
  IDENTIFIER_TAKEN: 'Ce pseudo est déjà pris.',
  NOT_MEMBER: 'Tu ne fais pas partie de cette salle.',
  PRIVATE_ROOM: 'Cette partie est privée : il faut son code.',
  ROOM_FULL: 'Trop tard, cette partie est complète.',
  ROOM_STARTED: 'Cette partie a déjà commencé.',
  VALIDATION_FAILED: 'Vérifie les champs signalés.',
};

/** Phrase à afficher pour une HttpError du framework. */
export function messageErreur(erreur) {
  if (erreur.kind === 'network') return 'Le serveur est injoignable. Vérifie ta connexion.';
  if (erreur.kind === 'timeout') return 'Le serveur met trop de temps à répondre. Réessaie.';
  if (erreur.kind !== 'http') return 'Une erreur est survenue. Réessaie.';
  if (erreur.status === 429) return 'Trop d’essais d’affilée. Attends un peu avant de réessayer.';
  if (erreur.status >= 500) return 'Le serveur a rencontré un problème. Réessaie dans un instant.';
  return MESSAGES[erreur.code] ?? erreur.message;
}

/**
 * Erreurs de validation de l'API : { fields: { nom: ['doit…', …] } } → { nom: 'Doit…' }.
 * On garde la première erreur de chaque champ : une correction à la fois.
 */
export function erreursParChamp(erreur) {
  const champs = Object.entries(erreur.details?.fields ?? {});
  return Object.fromEntries(champs.map(([nom, [texte]]) => [nom, texte.charAt(0).toUpperCase() + texte.slice(1)]));
}
