/**
 * Fin de partie (SKO-33, étape 3) : podium et classement final.
 * classementFinal vient de GET /state quand la room est « terminee ».
 * Plusieurs joueurs au rang 1 = victoire partagée (règles du jeu).
 */
import { h } from '../framework.js';
import { session } from '../services.js';
import { avatar, icone } from './elements.js';

const MEDAILLES = { 1: 'j-podium__place--or', 2: 'j-podium__place--argent', 3: 'j-podium__place--bronze' };

export function FinPartie({ room, classement, pied }) {
  if (room.statut === 'abandonnee') {
    return h('section', { className: 'c-panel j-page--etroite' },
      h('div', { className: 'c-panel__body l-stack' },
        h('h1', null, 'Partie abandonnée'),
        h('p', { role: 'status' }, 'Il n’y avait plus assez de joueurs pour continuer.'),
        pied));
  }

  const lignes = classement ?? [];
  const gagnants = lignes.filter((l) => l.rang === 1);
  const moi = session.joueur?.id;
  const titre = gagnants.length === 0
    ? 'Partie terminée'
    : gagnants.length > 1
      ? `Égalité ! ${gagnants.map((g) => g.joueur.pseudo).join(' et ')} gagnent`
      : `${gagnants[0].joueur.pseudo} gagne la partie !`;

  return h('section', { className: 'l-stack l-stack--6 j-fin', 'aria-labelledby': 'titre-fin' },
    h('h1', { id: 'titre-fin', role: 'status' }, titre),
    gagnants.some((g) => g.joueur.id === moi) && h('p', { className: 'j-info' }, 'Bravo, c’est toi ! 🍫'),
    h('ol', { className: 'j-podium', 'aria-label': 'Podium' }, lignes.filter((l) => l.rang <= 3).map((l) =>
      h('li', { className: `j-podium__place ${MEDAILLES[l.rang] ?? ''}`.trim() },
        l.rang === 1 && icone('couronne'),
        avatar(l.joueur, 'c-avatar--lg'),
        h('span', { className: 'j-podium__nom' }, l.joueur.pseudo),
        h('span', { className: 'j-podium__rang' }, `${l.rang}${l.rang === 1 ? 'er' : 'e'} · ${l.score} pt${l.score > 1 ? 's' : ''}`)))),
    h('section', { className: 'c-panel', 'aria-labelledby': 'titre-classement' },
      h('div', { className: 'c-panel__body l-stack l-stack--3' },
        h('h2', { id: 'titre-classement', className: 'c-panel__title' }, 'Classement final'),
        h('ol', { className: 'j-scores' }, lignes.map((l) => h('li', { className: 'j-score' },
          h('span', { className: 'j-score__points' }, `${l.rang}.`),
          avatar(l.joueur),
          h('span', { className: 'j-score__nom' }, l.joueur.pseudo, l.joueur.id === moi && ' (toi)'),
          h('span', { className: 'j-score__points' }, `${l.score} pt${l.score > 1 ? 's' : ''}`)))))),
    pied);
}
