/**
 * a11y.js — accessibilité intégrée au framework.
 *
 * 1. announce() : région ARIA live. Un lecteur d'écran ne « voit » pas un
 *    changement visuel (message d'erreur, « Reconnexion… », fin d'un délai).
 *    Une région aria-live lui fait lire le texte qu'on y place, sans déplacer
 *    le focus. Le framework crée cette région une seule fois et la réutilise.
 *
 * 2. focusElement() : après un changement de page sans rechargement, le
 *    focus reste sur le lien cliqué, qui n'existe parfois plus. Un utilisateur
 *    au clavier ou au lecteur d'écran est alors perdu. On place donc le focus
 *    sur le titre de la nouvelle page.
 */

// Masque visuellement un élément tout en le laissant lisible par les lecteurs d'écran.
// (display:none ou visibility:hidden le rendraient muet.)
const VISUALLY_HIDDEN =
  'position:absolute;width:1px;height:1px;margin:-1px;padding:0;' +
  'overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;';

const regions = {};

/** Renvoie (et crée au besoin) la région live d'un niveau donné. */
function getRegion(politeness, doc) {
  if (regions[politeness]?.isConnected) return regions[politeness];

  const region = doc.createElement('div');
  region.setAttribute('aria-live', politeness);
  region.setAttribute('aria-atomic', 'true');
  region.setAttribute('role', politeness === 'assertive' ? 'alert' : 'status');
  region.setAttribute('style', VISUALLY_HIDDEN);
  region.dataset.liveRegion = politeness;
  doc.body.appendChild(region);
  regions[politeness] = region;
  return region;
}

/**
 * Fait lire un message par les lecteurs d'écran.
 *
 * 'polite' (par défaut) attend que le lecteur ait fini sa phrase ;
 * 'assertive' l'interrompt : à réserver aux erreurs et urgences.
 * Attention aux rafales : annoncer un délai chaque seconde rend l'outil
 * inutilisable. C'est à l'appelant de limiter (ex. seulement à 30, 10, 5 s).
 *
 * @param {string} message
 * @param {{politeness?: 'polite'|'assertive', document?: Document}} [options]
 */
export function announce(message, { politeness = 'polite', document: doc = globalThis.document } = {}) {
  const region = getRegion(politeness, doc);
  // On vide puis on remplit au tour suivant : sans cela, un message identique
  // au précédent ne serait pas relu (le contenu n'aurait pas « changé »).
  region.textContent = '';
  setTimeout(() => {
    region.textContent = message;
  }, 50);
}

/**
 * Donne le focus à un élément, même s'il n'est pas focalisable par nature
 * (un titre h1, par exemple). tabindex="-1" le rend focalisable par script
 * sans l'ajouter à la navigation au clavier (touche Tab).
 *
 * @param {Element|null} element
 * @returns {boolean} vrai si le focus a pu être placé
 */
export function focusElement(element) {
  if (!element) return false;
  if (!element.hasAttribute('tabindex') && element.tabIndex < 0) {
    element.setAttribute('tabindex', '-1');
  }
  element.focus();
  return true;
}
