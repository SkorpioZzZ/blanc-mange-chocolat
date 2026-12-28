/**
 * Écran de jeu (SKO-33), affiché par PageSalle quand la partie est en cours.
 * Étape 1 : phase de pose (carte noire, chrono, main de cartes, envoi de la proposition).
 *
 * Toutes les données de la partie viennent du poller de PageSalle (props) : c'est le serveur
 * qui décide. Ici on ne garde que ce qui est propre au joueur : sa main et les cartes choisies.
 */
import { Component, h } from '../framework.js';
import { api, notifier, session } from '../services.js';
import { messageErreur } from '../textes.js';
import { bouton } from './elements.js';

export class EcranPartie extends Component {
  constructor(props) {
    super(props);
    this.state = { main: [], choix: [], envoi: false };
    this.mancheChargee = null; // id de la manche dont on a déjà demandé la main
  }

  onMount() {
    // Redessine le chrono chaque seconde. Le temps restant est calculé avec l'heure du
    // serveur (props.decalage), donc tous les joueurs voient le même chiffre.
    const minuteur = setInterval(() => this.update(), 1000);
    this.addCleanup(() => clearInterval(minuteur));
    this.chargerMain();
  }

  onUpdate() {
    this.chargerMain();
  }

  /** Demande la main une seule fois par manche, au début de la phase de pose. */
  async chargerMain() {
    const { room, round } = this.props;
    if (!round || round.statut !== 'pose' || this.mancheChargee === round.id) return;
    this.mancheChargee = round.id;
    try {
      const { cartes } = await api.main(room.id);
      this.setState({ main: cartes, choix: [] });
    } catch (erreur) {
      this.mancheChargee = null; // on réessaiera au prochain rafraîchissement
      notifier(messageErreur(erreur), 'danger');
    }
  }

  secondesRestantes() {
    const fin = Date.parse(this.props.round.phaseEndsAt);
    const maintenant = Date.now() + this.props.decalage;
    return Math.max(0, Math.ceil((fin - maintenant) / 1000));
  }

  /** Clic sur une carte : la sélectionne (dans l'ordre des trous) ou la retire. */
  choisir(carte) {
    const { choix } = this.state;
    const nbTrous = this.props.round.carteNoire.nbTrous;
    if (choix.includes(carte.id)) {
      this.setState({ choix: choix.filter((id) => id !== carte.id) });
    } else if (choix.length < nbTrous) {
      this.setState({ choix: [...choix, carte.id] });
    }
  }

  poser = async () => {
    const { room, round, rafraichir } = this.props;
    if (this.state.envoi) return;
    this.setState({ envoi: true });
    try {
      await api.poser(room.id, round.id, this.state.choix);
      notifier('Proposition envoyée !', 'success');
    } catch (erreur) {
      notifier(messageErreur(erreur), 'danger');
    } finally {
      this.setState({ envoi: false });
      rafraichir(); // l'état affiché vient toujours du serveur
    }
  };

  render() {
    const { round } = this.props;
    if (!round) return h('p', { role: 'status' }, 'Préparation de la manche…');

    const moi = session.joueur?.id;
    const estJuge = round.modeEffectif === 'juge' && round.jugeId === moi;
    const doitPoser = round.poseurs.includes(moi);
    const aPose = round.aPose.includes(moi);

    return h('div', { className: 'l-stack j-jeu' },
      h('div', { className: 'j-titre' },
        h('h1', null, `Manche ${round.numero}`),
        // aria-live off : un lecteur d'écran qui annonce chaque seconde rendrait le jeu injouable.
        h('p', { className: 'c-badge j-chrono', role: 'timer', 'aria-live': 'off' }, `${this.secondesRestantes()} s`)),
      h('section', { className: 'j-carte j-carte--noire', 'aria-label': 'Carte noire' },
        h('p', null, round.carteNoire.texte)),
      round.statut === 'pose'
        ? this.pose({ estJuge, doitPoser, aPose })
        : h('p', { role: 'status' }, 'Vote en cours… (étape 2)'));
  }

  pose({ estJuge, doitPoser, aPose }) {
    const { round } = this.props;
    const { main, choix, envoi } = this.state;
    const avancement = `${round.aPose.length} sur ${round.poseurs.length}`;

    if (estJuge) return h('p', { role: 'status' }, `Tu es le juge : attends les propositions (${avancement}).`);
    if (!doitPoser) return h('p', { role: 'status' }, 'Tu ne joues pas cette manche de départage.');
    if (aPose) return h('p', { role: 'status' }, `Proposition envoyée. On attend les autres (${avancement}).`);

    const nbTrous = round.carteNoire.nbTrous;
    return h('section', { className: 'l-stack', 'aria-labelledby': 'titre-main' },
      h('h2', { id: 'titre-main' }, nbTrous > 1 ? `Choisis ${nbTrous} cartes, dans l’ordre` : 'Choisis ta carte'),
      h('ul', { className: 'j-main' }, main.map((carte) => {
        const rang = choix.indexOf(carte.id);
        return h('li', null, h('button', {
          type: 'button',
          className: `j-carte j-carte--blanche${rang >= 0 ? ' j-carte--choisie' : ''}`,
          'aria-pressed': rang >= 0 ? 'true' : 'false',
          onClick: () => this.choisir(carte),
        }, h('span', { className: 'j-carte__rang' }, rang >= 0 && nbTrous > 1 ? String(rang + 1) : ''), carte.texte));
      })),
      bouton({
        texte: 'Poser ma proposition',
        variante: 'c-button--lg c-button--block',
        occupe: envoi,
        inactif: choix.length !== nbTrous || envoi,
        onClick: this.poser,
      }));
  }
}
