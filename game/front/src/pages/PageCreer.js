/** Création d'une partie : les champs sont ceux du schéma RoomCreate (docs/openapi.yaml). */
import { Component, h } from '../framework.js';
import { aller } from '../navigation.js';
import { api, notifier, session } from '../services.js';
import { erreursParChamp, messageErreur } from '../textes.js';
import { bouton, champ, liste } from '../composants/elements.js';

const CHOIX = {
  visibilite: {
    legende: 'Qui peut rejoindre ?',
    options: [
      ['publique', 'Publique', 'Visible par tous dans le salon'],
      ['privee', 'Privée', 'Seulement avec le code ou le lien'],
    ],
  },
  mode: {
    legende: 'Mode de jeu',
    options: [['juge', 'Juge', 'Un joueur choisit, à tour de rôle'], ['collectif', 'Collectif', 'Tout le monde vote']],
  },
  contenu: {
    legende: 'Contenu',
    options: [
      ['classique', 'Classique', 'L’humour du jeu de base'],
      ['hard', 'Hard 18+', 'Humour noir, avec un avertissement à accepter'],
    ],
  },
};

export class PageCreer extends Component {
  constructor(props) {
    super(props);
    this.state = {
      nom: '',
      visibilite: 'publique',
      mode: 'juge',
      contenu: 'classique',
      avertissement: false,
      finType: 'manches',
      finValeur: '8',
      maxJoueurs: '6',
      erreurs: {},
      envoi: false,
    };
  }

  creer = async (event) => {
    event.preventDefault();
    if (this.state.envoi) return;
    const { nom, visibilite, mode, contenu, avertissement, finType, finValeur, maxJoueurs } = this.state;
    this.setState({ envoi: true, erreurs: {} });
    try {
      const room = await api.creerRoom({
        nom: nom.trim(),
        visibilite,
        mode,
        contenu,
        finType,
        // Un champ de formulaire contient toujours du TEXTE ; l'API attend des nombres.
        finValeur: Number(finValeur),
        maxJoueurs: Number(maxJoueurs),
        avertissementHardAccepte: contenu === 'hard' && avertissement,
      });
      aller(`/salle/${room.id}`, { remplacer: true }); // « Précédent » ne rouvre pas ce formulaire
    } catch (erreur) {
      if (erreur.code === 'ALREADY_IN_ROOM') {
        // Le salon affiche le bouton pour retourner dans cette salle.
        session.entrerDansSalle(erreur.details.roomId);
        aller('/salon', { remplacer: true });
      }
      this.setState({ envoi: false, erreurs: erreursParChamp(erreur) });
      notifier(messageErreur(erreur), 'danger');
    }
  };

  /** Groupe de boutons radio natifs : le clavier (flèches, espace) fonctionne sans rien coder. */
  groupe(nom) {
    const { legende, options } = CHOIX[nom];
    return h('fieldset', { className: 'c-choice-group' },
      h('legend', { className: 'c-choice-group__legend' }, legende),
      h('div', { className: 'j-choix' }, options.map(([valeur, titre, detail]) =>
        h('label', { className: 'j-choix__carte' },
          h('input', {
            type: 'radio',
            className: 'j-choix__radio',
            name: nom,
            value: valeur,
            checked: this.state[nom] === valeur,
            onChange: () => this.setState({ [nom]: valeur }),
          }),
          h('span', null, h('strong', null, titre), h('small', null, detail))))));
  }

  render() {
    const { nom, contenu, avertissement, finType, finValeur, maxJoueurs, erreurs, envoi } = this.state;
    return h('div', { className: 'l-container j-page j-page--etroite' },
      h('section', { className: 'c-panel', 'aria-labelledby': 'titre-creer' },
        h('form', { className: 'c-panel__body l-stack l-stack--6', onSubmit: this.creer },
          h('h1', { id: 'titre-creer' }, 'Créer une partie'),
          champ({
            id: 'nom',
            label: 'Nom de la partie',
            aide: '3 à 40 caractères',
            erreur: erreurs.nom,
            value: nom,
            onInput: (e) => this.setState({ nom: e.target.value }),
            required: true,
            minlength: 3,
            maxlength: 40,
            autocomplete: 'off',
          }),
          this.groupe('visibilite'),
          this.groupe('mode'),
          this.groupe('contenu'),
          // La <div> garde la place : sans elle, afficher l'avertissement décalerait les champs suivants.
          h('div', null, contenu === 'hard' && h('div', { className: 'j-avertissement' },
            h('strong', null, 'Humour noir, réservé aux adultes'),
            h('label', { className: 'c-choice' },
              h('input', {
                type: 'checkbox',
                className: 'c-choice__input',
                checked: avertissement,
                required: true,
                onChange: (e) => this.setState({ avertissement: e.target.checked }),
              }),
              h('span', null, 'Tous les joueurs ont 18 ans ou plus et acceptent ce contenu.')))),
          h('div', { className: 'j-filtres' },
            liste({
              id: 'fin-type',
              label: 'Fin de la partie',
              options: [['manches', 'Manches'], ['points', 'Points']],
              valeur: finType,
              onChange: (v) => this.setState({ finType: v }),
            }),
            champ({
              id: 'fin-valeur',
              label: 'Combien ?',
              aide: 'De 1 à 50',
              erreur: erreurs.finValeur,
              type: 'number',
              min: 1,
              max: 50,
              required: true,
              value: finValeur,
              onInput: (e) => this.setState({ finValeur: e.target.value }),
            }),
            liste({
              id: 'max-joueurs',
              label: 'Joueurs maximum',
              options: [3, 4, 5, 6, 7, 8].map((n) => [String(n), `${n} joueurs`]),
              valeur: maxJoueurs,
              onChange: (v) => this.setState({ maxJoueurs: v }),
            })),
          h('div', { className: 'l-cluster' },
            bouton({ texte: 'Créer la partie', icone: 'plus', type: 'submit', variante: 'c-button--lg', occupe: envoi }),
            h('a', { href: '/salon', 'data-link': true, className: 'c-button c-button--secondary' }, 'Annuler')))));
  }
}
