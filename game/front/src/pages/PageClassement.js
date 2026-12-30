/** Classement général (SKO-45) : tous les joueurs, par victoires puis par points. */
import { Component, h } from '../framework.js';
import { api, session } from '../services.js';
import { avatar } from '../composants/elements.js';
import { ListePaginee } from '../composants/ListePaginee.js';

// Pas d'état ici : la page courante, le chargement et les erreurs sont dans ListePaginee.
export class PageClassement extends Component {
  render() {
    return h('div', { className: 'l-container j-page j-page--etroite' },
      h('section', { className: 'c-panel', 'aria-labelledby': 'titre-classement-general' },
        h('div', { className: 'c-panel__body l-stack' },
          h('h1', { id: 'titre-classement-general' }, 'Classement général'),
          h('p', null, 'D’abord les victoires, puis les points. Seules les parties terminées comptent.'),
          h(ListePaginee, {
            nom: 'classement général',
            charger: api.classement,
            vide: 'Aucune partie terminée pour l’instant. À toi de jouer !',
            afficher: tableau,
          }))));
  }
}

/** Un vrai <table> : le lecteur d'écran annonce la colonne avec chaque nombre. */
function tableau(lignes) {
  const moi = session.joueur?.id;
  const nombre = (valeur) => h('td', { className: 'j-tableau__nombre' }, String(valeur));
  return h('table', { className: 'j-tableau', 'aria-labelledby': 'titre-classement-general' },
    h('thead', null, h('tr', null,
      h('th', { scope: 'col' }, 'Rang'),
      h('th', { scope: 'col' }, 'Joueur'),
      ['Victoires', 'Parties', 'Points'].map((nom) => h('th', { scope: 'col', className: 'j-tableau__nombre' }, nom)))),
    // Les rangs viennent de l'API : à égalité parfaite, deux joueurs ont le même (1, 2, 2, 4).
    h('tbody', null, lignes.map(({ rang, joueur, victoires, parties, points }) =>
      h('tr', { className: joueur.id === moi ? 'j-tableau__moi' : null },
        h('td', null, String(rang)),
        h('th', { scope: 'row' }, h('span', { className: 'j-tableau__joueur' },
          avatar(joueur, 'c-avatar--sm'),
          h('span', null, joueur.pseudo, joueur.id === moi && ' (toi)'))),
        nombre(victoires), nombre(parties), nombre(points)))));
}
