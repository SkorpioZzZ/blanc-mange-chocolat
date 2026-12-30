/**
 * Chat de partie (SKO-42) : un bouton en bas de l'écran qui ouvre un petit panneau.
 * Affiché par PageSalle dans la salle d'attente, pendant la partie et sur l'écran de fin.
 *
 * Comment sait-on qu'il y a du nouveau ? Chaque réponse de GET /state contient
 * dernierMessageId (props). On ne demande les messages que si ce numéro a avancé, et
 * seulement si le panneau est ouvert : fermé, il affiche juste « Nouveau », sans requête.
 *
 * Sécurité (XSS) : le texte d'un joueur est passé à h() comme enfant. Le framework en fait un
 * nœud texte : un message « <script>… » s'affiche tel quel et ne s'exécute jamais.
 */
import { announce, Component, h } from '../framework.js';
import { api, session } from '../services.js';
import { erreurChat, heure } from '../textes.js';
import { bouton, champ, icone } from './elements.js';

const LONGUEUR_MAX = 280; // confort d'affichage : c'est le serveur qui vérifie (ChatService)
const PAGE = 100; // l'API renvoie au plus 100 messages par réponse
const DELAI_APRES_ERREUR = 5000;

export class Chat extends Component {
  static props = { roomId: { type: 'number', required: true }, dernierMessageId: { type: 'number', required: true } };

  constructor(props) {
    super(props);
    // lu = numéro du dernier message que le joueur a pu voir.
    this.state = { ouvert: false, messages: null, lu: 0, texte: '', envoi: false, erreur: null, panne: false };

    // Hors de l'état : ces valeurs ne changent rien à l'affichage.
    this.demande = -1; // dernierMessageId déjà demandé au serveur (-1 : rien demandé)
    this.chargement = false; // empêche deux chargements en même temps, donc des messages en double
    this.pasAvant = 0; // après une erreur, heure avant laquelle on ne redemande pas
    this.enBas = true; // le joueur regarde-t-il la fin de la discussion ?
  }

  onUpdate(prevProps, prevState) {
    const { ouvert, messages, lu } = this.state;
    const { dernierMessageId } = this.props;

    if (ouvert && !prevState.ouvert) {
      this.enBas = true;
      this.saisie.focus();
    }
    // On suit la discussion, sauf si le joueur est remonté lire d'anciens messages.
    if (ouvert && this.enBas && (messages !== prevState.messages || !prevState.ouvert)) {
      this.liste.scrollTop = this.liste.scrollHeight;
    }
    // Panneau fermé : dit une seule fois aux lecteurs d'écran que des messages attendent.
    if (!ouvert && dernierMessageId > lu && prevProps.dernierMessageId <= lu) announce('Nouveau message dans le chat');

    this.charger();
  }

  /** Demande les messages jusqu'au numéro donné. Sans effet si le chat est fermé ou déjà à jour. */
  async charger(jusqua = this.props.dernierMessageId) {
    if (!this.state.ouvert || this.chargement || Date.now() < this.pasAvant) return;
    if (jusqua <= this.demande) return;

    this.chargement = true;
    // On retient le numéro DEMANDÉ, pas le dernier reçu : le serveur cache les messages de plus
    // de 30 jours. Comparer avec le dernier reçu ferait alors redemander sans fin.
    this.demande = jusqua;
    try {
      let recus;
      do {
        const connus = this.state.messages;
        // Rien de connu : pas de « after », l'API donne les 100 derniers.
        recus = (await api.messages(this.props.roomId, connus?.at(-1)?.id)).items;
        this.setState({ messages: [...(connus ?? []), ...recus], panne: false });
        // Une page pleine après un « after » : il en reste peut-être d'autres.
        if (connus === null) break;
      } while (recus.length === PAGE);
    } catch {
      this.demande = -1; // le prochain passage du poller réessaiera, après une pause
      this.pasAvant = Date.now() + DELAI_APRES_ERREUR;
      this.setState({ panne: true });
    } finally {
      this.chargement = false;
    }
  }

  basculer = () => {
    // À l'ouverture comme à la fermeture, tout ce qui est arrivé jusqu'ici compte comme lu.
    this.setState({ ouvert: !this.state.ouvert, lu: this.props.dernierMessageId });
  };

  /** Échap ferme le panneau et rend le focus au bouton, sinon il se perdrait dans la page. */
  auClavier = (event) => {
    if (event.key !== 'Escape') return;
    this.basculer();
    this.declencheur.focus();
  };

  defiler = () => {
    const { scrollHeight, scrollTop, clientHeight } = this.liste;
    this.enBas = scrollHeight - scrollTop - clientHeight < 40;
  };

  ecrire = (event) => this.setState({ texte: event.target.value });

  envoyer = async (event) => {
    event.preventDefault(); // sinon le navigateur recharge la page
    const { texte, envoi } = this.state;
    if (envoi || texte.trim() === '') return;

    this.setState({ envoi: true, erreur: null });
    try {
      const message = await api.envoyerMessage(this.props.roomId, texte);
      this.enBas = true;
      this.setState({ texte: '' });
      // On n'ajoute pas soi-même le message à la liste : un autre joueur a pu écrire juste
      // avant. On redemande la suite, pour garder l'ordre du serveur.
      this.charger(message.id);
    } catch (erreur) {
      this.setState({ erreur: erreurChat(erreur) }); // le texte reste dans le champ
    } finally {
      this.setState({ envoi: false });
    }
  };

  render() {
    const { ouvert, lu } = this.state;
    const nouveau = !ouvert && this.props.dernierMessageId > lu;
    // Le bouton est écrit avant le panneau (ordre du clavier) ; le CSS le dessine en dessous.
    return h('div', { className: 'j-chat' },
      h('button', {
        type: 'button',
        className: 'c-button j-button--chocolat j-chat__bouton',
        'aria-expanded': ouvert ? 'true' : 'false',
        ref: (element) => { this.declencheur = element; },
        onClick: this.basculer,
      }, icone('bulle'), h('span', null, ouvert ? 'Fermer le chat' : 'Chat'),
      nouveau && h('span', { className: 'c-badge j-chat__nouveau' }, 'Nouveau')),
      ouvert && this.panneau());
  }

  panneau() {
    const { messages, texte, envoi, erreur, panne } = this.state;
    return h('section', { className: 'c-panel j-chat__panneau', 'aria-labelledby': 'titre-chat', onKeydown: this.auClavier },
      h('h2', { id: 'titre-chat', className: 'c-panel__title' }, 'Chat'),
      // role="log" : le lecteur d'écran lit les messages ajoutés, sans relire toute la liste.
      // tabindex="0" : on peut faire défiler la discussion au clavier.
      h('div', {
        className: 'j-chat__liste',
        role: 'log',
        'aria-label': 'Messages',
        tabindex: '0',
        ref: (element) => { this.liste = element; },
        onScroll: this.defiler,
      }, this.contenu(messages, panne)),
      h('form', { className: 'j-chat__envoi', onSubmit: this.envoyer },
        champ({
          id: 'chat-texte',
          label: 'Ton message',
          erreur,
          value: texte,
          maxlength: LONGUEUR_MAX,
          autocomplete: 'off',
          onInput: this.ecrire,
          ref: (element) => { this.saisie = element; },
        }),
        bouton({ texte: 'Envoyer', type: 'submit', variante: 'c-button--sm', occupe: envoi, inactif: texte.trim() === '' })));
  }

  contenu(messages, panne) {
    if (messages === null) return h('p', null, panne ? 'Messages indisponibles. Nouvel essai…' : 'Chargement…');
    if (messages.length === 0) return h('p', null, 'Aucun message. Lance la discussion !');
    return h('ol', { className: 'j-chat__messages' }, messages.map((m) =>
      h('li', { className: `j-message${m.auteur.id === session.joueur?.id ? ' j-message--moi' : ''}` },
        h('p', { className: 'j-message__entete' },
          h('strong', null, m.auteur.id === session.joueur?.id ? 'Toi' : m.auteur.pseudo),
          ' ', h('time', { datetime: m.creeAt }, heure(m.creeAt))),
        h('p', { className: 'j-message__texte' }, m.texte))));
  }
}
