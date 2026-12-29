/** Salon : parties publiques ouvertes, filtres, accès par code. */
import { announce, Component, createPoller, h } from '../framework.js';
import { aller } from '../navigation.js';
import { api, enLigne, notifier, session } from '../services.js';
import { CONTENUS, messageErreur, MODES } from '../textes.js';
import { bandeauReconnexion, bouton, champ, etiquettes, icone, liste } from '../composants/elements.js';

const INTERVALLE = 3000; // ADR-0001 : 3 secondes dans le salon

export class PageSalon extends Component {
  constructor(props) {
    super(props);
    // rooms : null = pas encore reçues (à ne pas confondre avec [] = aucune partie).
    this.state = { rooms: null, coupure: false, mode: '', contenu: '', placesLibres: '1', code: '', erreurCode: null, envoi: null };
  }

  onMount() {
    this.subscribe(session);
    this.actualiser();
  }

  onUnmount() {
    this.poller.stop(); // sinon les requêtes continueraient sur les autres pages
    enLigne.setState({ total: null });
  }

  /**
   * (Re)lance l'interrogation avec les filtres actuels.
   * Un poller neuf à chaque changement de filtre : l'ancien est arrêté, donc une réponse en
   * retard, calculée avec les anciens filtres, est ignorée.
   */
  actualiser() {
    this.poller?.stop();
    const { mode, contenu, placesLibres } = this.state;
    let numero = 0;
    this.poller = createPoller({
      interval: INTERVALLE,
      // Cette route n'a pas de numéro de version : on en fabrique un, toujours nouveau.
      request: async () => ({
        version: ++numero,
        data: await api.listerRooms({ mode: mode || null, contenu: contenu || null, placesLibres }),
      }),
      onData: ({ items, joueursEnLigne }) => {
        this.setState({ rooms: items });
        enLigne.setState({ total: joueursEnLigne });
      },
      onStatus: (statut) => {
        if (statut === 'connected' || statut === 'reconnecting') this.setState({ coupure: statut === 'reconnecting' });
      },
    });
    this.poller.start();
  }

  filtrer(nom, valeur) {
    this.setState({ [nom]: valeur }); // this.state est à jour tout de suite, seul le rendu attend
    this.actualiser();
  }

  /** envoi = ce qui est en cours : l'id de la partie, ou 'code'. */
  async rejoindre(envoi, requete) {
    if (this.state.envoi !== null) return;
    this.setState({ envoi, erreurCode: null });
    try {
      const room = await requete();
      aller(`/salle/${room.id}`);
    } catch (erreur) {
      if (erreur.code === 'ALREADY_IN_ROOM') session.entrerDansSalle(erreur.details.roomId);
      // L'erreur de code s'affiche sous son champ, les autres en notification.
      const surLeCode = envoi === 'code' && ['INVALID_CODE', 'VALIDATION_FAILED'].includes(erreur.code);
      const texteCode = 'Aucune partie ouverte avec ce code.';
      this.setState({ envoi: null, erreurCode: surLeCode ? texteCode : null });
      if (surLeCode) announce(texteCode);
      else notifier(messageErreur(erreur), 'danger');
    }
  }

  envoyerCode = (event) => {
    event.preventDefault();
    this.rejoindre('code', () => api.rejoindreParCode(this.state.code.trim()));
  };

  render() {
    const { coupure } = this.state;
    return h('div', { className: 'l-container j-page' },
      bandeauReconnexion(coupure),
      h('div', null, session.salleId !== null && this.rappelSalle()),
      h('div', { className: 'j-colonnes j-colonnes--salon' },
        this.partiesOuvertes(),
        h('div', { className: 'j-colonnes__cote l-stack l-stack--6' },
          h('a', { href: '/creer', 'data-link': true, className: 'c-button c-button--lg c-button--block' },
            icone('plus'), 'Créer une partie'),
          this.formulaireCode(),
          h('section', { className: 'c-panel j-aide' },
            h('div', { className: 'c-panel__body l-stack l-stack--2' },
              h('h2', { className: 'c-panel__title' }, 'Comment jouer ?'),
              h('p', null, 'Une question à trous, sept cartes en main : pose la réponse la plus drôle. Il faut 3 joueurs pour lancer.'))))),
    );
  }

  /** L'API n'autorise qu'une salle à la fois : on rappelle au joueur celle où il est encore. */
  rappelSalle() {
    return h('div', { className: 'j-bandeau j-bandeau--action' },
      h('p', null, 'Tu es toujours dans une salle.'),
      h('a', { href: `/salle/${session.salleId}`, 'data-link': true, className: 'c-button c-button--sm' }, 'Y retourner'));
  }

  partiesOuvertes() {
    const { mode, contenu, placesLibres } = this.state;
    const tous = (textes) => [['', 'Tous'], ...Object.entries(textes)];
    return h('section', { className: 'c-panel', 'aria-labelledby': 'titre-parties' },
      h('div', { className: 'c-panel__body l-stack' },
        h('h1', { id: 'titre-parties' }, 'Parties ouvertes'),
        h('div', { className: 'j-filtres j-filtres--serres' },
          liste({ id: 'filtre-mode', label: 'Mode de jeu', options: tous(MODES), valeur: mode, onChange: (v) => this.filtrer('mode', v) }),
          liste({ id: 'filtre-contenu', label: 'Contenu', options: tous(CONTENUS), valeur: contenu, onChange: (v) => this.filtrer('contenu', v) }),
          liste({
            id: 'filtre-places',
            label: 'Places libres',
            options: [['1', '1 ou +'], ...[2, 3, 4, 5, 6, 7].map((n) => [String(n), n === 7 ? '7' : `${n} ou +`])],
            valeur: placesLibres,
            onChange: (v) => this.filtrer('placesLibres', v),
          })),
        this.listeParties()));
  }

  listeParties() {
    const { rooms, envoi, mode, contenu, placesLibres } = this.state;
    if (rooms === null) return h('p', { role: 'status' }, 'Chargement des parties…');
    if (rooms.length === 0) {
      const filtre = mode || contenu || placesLibres !== '1';
      return h('p', { className: 'j-vide' }, filtre ? 'Aucune partie avec ces filtres.' : 'Aucune partie ouverte pour l’instant. Crée la première !');
    }
    return h('ul', { className: 'j-parties' }, rooms.map((room) =>
      h('li', { className: 'j-partie' },
        h('div', { className: 'j-partie__infos' }, h('h2', { className: 'j-partie__nom' }, room.nom), etiquettes(room)),
        h('span', { className: 'j-partie__places' }, icone('joueurs'),
          h('span', { className: 'u-visually-hidden' }, 'Joueurs : '), `${room.joueurs} / ${room.maxJoueurs}`),
        bouton({
          // Le nom complète le libellé : « Rejoindre » dix fois de suite ne dit rien à l'oreille.
          texte: ['Rejoindre', h('span', { className: 'u-visually-hidden' }, ` ${room.nom}`)],
          variante: 'j-button--chocolat',
          occupe: envoi === room.id,
          inactif: envoi !== null,
          onClick: () => this.rejoindre(room.id, () => api.rejoindreRoom(room.id)),
        }))));
  }

  formulaireCode() {
    const { code, erreurCode, envoi } = this.state;
    return h('section', { className: 'c-panel', 'aria-labelledby': 'titre-code' },
      h('form', { className: 'c-panel__body l-stack', onSubmit: this.envoyerCode },
        h('h2', { className: 'c-panel__title', id: 'titre-code' }, 'Rejoindre avec un code'),
        champ({
          id: 'code',
          label: 'Code d’invitation',
          aide: '6 lettres ou chiffres, donnés par l’hôte.',
          erreur: erreurCode,
          value: code,
          onInput: (e) => this.setState({ code: e.target.value.toUpperCase(), erreurCode: null }),
          placeholder: 'K7P2QX',
          required: true,
          pattern: '[A-Za-z0-9]{6}',
          title: '6 lettres ou chiffres',
          maxlength: 6,
          autocomplete: 'off',
          spellcheck: 'false',
        }),
        bouton({
          texte: 'Rejoindre',
          icone: 'cle',
          type: 'submit',
          variante: 'j-button--chocolat c-button--block',
          occupe: envoi === 'code',
          inactif: envoi !== null,
        })));
  }
}
