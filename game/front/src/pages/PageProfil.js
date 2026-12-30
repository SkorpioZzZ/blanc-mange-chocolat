/** Profil : statistiques, historique des parties (SKO-44), export des données (SKO-51). */
import { Component, h } from '../framework.js';
import { api, notifier, session } from '../services.js';
import { dateCourte, messageErreur, MODES, ordinal, pluriel } from '../textes.js';
import { avatar, bouton } from '../composants/elements.js';
import { ListePaginee } from '../composants/ListePaginee.js';
import { telechargerJson } from '../telecharger.js';

const STATS = [['parties', 'Parties'], ['victoires', 'Victoires'], ['points', 'Points'], ['manchesGagnees', 'Manches gagnées']];

export class PageProfil extends Component {
  constructor(props) {
    super(props);
    this.state = { profil: null, exporte: false }; // exporte : export en cours
  }

  async onMount() {
    try {
      this.setState({ profil: await api.profil() });
    } catch (erreur) {
      notifier(messageErreur(erreur), 'danger'); // les chiffres restent à « – », le reste marche
    }
  }

  chargerParties = async (page) => {
    const reponse = await api.historique(page);
    // Le DOM virtuel réutilise les lignes par position : sans cela, une partie dépliée en
    // page 1 laisserait dépliée celle qui prend sa place en page 2.
    document.querySelectorAll('.j-passee[open]').forEach((partie) => { partie.open = false; });
    return reponse;
  };

  exporter = async () => {
    this.setState({ exporte: true });
    try {
      telechargerJson(await api.exporter(), 'blanc-mange-chocolat-mes-donnees.json');
      notifier('Tes données sont prêtes : regarde dans tes téléchargements.', 'success');
    } catch (erreur) {
      notifier(messageErreur(erreur), 'danger');
    }
    this.setState({ exporte: false });
  };

  render() {
    const { joueur } = session;
    // À la déconnexion, la session se vide juste avant le changement de page.
    if (!joueur) return h('div', null);
    return h('div', { className: 'l-container j-page' },
      h('div', { className: 'j-colonnes' },
        h('div', { className: 'l-stack l-stack--6' },
          h('div', { className: 'j-profil' },
            avatar(joueur, 'c-avatar--lg'),
            h('h1', null, joueur.pseudo),
            joueur.invite && h('span', { className: 'c-badge' }, 'Invité')),
          this.statistiques(),
          this.historique()),
        this.donnees()));
  }

  statistiques() {
    const stats = this.state.profil?.stats;
    // <dl> : liste de couples nom / valeur, lue « Parties, 12 » par un lecteur d'écran.
    return h('dl', { className: 'j-stats' }, STATS.map(([cle, nom]) =>
      h('div', { className: 'j-stats__case' }, h('dt', null, nom), h('dd', null, stats ? String(stats[cle]) : '–'))));
  }

  historique() {
    return h('section', { className: 'c-panel', 'aria-labelledby': 'titre-historique' },
      h('div', { className: 'c-panel__body l-stack' },
        h('h2', { id: 'titre-historique', className: 'c-panel__title' }, 'Mes dernières parties'),
        h(ListePaginee, {
          nom: 'mes parties',
          charger: this.chargerParties,
          vide: 'Aucune partie terminée pour l’instant.',
          afficher: (parties) => h('ul', { className: 'j-historique' },
            parties.map((partie) => h('li', null, lignePartie(partie)))),
        })));
  }

  donnees() {
    const { exporte } = this.state;
    return h('section', { className: 'c-panel j-colonnes__cote', 'aria-labelledby': 'titre-donnees' },
      h('div', { className: 'c-panel__body l-stack' },
        h('h2', { id: 'titre-donnees', className: 'c-panel__title' }, 'Mes données'),
        h('p', { id: 'aide-export' }, 'Tout ce que le jeu sait de toi, dans un fichier JSON : profil, parties, cartes, votes et messages.'),
        bouton({
          texte: exporte ? 'Préparation…' : 'Exporter',
          variante: 'c-button--secondary c-button--block',
          occupe: exporte,
          'aria-describedby': 'aide-export',
          onClick: this.exporter,
        })));
  }
}

/** Une partie. <details> : le navigateur gère seul l'ouverture, au clic comme au clavier. */
function lignePartie({ nom, termineeAt, mode, rang, score, joueurs, classement }) {
  const moi = session.joueur?.id;
  return h('details', { className: 'j-passee' },
    h('summary', { className: 'j-passee__resume' },
      h('span', { className: 'j-passee__infos' },
        h('strong', null, nom),
        h('small', null, `${dateCourte(termineeAt)}, mode ${MODES[mode]}`)),
      h('strong', null, `${ordinal(rang)} sur ${joueurs}`),
      h('span', null, pluriel(score, 'pt'))),
    h('ul', { className: 'j-passee__classement', 'aria-label': 'Classement de la partie' },
      classement.map((ligne) => h('li', null,
        h('span', null, ordinal(ligne.rang)),
        h('span', { className: 'j-passee__pseudo' }, ligne.joueur.pseudo, ligne.joueur.id === moi && ' (toi)'),
        h('span', null, pluriel(ligne.score, 'pt'))))));
}
