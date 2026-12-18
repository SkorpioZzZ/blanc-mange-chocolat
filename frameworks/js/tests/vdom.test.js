import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { installFakeDom, flush } from './helpers/fake-dom.js';
import { h, render } from '../src/vdom.js';
import { Component } from '../src/component.js';

let doc;
let root;

beforeEach(() => {
  doc = installFakeDom();
  root = doc.createElement('div');
  doc.body.appendChild(root);
});

test('JS-01 render crée les éléments, attributs et textes décrits', () => {
  render(h('ul', { className: 'liste' }, h('li', null, 'un'), h('li', null, 2)), root);

  const ul = root.childNodes[0];
  assert.equal(ul.tagName, 'UL');
  assert.equal(ul.getAttribute('class'), 'liste');
  assert.equal(ul.textContent, 'un2');
});

test('JS-02 un second render réutilise les nœuds existants (pas de reconstruction)', () => {
  render(h('p', { id: 'a' }, 'avant'), root);
  const paragraph = root.childNodes[0];
  const text = paragraph.childNodes[0];

  render(h('p', { id: 'b' }, 'après'), root);

  assert.equal(root.childNodes[0], paragraph, 'le <p> est le même objet');
  assert.equal(paragraph.childNodes[0], text, 'le nœud texte est le même objet');
  assert.equal(paragraph.getAttribute('id'), 'b');
  assert.equal(text.nodeValue, 'après');
});

test('JS-03 un changement de type remplace le nœud', () => {
  render(h('p', null, 'texte'), root);
  render(h('section', null, 'texte'), root);
  assert.equal(root.childNodes[0].tagName, 'SECTION');
  assert.equal(root.childNodes.length, 1);
});

test('JS-04 enfants ajoutés puis retirés', () => {
  render(h('ul', null, ['a', 'b'].map((x) => h('li', null, x))), root);
  render(h('ul', null, ['a', 'b', 'c'].map((x) => h('li', null, x))), root);
  assert.equal(root.childNodes[0].textContent, 'abc');

  render(h('ul', null, h('li', null, 'a')), root);
  assert.equal(root.childNodes[0].childNodes.length, 1);
  assert.equal(root.childNodes[0].textContent, 'a');
});

test('JS-05 un texte contenant du HTML reste du texte (XSS)', () => {
  const malicious = '<img src=x onerror="alert(1)">';
  render(h('p', null, malicious), root);

  const paragraph = root.childNodes[0];
  assert.equal(paragraph.childNodes.length, 1);
  assert.equal(paragraph.childNodes[0].nodeValue, malicious, 'inséré comme texte brut');
  assert.equal(paragraph.childNodes[0].tagName, undefined, 'aucun élément <img> créé');
});

test('JS-06 les URL javascript: sont refusées et les écouteurs en chaîne rejetés', (t) => {
  t.mock.method(console, 'warn', () => {});
  render(h('a', { href: ' javascript:alert(1)' }, 'lien'), root);
  assert.equal(root.childNodes[0].hasAttribute('href'), false);

  assert.throws(() => render(h('button', { onClick: 'alert(1)' }), root), TypeError);
});

test('JS-07 les écouteurs sont remplacés sans doublon', () => {
  const calls = [];
  render(h('button', { onClick: () => calls.push('premier') }), root);
  render(h('button', { onClick: () => calls.push('second') }), root);

  const button = root.childNodes[0];
  assert.equal(button.listenerCount('click'), 1);
  button.dispatch('click');
  assert.deepEqual(calls, ['second']);
});

test('JS-08 les enfants null, false et true sont ignorés', () => {
  const visible = false;
  render(h('div', null, visible && h('p', null, 'caché'), null, 'ok'), root);
  assert.equal(root.childNodes[0].textContent, 'ok');
});

/* ------------------------------ Composants ------------------------------ */

class Counter extends Component {
  static props = { start: 'number' };

  constructor(props) {
    super(props);
    this.state = { count: props.start ?? 0 };
  }

  render() {
    return h('button', { onClick: () => this.setState((s) => ({ count: s.count + 1 })) }, `n=${this.state.count}`);
  }
}

test('JS-09 setState redessine le composant, regroupe les appels et garde le nœud', async () => {
  let renders = 0;
  class Counted extends Counter {
    render() {
      renders++;
      return super.render();
    }
  }

  render(h(Counted, { start: 5 }), root);
  const button = root.childNodes[0];
  assert.equal(button.textContent, 'n=5');

  button.dispatch('click');
  button.dispatch('click');
  await flush();

  assert.equal(button.textContent, 'n=7');
  assert.equal(root.childNodes[0], button);
  assert.equal(renders, 2, 'deux clics = un seul nouveau rendu');
});

test('JS-10 validation des props à la création et à la mise à jour', () => {
  assert.throws(() => render(h(Counter, { start: 'cinq' }), root), /start.*number/);

  class Label extends Component {
    static props = { text: { type: 'string', required: true } };
    render() {
      return h('span', null, this.props.text);
    }
  }
  assert.throws(() => render(h(Label, {}), root), /obligatoire/);
});

test('JS-11 cycle de vie : montage, mise à jour, démontage dans le bon ordre', async () => {
  const log = [];
  class Child extends Component {
    onMount() { log.push('child:mount'); }
    onUnmount() { log.push('child:unmount'); }
    render() { return h('span', null, this.props.label); }
  }
  class Parent extends Component {
    onMount() { log.push('parent:mount'); }
    onUpdate(prevProps) { log.push(`parent:update(${prevProps.label}->${this.props.label})`); }
    onUnmount() { log.push('parent:unmount'); }
    render() { return h('div', null, h(Child, { label: this.props.label })); }
  }

  render(h(Parent, { label: 'a' }), root);
  assert.deepEqual(log, ['child:mount', 'parent:mount'], 'les enfants sont montés avant le parent');

  render(h(Parent, { label: 'b' }), root);
  assert.equal(root.textContent, 'b');
  assert.ok(log.includes('parent:update(a->b)'));

  render(null, root);
  assert.deepEqual(log.slice(-2), ['parent:unmount', 'child:unmount']);
  assert.equal(root.childNodes.length, 0);
});

test('JS-12 écouteurs et minuteurs nettoyés automatiquement au démontage', async () => {
  let ticks = 0;
  class Clock extends Component {
    onMount() {
      this.listen(doc.body, 'keydown', () => {});
      this.setInterval(() => ticks++, 1);
    }
    render() { return h('time', null, 'horloge'); }
  }

  render(h(Clock), root);
  assert.equal(doc.body.listenerCount('keydown'), 1);

  render(null, root);
  assert.equal(doc.body.listenerCount('keydown'), 0);
  const ticksAtUnmount = ticks;
  await new Promise((resolve) => setTimeout(resolve, 10));
  assert.equal(ticks, ticksAtUnmount, "l'intervalle ne tourne plus");
});

test('JS-13 setState après démontage est ignoré sans erreur', async () => {
  let instance;
  class Late extends Component {
    constructor(props) { super(props); instance = this; }
    render() { return h('p', null, 'x'); }
  }
  render(h(Late), root);
  render(null, root);
  instance.setState({ value: 1 }); // ex. réponse réseau arrivée trop tard
  await flush();
  assert.equal(root.childNodes.length, 0);
});

test('JS-14 un composant enfant garde son état local quand le parent se redessine', async () => {
  let counter;
  class Spy extends Counter {
    constructor(props) { super(props); counter = this; }
  }
  class Wrapper extends Component {
    render() { return h('div', { title: this.props.title }, h(Spy, { start: 0 })); }
  }

  render(h(Wrapper, { title: 'un' }), root);
  counter.setState({ count: 3 });
  await flush();

  render(h(Wrapper, { title: 'deux' }), root);
  assert.equal(root.textContent, 'n=3');
});
