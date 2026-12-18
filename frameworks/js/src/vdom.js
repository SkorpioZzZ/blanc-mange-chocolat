/**
 * vdom.js — DOM virtuel et algorithme de comparaison (« diff »).
 *
 * Pourquoi un DOM virtuel ?
 *   Le sujet interdit de reconstruire toute la page à chaque changement.
 *   On décrit donc l'interface voulue sous forme d'objets JavaScript légers
 *   (les « vnodes »), puis on compare l'ancienne description à la nouvelle et
 *   on n'applique au vrai DOM que les différences. Le focus, la saisie en cours
 *   et la position de défilement sont ainsi conservés.
 *
 * Un vnode a la forme :
 *   { type, props, children, dom, instance }
 *   - type     : 'div', 'button'…  OU  TEXT (nœud texte)  OU  une classe de composant
 *   - props    : attributs, écouteurs (onClick…), props du composant
 *   - children : vnodes enfants
 *   - dom      : nœud réel associé (rempli au montage)
 *   - instance : instance du composant (si type est une classe)
 *
 * Limite connue : la comparaison des enfants se fait par position (index).
 * Une liste réordonnée reste correcte à l'affichage mais est moins efficace,
 * et un composant avec état local déplacé dans une liste garde l'état de la
 * position. Une comparaison par clé (« key ») est une évolution possible.
 */

import { checkProps } from './props.js';
import { isSafeUrl, URL_ATTRIBUTES } from './security.js';

/** Type spécial des nœuds texte. */
export const TEXT = Symbol('text');

/* ------------------------------------------------------------------------- */
/* 1. Créer des vnodes                                                        */
/* ------------------------------------------------------------------------- */

/**
 * Crée un vnode. C'est la seule fonction qu'on utilise pour décrire l'interface.
 *
 *   h('button', { onClick: save, disabled: saving }, 'Enregistrer')
 *   h(MonComposant, { titre: 'Bonjour' })
 *
 * Les enfants null, undefined, true et false sont ignorés : on peut donc
 * écrire `condition && h('p', null, 'texte')`. Les tableaux sont aplatis :
 * on peut passer `items.map(...)`.
 *
 * @param {string|Function} type
 * @param {object|null} props
 * @param {...any} children
 */
export function h(type, props, ...children) {
  const normalized = children
    .flat(Infinity)
    .filter((child) => child !== null && child !== undefined && child !== false && child !== true)
    .map((child) => (typeof child === 'object' ? child : textNode(child)));

  return { type, props: props || {}, children: normalized, dom: null, instance: null };
}

/** Transforme une chaîne ou un nombre en vnode texte. */
function textNode(value) {
  return { type: TEXT, props: { value: String(value) }, children: [], dom: null, instance: null };
}

/** Un vnode est un composant si son type est une classe (donc une fonction). */
function isComponent(vnode) {
  return typeof vnode.type === 'function';
}

/**
 * Renvoie le nœud DOM réel d'un vnode. Pour un composant, c'est la racine de
 * ce qu'il affiche (qui peut changer d'un rendu à l'autre, d'où cette fonction
 * plutôt qu'une valeur stockée une fois pour toutes).
 */
export function getDom(vnode) {
  return isComponent(vnode) ? getDom(vnode.instance._tree) : vnode.dom;
}

/* ------------------------------------------------------------------------- */
/* 2. File des méthodes de cycle de vie                                       */
/* ------------------------------------------------------------------------- */

// onMount et onUpdate doivent être appelés APRÈS l'insertion dans le document
// (sinon un composant ne pourrait ni mesurer ni donner le focus à ses
// éléments). On les met en file pendant le rendu et on les vide à la fin.
const lifecycleQueue = [];

function flushLifecycle() {
  while (lifecycleQueue.length > 0) {
    const callback = lifecycleQueue.shift();
    callback();
  }
}

/* ------------------------------------------------------------------------- */
/* 3. Attributs et écouteurs                                                  */
/* ------------------------------------------------------------------------- */

/**
 * Applique UNE prop sur un élément réel, en tenant compte de l'ancienne valeur.
 */
function setProp(element, name, value, oldValue) {
  if (name === 'key' || name === 'ref') return;

  // Écouteurs : onClick -> 'click'. On retire l'ancien avant d'ajouter le nouveau.
  if (name.startsWith('on')) {
    const eventName = name.slice(2).toLowerCase();
    if (typeof oldValue === 'function') element.removeEventListener(eventName, oldValue);
    if (typeof value === 'function') element.addEventListener(eventName, value);
    // Une chaîne (onclick="alert(1)") serait du code exécuté : on la refuse.
    else if (value !== undefined && value !== null) {
      throw new TypeError(`Écouteur « ${name} » : une fonction est attendue.`);
    }
    return;
  }

  // Propriétés qui reflètent l'état courant d'un champ (et pas sa valeur initiale).
  if (name === 'value' || name === 'checked' || name === 'selected') {
    element[name] = value ?? (name === 'value' ? '' : false);
    return;
  }

  const attribute = name === 'className' ? 'class' : name;

  if (value === null || value === undefined || value === false) {
    element.removeAttribute(attribute);
    return;
  }

  if (URL_ATTRIBUTES.has(attribute) && !isSafeUrl(value)) {
    // On n'insère pas l'URL dangereuse, et on le signale au développeur.
    console.warn(`URL refusée pour l'attribut ${attribute} : ${value}`);
    element.removeAttribute(attribute);
    return;
  }

  // setAttribute traite la valeur comme une donnée, jamais comme du HTML.
  element.setAttribute(attribute, value === true ? '' : String(value));
}

/** Compare les anciennes et nouvelles props et ne touche qu'à ce qui change. */
function updateProps(element, oldProps, newProps) {
  for (const name of Object.keys(oldProps)) {
    if (!(name in newProps)) setProp(element, name, undefined, oldProps[name]);
  }
  for (const [name, value] of Object.entries(newProps)) {
    // value/checked : on compare avec l'état réel du champ, que l'utilisateur a pu modifier.
    const current = name === 'value' || name === 'checked' ? element[name] : oldProps[name];
    if (value !== current) setProp(element, name, value, oldProps[name]);
  }
}

/* ------------------------------------------------------------------------- */
/* 4. Création, mise à jour et suppression                                    */
/* ------------------------------------------------------------------------- */

/** Crée le nœud DOM réel d'un vnode (et de ses enfants). */
function createDom(vnode) {
  if (vnode.type === TEXT) {
    vnode.dom = document.createTextNode(vnode.props.value);
    return vnode.dom;
  }

  if (isComponent(vnode)) return mountComponent(vnode);

  const element = document.createElement(vnode.type);
  updateProps(element, {}, vnode.props);
  for (const child of vnode.children) element.appendChild(createDom(child));
  vnode.dom = element;
  if (typeof vnode.props.ref === 'function') vnode.props.ref(element);
  return element;
}

/** Instancie un composant, calcule son premier rendu et crée son DOM. */
function mountComponent(vnode) {
  const instance = new vnode.type(vnode.props); // le constructeur valide les props
  vnode.instance = instance;
  instance._tree = renderOf(instance);
  const dom = createDom(instance._tree);
  // Mis en file APRÈS les enfants : les enfants sont montés avant le parent.
  lifecycleQueue.push(() => instance._didMount());
  return dom;
}

/** Appelle render() et vérifie qu'il renvoie bien UN vnode racine. */
function renderOf(instance) {
  const tree = instance.render();
  if (!tree || typeof tree !== 'object') {
    throw new TypeError(`${instance.constructor.name}.render() doit renvoyer un vnode (h(...)).`);
  }
  return tree;
}

/** Prévient récursivement les composants qu'ils vont être retirés. */
function unmount(vnode) {
  if (isComponent(vnode)) {
    vnode.instance._willUnmount(); // onUnmount + nettoyage des écouteurs/minuteurs
    unmount(vnode.instance._tree);
    return;
  }
  for (const child of vnode.children) unmount(child);
}

/**
 * Cœur de l'algorithme : met à jour le DOM pour passer de oldVNode à newVNode.
 *
 * Quatre cas :
 *   - pas d'ancien vnode    -> on crée et on ajoute ;
 *   - pas de nouveau vnode  -> on retire ;
 *   - types différents      -> on remplace tout le sous-arbre (inutile de comparer
 *                              un <ul> à un <p>) ;
 *   - même type             -> on garde le nœud réel et on compare props et enfants.
 */
function patch(parentDom, oldVNode, newVNode) {
  if (!oldVNode && !newVNode) return;

  if (!oldVNode) {
    parentDom.appendChild(createDom(newVNode));
    return;
  }

  if (!newVNode) {
    const dom = getDom(oldVNode);
    unmount(oldVNode);
    parentDom.removeChild(dom);
    return;
  }

  if (oldVNode.type !== newVNode.type) {
    const oldDom = getDom(oldVNode);
    unmount(oldVNode);
    parentDom.replaceChild(createDom(newVNode), oldDom);
    return;
  }

  if (newVNode.type === TEXT) {
    newVNode.dom = oldVNode.dom;
    if (oldVNode.props.value !== newVNode.props.value) newVNode.dom.nodeValue = newVNode.props.value;
    return;
  }

  if (isComponent(newVNode)) {
    // Même classe de composant : on garde l'instance (et donc son état local),
    // on lui passe les nouvelles props et on la fait se redessiner.
    const instance = oldVNode.instance;
    newVNode.instance = instance;
    checkProps(newVNode.type, newVNode.props);
    const prevProps = instance.props;
    instance.props = newVNode.props;
    rerender(instance, prevProps, instance._prevState ?? instance.state);
    return;
  }

  newVNode.dom = oldVNode.dom;
  updateProps(newVNode.dom, oldVNode.props, newVNode.props);
  patchChildren(newVNode.dom, oldVNode.children, newVNode.children);
}

/** Compare les enfants deux à deux, par position. */
function patchChildren(parentDom, oldChildren, newChildren) {
  const common = Math.min(oldChildren.length, newChildren.length);

  for (let i = 0; i < common; i++) patch(parentDom, oldChildren[i], newChildren[i]);
  for (let i = common; i < newChildren.length; i++) patch(parentDom, null, newChildren[i]);
  // On retire les enfants en trop. getDom() vise le bon nœud, peu importe l'ordre.
  for (let i = common; i < oldChildren.length; i++) patch(parentDom, oldChildren[i], null);
}

/* ------------------------------------------------------------------------- */
/* 5. Redessiner un composant                                                 */
/* ------------------------------------------------------------------------- */

/**
 * Recalcule le rendu d'un composant et applique la différence.
 * Appelé quand son parent lui passe de nouvelles props, ou après setState().
 */
function rerender(instance, prevProps, prevState) {
  instance._prevState = null;
  const oldTree = instance._tree;
  const newTree = renderOf(instance);
  const parentDom = getDom(oldTree).parentNode;
  patch(parentDom, oldTree, newTree);
  instance._tree = newTree;
  lifecycleQueue.push(() => instance.onUpdate(prevProps, prevState));
}

// Regroupement des setState : plusieurs appels dans le même tour de boucle
// d'événements ne provoquent qu'UN rendu, fait dans une micro-tâche (juste
// après le code en cours, avant que le navigateur ne repeigne l'écran).
const dirtyInstances = new Set();
let flushScheduled = false;

/** Demande à redessiner un composant au prochain passage. */
export function scheduleRender(instance) {
  dirtyInstances.add(instance);
  if (flushScheduled) return;
  flushScheduled = true;
  queueMicrotask(flushRenders);
}

function flushRenders() {
  flushScheduled = false;
  const instances = [...dirtyInstances];
  dirtyInstances.clear();
  for (const instance of instances) {
    // Un composant retiré entre-temps ne doit plus toucher au DOM.
    if (instance._unmounted || !instance._tree) continue;
    rerender(instance, instance.props, instance._prevState ?? instance.state);
  }
  flushLifecycle();
}

/* ------------------------------------------------------------------------- */
/* 6. Point d'entrée                                                          */
/* ------------------------------------------------------------------------- */

/**
 * Affiche un vnode dans un conteneur réel. Rappeler render() sur le même
 * conteneur compare avec le rendu précédent au lieu de tout reconstruire.
 * render(null, conteneur) démonte tout (et nettoie les composants).
 *
 * @param {object|null} vnode
 * @param {Element} container
 */
export function render(vnode, container) {
  // Premier appel : on vide le contenu statique éventuel (texte de chargement…).
  if (container._vnode === undefined) container.textContent = '';
  patch(container, container._vnode ?? null, vnode);
  container._vnode = vnode;
  flushLifecycle();
}
