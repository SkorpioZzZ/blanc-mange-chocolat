/**
 * aller('/salon') : changer de page depuis n'importe quel fichier.
 *
 * Pourquoi ne pas importer routeur.js dans les pages ? routeur.js importe déjà les pages :
 * les deux fichiers s'attendraient l'un l'autre (import circulaire). Ici, main.js donne le
 * routeur une fois au démarrage, et les pages ne dépendent que de ce petit fichier.
 */
let routeur = null;

export function brancher(unRouteur) {
  routeur = unRouteur;
}

/** remplacer: true → « Précédent » ne reviendra pas sur la page quittée (formulaire déjà envoyé…). */
export function aller(chemin, { remplacer = false } = {}) {
  routeur.navigate(chemin, { replace: remplacer });
}
