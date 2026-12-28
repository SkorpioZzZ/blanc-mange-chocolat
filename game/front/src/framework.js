/**
 * Seul fichier du jeu qui connaît l'emplacement du framework JS.
 *
 * Pourquoi un chemin relatif ? Il fonctionne aux deux endroits :
 *   - avec Node (tests), il remonte jusqu'à la racine du dépôt ;
 *   - dans le navigateur, « .. » ne peut pas remonter au-dessus de la racine du
 *     site : l'adresse devient /frameworks/js/src/index.js, servie par nginx.
 */
export * from '../../../frameworks/js/src/index.js';
