/**
 * Liste découpée en pages : charge une page, affiche Précédent / Suivant.
 * Partagée par l'historique (PageProfil) et le classement général (PageClassement) :
 * seuls la requête et le dessin des lignes changent, et ils arrivent par les props.
 */
import { announce, Component, h } from '../framework.js';
import { messageErreur, nombrePages } from '../textes.js';
import { bouton } from './elements.js';

export class ListePaginee extends Component {
  static props = {
    nom: { type: 'string', required: true }, // pour les lecteurs d'écran : « Pages : <nom> »
    charger: { type: 'function', required: true }, // (page) => Promise<{ items, page, total }>
    afficher: { type: 'function', required: true }, // (items) => vnode
    vide: { type: 'string', required: true }, // phrase affichée s'il n'y a aucune ligne
  };

  constructor(props) {
    super(props);
    // items : null = pas encore reçus (à ne pas confondre avec [] = aucune ligne).
    this.state = { items: null, page: 1, total: 0, charge: false, erreur: null };
  }

  onMount() {
    this.aller(1);
  }

  async aller(page) {
    // Une requête à la fois : deux réponses ne peuvent donc pas arriver dans le désordre.
    if (this.state.charge) return;
    const premiere = this.state.items === null;
    this.setState({ charge: true, erreur: null });
    try {
      const { items, total } = await this.props.charger(page);
      this.setState({ items, page, total, charge: false });
      // Pas d'annonce à l'ouverture : le lecteur d'écran lit déjà le titre de la page.
      if (!premiere) announce(`Page ${page} sur ${nombrePages(total)}`);
    } catch (erreur) {
      // Les lignes déjà affichées restent : perdre la page 1 parce que la 2 a échoué n'aide personne.
      const texte = messageErreur(erreur);
      this.setState({ charge: false, erreur: { texte, page } });
      announce(texte);
    }
  }

  render() {
    const { items, charge, erreur } = this.state;
    return h('div', { className: 'l-stack', 'aria-busy': charge ? 'true' : null },
      this.contenu(),
      h('div', null, erreur && h('div', { className: 'j-bandeau j-bandeau--action' },
        h('p', null, erreur.texte),
        bouton({ texte: 'Réessayer', variante: 'c-button--sm', onClick: () => this.aller(erreur.page) }))),
      h('div', null, items?.length > 0 && this.pagination()));
  }

  contenu() {
    const { items, charge } = this.state;
    if (items === null) return h('p', null, charge ? 'Chargement…' : '');
    if (items.length === 0) return h('p', { className: 'j-vide' }, this.props.vide);
    return this.props.afficher(items);
  }

  pagination() {
    const { page, total, charge } = this.state;
    const pages = nombrePages(total);
    if (pages < 2) return null;
    return h('nav', { className: 'j-pagination', 'aria-label': `Pages : ${this.props.nom}` },
      bouton({
        texte: 'Précédent',
        variante: 'c-button--sm c-button--secondary',
        inactif: charge || page <= 1,
        onClick: () => this.aller(page - 1),
      }),
      h('p', null, `Page ${page} sur ${pages}`),
      bouton({
        texte: 'Suivant',
        variante: 'c-button--sm c-button--secondary',
        inactif: charge || page >= pages,
        onClick: () => this.aller(page + 1),
      }));
  }
}
