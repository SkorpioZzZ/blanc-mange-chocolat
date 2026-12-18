/**
 * security.js — protections contre l'injection de code (XSS).
 *
 * Principe du framework : le DOM virtuel ne passe JAMAIS par innerHTML.
 * Le texte est inséré avec document.createTextNode() et les attributs avec
 * setAttribute() : le navigateur les traite comme des données, jamais comme
 * du HTML. Ce fichier couvre les deux trous qui restent :
 *   1. les URL dangereuses (href="javascript:..."), que setAttribute accepte ;
 *   2. les rares cas où du HTML doit être construit à la main (escapeHtml).
 */

// Caractères qui ont un sens en HTML, et leur entité de remplacement.
const HTML_ENTITIES = {
  '&': '&amp;',
  '<': '&lt;',
  '>': '&gt;',
  '"': '&quot;',
  "'": '&#39;',
};

/**
 * Échappe une valeur pour l'insérer dans du HTML écrit à la main.
 * À n'utiliser qu'en dehors du DOM virtuel, qui n'en a pas besoin.
 *
 * @param {unknown} value
 * @returns {string}
 */
export function escapeHtml(value) {
  return String(value).replace(/[&<>"']/g, (char) => HTML_ENTITIES[char]);
}

// Attributs qui contiennent une URL que le navigateur peut « exécuter ».
export const URL_ATTRIBUTES = new Set(['href', 'src', 'action', 'formaction', 'xlink:href']);

/**
 * Indique si une URL peut être placée dans un attribut href/src.
 * Refuse les schémas qui exécutent du code : javascript:, vbscript:, data:.
 * Les URL relatives ("/profil", "#ancre", "?q=1") sont acceptées.
 *
 * @param {unknown} url
 * @returns {boolean}
 */
export function isSafeUrl(url) {
  // On retire les espaces et caractères de contrôle : le navigateur les
  // ignore, donc " java\tscript:" serait quand même exécuté.
  const normalized = String(url).replace(/[\u0000-\u0020]/g, '').toLowerCase();
  return !/^(javascript|vbscript|data):/.test(normalized);
}
