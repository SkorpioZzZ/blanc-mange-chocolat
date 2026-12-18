import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createStore } from '../src/store.js';

test('JS-15 setState fusionne et prévient les abonnés avec l’ancien état', () => {
  const store = createStore({ a: 1, b: 2 });
  const calls = [];
  store.subscribe((state, previous) => calls.push([state.a, previous.a]));

  store.setState({ a: 10 });
  assert.deepEqual(store.getState(), { a: 10, b: 2 });
  assert.deepEqual(calls, [[10, 1]]);
});

test('JS-16 aucune notification si rien ne change', () => {
  const store = createStore({ a: 1 });
  let calls = 0;
  store.subscribe(() => calls++);
  store.setState({ a: 1 });
  store.setState(() => null);
  assert.equal(calls, 0);
});

test('JS-17 l’état est gelé et remplacé, jamais modifié en place', () => {
  const store = createStore({ list: [1] });
  const before = store.getState();
  assert.throws(() => {
    'use strict';
    before.list = [];
  }, TypeError);
  store.setState({ list: [1, 2] });
  assert.notEqual(store.getState(), before);
  assert.deepEqual(before.list, [1]);
});

test('JS-18 les actions nommées modifient l’état', () => {
  const store = createStore({ count: 0 }, { increment: (state, step = 1) => ({ count: state.count + step }) });
  store.actions.increment();
  store.actions.increment(5);
  assert.equal(store.getState().count, 6);
});

test('JS-19 désabonnement, y compris pendant une notification', () => {
  const store = createStore({ n: 0 });
  const calls = [];
  const stopA = store.subscribe(() => { calls.push('a'); stopA(); });
  store.subscribe(() => calls.push('b'));

  store.setState({ n: 1 });
  store.setState({ n: 2 });
  assert.deepEqual(calls, ['a', 'b', 'b']);
});

test('JS-20 select ne prévient que si la partie observée change', () => {
  const store = createStore({ user: null, clicks: 0 });
  const seen = [];
  store.select((s) => s.user, (user) => seen.push(user));

  store.setState({ clicks: 1 });
  store.setState({ user: 'alice' });
  store.setState({ clicks: 2 });
  assert.deepEqual(seen, ['alice']);
});
