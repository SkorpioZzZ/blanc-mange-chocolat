/**
 * Faux DOM minimal pour tester le framework avec Node, sans navigateur ni
 * dépendance (pas de jsdom : la stack du projet interdit les bibliothèques).
 * Il n'implémente QUE ce que le framework utilise. Ce n'est pas un vrai DOM :
 * les comportements fins (rendu, CSS, événements en propagation) sont absents.
 */

class FakeNode {
  constructor() {
    this.parentNode = null;
    this.childNodes = [];
  }

  appendChild(child) {
    child.parentNode?.removeChild(child);
    child.parentNode = this;
    this.childNodes.push(child);
    return child;
  }

  removeChild(child) {
    const index = this.childNodes.indexOf(child);
    if (index === -1) throw new Error('removeChild : ce nœud n’est pas un enfant');
    this.childNodes.splice(index, 1);
    child.parentNode = null;
    return child;
  }

  replaceChild(newChild, oldChild) {
    const index = this.childNodes.indexOf(oldChild);
    if (index === -1) throw new Error('replaceChild : ce nœud n’est pas un enfant');
    newChild.parentNode?.removeChild(newChild);
    this.childNodes[index] = newChild;
    newChild.parentNode = this;
    oldChild.parentNode = null;
    return oldChild;
  }

  get isConnected() {
    let node = this;
    while (node.parentNode) node = node.parentNode;
    return node instanceof FakeDocument;
  }
}

class FakeText extends FakeNode {
  constructor(value) {
    super();
    this.nodeValue = String(value);
  }

  get textContent() {
    return this.nodeValue;
  }
}

class FakeElement extends FakeNode {
  constructor(tagName) {
    super();
    this.tagName = tagName.toUpperCase();
    this.attributes = new Map();
    this.listeners = new Map();
    this.dataset = {};
    this.value = '';
    this.checked = false;
    this.focused = false;
  }

  setAttribute(name, value) {
    this.attributes.set(name, String(value));
  }

  getAttribute(name) {
    return this.attributes.has(name) ? this.attributes.get(name) : null;
  }

  hasAttribute(name) {
    return this.attributes.has(name);
  }

  removeAttribute(name) {
    this.attributes.delete(name);
  }

  get tabIndex() {
    return this.hasAttribute('tabindex') ? Number(this.getAttribute('tabindex')) : -1;
  }

  focus() {
    this.focused = true;
  }

  addEventListener(type, handler) {
    if (!this.listeners.has(type)) this.listeners.set(type, new Set());
    this.listeners.get(type).add(handler);
  }

  removeEventListener(type, handler) {
    this.listeners.get(type)?.delete(handler);
  }

  /** Déclenche les écouteurs d'un type (sans propagation). */
  dispatch(type, event = {}) {
    for (const handler of this.listeners.get(type) ?? []) handler({ type, target: this, ...event });
  }

  listenerCount(type) {
    return this.listeners.get(type)?.size ?? 0;
  }

  get textContent() {
    return this.childNodes.map((child) => child.textContent).join('');
  }

  set textContent(value) {
    for (const child of this.childNodes) child.parentNode = null;
    this.childNodes = value === '' ? [] : [new FakeText(value)];
    for (const child of this.childNodes) child.parentNode = this;
  }
}

class FakeDocument extends FakeElement {
  constructor() {
    super('#document');
    this.body = new FakeElement('body');
    this.appendChild(this.body);
    this.visibilityState = 'visible';
  }

  createElement(tagName) {
    return new FakeElement(tagName);
  }

  createTextNode(value) {
    return new FakeText(value);
  }
}

/** Installe un faux document global et le renvoie. */
export function installFakeDom() {
  const doc = new FakeDocument();
  globalThis.document = doc;
  return doc;
}

/** Attend la fin des micro-tâches (les rendus regroupés de setState). */
export const flush = () => new Promise((resolve) => setTimeout(resolve, 0));
