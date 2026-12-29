/**
 * Écran de jeu (SKO-33), affiché par PageSalle quand la partie est en cours.
 *   - pose     : carte noire, chrono, main de cartes, envoi de la proposition ;
 *   - vote     : propositions anonymes, le juge (ou tout le monde en Collectif) choisit ;
 *   - resultat : on révèle qui a posé quoi, la gagnante et les points.
 * À côté : le tableau des scores, avec qui a déjà posé ou voté.
 *
 * Toutes les données de la partie viennent du poller de PageSalle (props) : c'est le serveur
 * qui décide. Ici on ne garde que ce qui est propre au joueur : sa main et ses choix en cours.
 */
import { Component, h } from '../framework.js';
import { api, notifier, session } from '../services.js';
import { messageErreur } from '../textes.js';
import { avatar, bouton, icone } from './elements.js';

// Motifs envoyés par l'API (MoteurPartie) : on les traduit pour l'affichage.
const MOTIFS = { victoire: 'victoire', bonus_rapidite: 'bonus de rapidité', pire_carte: 'pire proposition' };
const TYPES = { classique: 'Classique', eclair: 'Éclair', eliminatoire: 'Éliminatoire' };
// En manche Éliminatoire, on vote pour la proposition la plus nulle et son auteur perd 1 point.
const estEliminatoire = (objet) => objet?.type === 'eliminatoire';

/**
 * Phrase complète : les trous « ____ » de la carte noire remplacés par les cartes posées.
 * Dans un seul <p> : sinon chaque morceau deviendrait une ligne à part dans la carte (flex).
 */
export function remplir(texte, cartes) {
  const morceaux = texte.split(/_{2,}/);
  const phrase = morceaux.length === 1
    ? [texte, ' ', h('strong', null, cartes.map((c) => c.texte).join(', '))]
    : morceaux.flatMap((morceau, i) =>
      i < morceaux.length - 1 ? [morceau, h('strong', null, cartes[i]?.texte ?? '____')] : [morceau]);
  return h('p', { className: 'j-proposition__phrase' }, phrase);
}

export class EcranPartie extends Component {
  constructor(props) {
    super(props);
    this.state = { main: [], choix: [], vote: null, envoi: false };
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
      this.setState({ main: cartes, choix: [], vote: null });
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

  pseudo(joueurId) {
    return this.props.room.participants.find((p) => p.joueur.id === joueurId)?.joueur.pseudo ?? 'Joueur parti';
  }

  /** Envoie une action au serveur, puis rafraîchit : l'état affiché vient toujours du serveur. */
  async envoyer(action, message) {
    if (this.state.envoi) return;
    this.setState({ envoi: true });
    try {
      await action();
      notifier(message, 'success');
    } catch (erreur) {
      notifier(messageErreur(erreur), 'danger');
    } finally {
      this.setState({ envoi: false });
      this.props.rafraichir();
    }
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

  poser = () => {
    const { room, round } = this.props;
    this.envoyer(() => api.poser(room.id, round.id, this.state.choix), 'Proposition envoyée !');
  };

  voter = () => {
    const { room, round } = this.props;
    this.envoyer(() => api.voter(room.id, round.id, this.state.vote), 'Vote envoyé !');
  };

  render() {
    const { round, pied } = this.props;
    if (!round) return h('p', { role: 'status' }, 'Préparation de la manche…');

    const titres = { pose: 'Choisissez vos cartes', vote: 'Place au vote', resultat: 'Résultat' };
    return h('div', { className: 'j-colonnes' },
      h('div', { className: 'l-stack j-jeu' },
        h('div', { className: 'j-titre' },
          h('div', null,
            h('h1', null, `Manche ${round.numero}${round.estDepartage ? ' (départage)' : ''}`,
              round.type && h('span', { className: `c-badge j-type j-type--${round.type}` }, TYPES[round.type] ?? round.type)),
            h('p', { className: 'j-phase' }, titres[round.statut] ?? '')),
          // aria-live off : un lecteur d'écran qui annonce chaque seconde rendrait le jeu injouable.
          h('p', { className: 'c-badge j-chrono', role: 'timer', 'aria-live': 'off' },
            icone('horloge'), `${this.secondesRestantes()} s`)),
        h('section', { className: 'j-carte j-carte--noire', 'aria-label': 'Carte noire' },
          h('p', null, round.carteNoire.texte)),
        // Une <div> fixe autour de la phase : le DOM virtuel compare par position.
        h('div', null,
          round.statut === 'pose' && this.pose(),
          round.statut === 'vote' && this.vote(),
          round.statut === 'resultat' && this.resultat())),
      h('div', { className: 'j-colonnes__cote l-stack' }, this.scores(), pied));
  }

  pose() {
    // Si personne n'a posé, le serveur passe directement à la manche suivante, sans phase
    // « resultat » : on l'explique ici, sinon les joueurs changent de manche sans comprendre.
    const annulee = this.props.resultat?.statut === 'annulee'
      && h('p', { role: 'status', className: 'j-info j-annulee' }, 'Manche précédente annulée : personne n’a posé à temps.');
    return h('div', { className: 'l-stack' }, annulee, this.poseJoueur());
  }

  poseJoueur() {
    const { round } = this.props;
    const { main, choix, envoi } = this.state;
    const moi = session.joueur?.id;
    const avancement = `${round.aPose.length} sur ${round.poseurs.length}`;

    if (round.modeEffectif === 'juge' && round.jugeId === moi) {
      return h('p', { role: 'status', className: 'j-info' }, `Tu es le juge : attends les propositions (${avancement}).`);
    }
    if (!round.poseurs.includes(moi)) return h('p', { role: 'status', className: 'j-info' }, 'Tu ne joues pas cette manche de départage.');
    if (round.aPose.includes(moi)) {
      return h('p', { role: 'status', className: 'j-info' }, `Proposition envoyée. On attend les autres (${avancement}).`);
    }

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

  vote() {
    const { round } = this.props;
    const { vote, envoi } = this.state;
    const moi = session.joueur?.id;
    const modeJuge = round.modeEffectif === 'juge';
    const peutVoter = modeJuge ? round.jugeId === moi : true;
    const aVote = round.aVote.includes(moi);

    const pire = estEliminatoire(round);
    const cible = pire ? 'la proposition la plus nulle' : 'sa proposition préférée';
    let consigne;
    if (aVote) consigne = 'Vote envoyé. On attend les autres.';
    else if (!peutVoter) consigne = `${this.pseudo(round.jugeId)} (le juge) choisit ${cible}…`;
    else if (modeJuge) consigne = pire ? 'Tu es le juge : choisis la proposition la plus nulle. Son auteur perd 1 point.' : 'Tu es le juge : choisis ta proposition préférée.';
    else consigne = pire ? 'Vote pour la proposition la plus nulle (pas la tienne !). Son auteur perd 1 point.' : 'Vote pour ta proposition préférée (pas la tienne !).';

    const actif = peutVoter && !aVote;
    return h('section', { className: 'l-stack', 'aria-labelledby': 'titre-vote' },
      h('h2', { id: 'titre-vote' }, 'Les propositions'),
      h('p', { role: 'status', className: 'j-info' }, consigne),
      h('ul', { className: 'j-propositions' }, round.propositions.map((p) => {
        const choisie = vote === p.id;
        const contenu = [remplir(round.carteNoire.texte, p.cartes), p.estLaMienne && h('span', { className: 'c-badge' }, 'Ta proposition')];
        return h('li', null, actif && !p.estLaMienne
          ? h('button', {
            type: 'button',
            className: `j-proposition${choisie ? ' j-proposition--choisie' : ''}`,
            'aria-pressed': choisie ? 'true' : 'false',
            onClick: () => this.setState({ vote: p.id }),
          }, contenu)
          : h('div', { className: 'j-proposition j-proposition--fixe' }, contenu));
      })),
      actif && bouton({
        texte: pire ? 'Désigner la pire proposition' : 'Voter pour cette proposition',
        variante: 'c-button--lg c-button--block',
        occupe: envoi,
        inactif: vote === null || envoi,
        onClick: this.voter,
      }));
  }

  resultat() {
    const { round, resultat } = this.props;
    // Le résultat de CETTE manche arrive au prochain rafraîchissement du poller.
    if (!resultat || resultat.roundId !== round.id) return h('p', { role: 'status', className: 'j-info' }, 'Calcul du résultat…');
    if (resultat.statut === 'annulee') return h('p', { role: 'status', className: 'j-info' }, 'Manche annulée : personne n’a posé à temps.');

    const auteur = (id) => resultat.auteurs.find((a) => a.propositionId === id);
    const designee = auteur(resultat.propositionGagnanteId);
    const pire = estEliminatoire(resultat);
    let titre = 'Aucune proposition désignée.';
    if (designee) titre = pire ? `${this.pseudo(designee.joueurId)} a la pire proposition !` : `${this.pseudo(designee.joueurId)} remporte la manche !`;
    return h('section', { className: 'l-stack', 'aria-labelledby': 'titre-resultat' },
      h('h2', { id: 'titre-resultat', role: 'status' }, titre),
      h('ul', { className: 'j-propositions' }, round.propositions.map((p) => {
        const a = auteur(p.id);
        const designee = p.id === resultat.propositionGagnanteId;
        const classe = designee ? (pire ? ' j-proposition--pire' : ' j-proposition--gagnante') : '';
        return h('li', null, h('div', { className: `j-proposition j-proposition--fixe${classe}` },
          remplir(round.carteNoire.texte, p.cartes),
          h('span', { className: 'j-proposition__auteur' },
            designee && !pire && icone('couronne'),
            `${a ? this.pseudo(a.joueurId) : '?'} · ${a?.voix ?? 0} voix`)));
      })),
      resultat.points.length > 0 && h('ul', { className: 'j-points' }, resultat.points.map((pt) =>
        h('li', null, `${pt.points > 0 ? '+' : ''}${pt.points} pour ${this.pseudo(pt.joueurId)} (${MOTIFS[pt.motif] ?? pt.motif})`))));
  }

  scores() {
    const { room, round } = this.props;
    const joueurs = [...room.participants].sort((a, b) => b.score - a.score);
    const coche = (p) => {
      if (round.statut === 'pose') return round.aPose.includes(p.joueur.id) && 'a posé';
      if (round.statut === 'vote') return round.aVote.includes(p.joueur.id) && 'a voté';
      return false;
    };
    return h('section', { className: 'c-panel', 'aria-labelledby': 'titre-scores' },
      h('div', { className: 'c-panel__body l-stack l-stack--3' },
        h('h2', { id: 'titre-scores', className: 'c-panel__title' }, 'Scores'),
        h('ol', { className: 'j-scores' }, joueurs.map((p) => h('li', { className: 'j-score' },
          avatar(p.joueur),
          h('span', { className: 'j-score__nom' }, p.joueur.pseudo,
            p.joueur.id === session.joueur?.id && h('span', { className: 'u-visually-hidden' }, ' (toi)')),
          round.modeEffectif === 'juge' && round.jugeId === p.joueur.id && h('span', { className: 'c-badge j-badge--hote' }, icone('couronne'), 'Juge'),
          coche(p) && h('span', { className: 'c-badge c-badge--success' }, icone('coche'), coche(p)),
          h('span', { className: 'j-score__points' }, `${p.score} pt${p.score > 1 ? 's' : ''}`))))));
  }
}
