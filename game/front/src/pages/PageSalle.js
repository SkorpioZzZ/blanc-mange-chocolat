/**
 * Salle d'attente. Interroge GET /rooms/{id}/state toutes les 3 s (ADR-0001) : c'est ainsi
 * qu'on voit les autres arriver, sans recharger la page.
 *
 * Quand la partie commence, la page affiche l'écran de jeu (composants/EcranPartie.js, SKO-33) :
 * le même poller lui passe « round », « dernierResultat » et l'heure du serveur.
 */
import { Component, createPoller, h } from '../framework.js';
import { aller } from '../navigation.js';
import { api, notifier, session } from '../services.js';
import { CONTENUS, messageErreur, MODES, phraseAttente, texteFin } from '../textes.js';
import { avatar, bandeauReconnexion, bouton, icone } from '../composants/elements.js';
import { EcranPartie } from '../composants/EcranPartie.js';

const INTERVALLE = 3000;

export class PageSalle extends Component {
  constructor(props) {
    super(props);
    // decalage = heure du serveur - heure du PC : le chrono suit le serveur, pas l'horloge du joueur.
    this.state = { room: null, round: null, resultat: null, classement: null, decalage: 0, coupure: false, envoi: null };
  }

  onMount() {
    const { id } = this.props.params;
    this.poller = createPoller({
      interval: INTERVALLE,
      request: async (version) => {
        const etat = await api.etatRoom(id, version);
        // { changed: false } = rien de neuf : null dit au poller de ne rien redessiner.
        return etat.changed ? { version: etat.version, data: etat } : null;
      },
      onData: (etat) => {
        session.entrerDansSalle(etat.room.id);
        this.setState({
          room: etat.room,
          round: etat.round ?? null,
          resultat: etat.dernierResultat ?? null,
          classement: etat.classementFinal ?? null,
          decalage: Date.parse(etat.serverTime) - Date.now(),
        });
        // ADR-0001 : 1 s pendant la partie (pose, vote), 3 s dans la salle d'attente.
        this.poller.setInterval(etat.room.statut === 'en_cours' ? 1000 : INTERVALLE);
      },
      onStatus: (statut, detail) => {
        // 403 (pas membre), 404 (salle inconnue) : réessayer n'y changerait rien, on sort.
        // Les autres erreurs sont des coupures : le poller réessaie tout seul.
        if ([403, 404].includes(detail?.error?.status)) {
          this.poller.stop();
          this.sortir(messageErreur(detail.error));
        } else if (statut === 'connected' || statut === 'reconnecting') {
          this.setState({ coupure: statut === 'reconnecting' });
        }
      },
    });
    this.poller.start();
  }

  onUnmount() {
    this.poller.stop();
  }

  sortir(message) {
    session.sortirDeSalle();
    if (message) notifier(message, 'warning');
    aller('/salon', { remplacer: true });
  }

  /** Exécute une action en bloquant les boutons, puis rafraîchit l'état. */
  async agir(envoi, action) {
    if (this.state.envoi) return;
    this.setState({ envoi });
    try {
      await action();
    } catch (erreur) {
      notifier(messageErreur(erreur), 'danger');
    } finally {
      this.setState({ envoi: null }); // sans effet si la page a été quittée (voir Component)
      this.poller.refresh(); // l'état affiché vient toujours du serveur, même après un refus
    }
  }

  quitter = () => this.agir('quitter', async () => {
    await api.quitter(this.state.room.id);
    this.sortir();
  });

  copierLien = async () => {
    const lien = `${location.origin}/rejoindre/${this.state.room.codeInvitation}`;
    try {
      await navigator.clipboard.writeText(lien);
      notifier('Lien copié, envoie-le à tes amis !', 'success');
    } catch {
      // Le navigateur n'autorise la copie qu'en HTTPS ou sur localhost : on montre le lien.
      notifier(`Copie impossible. Voici le lien : ${lien}`, 'warning');
    }
  };

  render() {
    const { room, coupure } = this.state;
    return h('div', { className: 'l-container j-page' },
      bandeauReconnexion(coupure),
      room === null
        ? h('h1', null, 'Ouverture de la salle…')
        : h('div', null, ['attente', 'prete'].includes(room.statut) ? this.attente(room) : this.partieLancee(room)));
  }

  attente(room) {
    const { envoi } = this.state;
    const moi = room.participants.find((p) => p.joueur.id === session.joueur?.id);
    const estHote = room.hoteId === session.joueur?.id;
    const placesLibres = Array.from({ length: room.maxJoueurs - room.participants.length });

    return h('div', { className: 'j-colonnes j-colonnes--salle' },
      h('div', { className: 'l-stack' },
        h('section', { className: 'c-panel', 'aria-labelledby': 'titre-salle' },
          h('div', { className: 'c-panel__body l-stack' },
            h('div', { className: 'j-titre' },
              h('h1', { id: 'titre-salle' }, room.nom),
              h('span', { className: 'c-badge' }, icone('joueurs'), `${room.participants.length} sur ${room.maxJoueurs}`,
                h('span', { className: 'u-visually-hidden' }, ' joueurs'))),
            h('ul', { className: 'j-joueurs', 'aria-label': 'Joueurs' },
              room.participants.map((p) => this.joueur(p, room.hoteId)),
              placesLibres.map(() => h('li', { className: 'j-joueur j-joueur--libre' }, 'Place libre'))))),
        // role="status" : le lecteur d'écran lit la phrase quand elle change, et seulement là.
        h('p', { id: 'attente', role: 'status', className: 'j-phrase' }, phraseAttente(room, session.joueur?.id)),
        h('div', null, estHote && bouton({
          texte: 'Lancer la partie',
          variante: 'c-button--lg c-button--block',
          occupe: envoi === 'lancer',
          // Confort d'affichage : le serveur refuse de toute façon un lancement trop tôt.
          inactif: room.statut !== 'prete' || envoi !== null,
          'aria-describedby': 'attente',
          onClick: () => this.agir('lancer', () => api.lancer(room.id)),
        })),
        bouton({
          texte: moi?.pret ? 'Je ne suis plus prêt' : 'Je suis prêt',
          variante: `${moi?.pret ? 'c-button--secondary' : 'j-button--pret'} c-button--block`,
          occupe: envoi === 'pret',
          inactif: envoi !== null,
          onClick: () => this.agir('pret', () => api.changerPret(room.id, !moi?.pret)),
        }),
        this.boutonQuitter('Quitter la salle')),
      h('div', { className: 'j-colonnes__cote l-stack l-stack--6' },
        this.invitation(room),
        h('section', { className: 'c-panel' },
          h('div', { className: 'c-panel__body l-stack l-stack--2' },
            h('h2', { className: 'c-panel__title' }, 'Réglages'),
            h('dl', { className: 'j-reglages' }, [
              ['Mode de jeu', MODES[room.mode]],
              ['Contenu', CONTENUS[room.contenu]],
              ['Fin', texteFin(room)],
              ['Accès', room.visibilite === 'privee' ? 'Privé' : 'Public'],
            ].map(([nom, valeur]) => h('div', null, h('dt', null, nom), h('dd', null, valeur))))))));
  }

  joueur({ joueur, pret, connecte }, hoteId) {
    return h('li', { className: 'j-joueur' },
      avatar(joueur, 'c-avatar--lg'),
      h('span', { className: 'j-joueur__nom' }, joueur.pseudo),
      h('span', { className: 'j-joueur__etats' },
        joueur.id === hoteId && h('span', { className: 'c-badge j-badge--hote' }, icone('couronne'), 'Hôte'),
        !connecte && h('span', { className: 'c-badge' }, 'Absent'),
        pret
          ? h('span', { className: 'c-badge c-badge--success' }, icone('coche'), 'Prêt')
          : h('span', { className: 'c-badge' }, icone('horloge'), 'Pas prêt')));
  }

  /** L'API ne donne le code qu'à l'hôte ; les autres savent à qui le demander. */
  invitation(room) {
    const hote = room.participants.find((p) => p.joueur.id === room.hoteId);
    return h('section', { className: 'c-panel' },
      h('div', { className: 'c-panel__body l-stack l-stack--3' },
        h('h2', { className: 'c-panel__title' }, 'Inviter des amis'),
        room.codeInvitation
          ? h('div', { className: 'l-stack l-stack--3' },
            h('p', { className: 'j-code' }, h('span', { className: 'u-visually-hidden' }, 'Code : '), room.codeInvitation),
            bouton({ texte: 'Copier le lien', icone: 'copier', variante: 'j-button--chocolat c-button--block', onClick: this.copierLien }))
          : h('p', null, `Demande le code à ${hote?.joueur.pseudo ?? 'l’hôte'}.`)));
  }

  partieLancee(room) {
    if (room.statut === 'en_cours') {
      const { round, resultat, decalage } = this.state;
      return h(EcranPartie, {
        room, round, resultat, decalage,
        rafraichir: () => this.poller.refresh(),
        pied: this.boutonQuitter('Quitter la partie'),
      });
    }
    // Provisoire : classement de fin à l'étape 3 de SKO-33.
    return h('section', { className: 'c-panel j-page--etroite' },
      h('div', { className: 'c-panel__body l-stack' },
        h('h1', null, room.nom),
        h('p', { role: 'status' }, 'Cette partie est terminée.'),
        this.boutonQuitter('Quitter la partie')));
  }

  boutonQuitter(texte) {
    const { envoi } = this.state;
    return bouton({
      texte,
      icone: 'sortie',
      variante: 'c-button--secondary c-button--block',
      occupe: envoi === 'quitter',
      inactif: envoi !== null,
      onClick: this.quitter,
    });
  }
}
