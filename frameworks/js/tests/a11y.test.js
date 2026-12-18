import { test } from 'node:test';
import assert from 'node:assert/strict';
import { installFakeDom } from './helpers/fake-dom.js';
import { announce, focusElement } from '../src/a11y.js';

test('JS-33 announce crée une seule région live et y place le message', async () => {
  const doc = installFakeDom();
  announce('Reconnexion…');
  announce('Connexion rétablie');
  await new Promise((resolve) => setTimeout(resolve, 80));

  const regions = doc.body.childNodes.filter((node) => node.dataset?.liveRegion === 'polite');
  assert.equal(regions.length, 1);
  assert.equal(regions[0].getAttribute('aria-live'), 'polite');
  assert.equal(regions[0].textContent, 'Connexion rétablie');
});

test('JS-34 focusElement rend un titre focalisable sans l’ajouter à la tabulation', () => {
  const doc = installFakeDom();
  const title = doc.createElement('h1');
  assert.equal(focusElement(title), true);
  assert.equal(title.getAttribute('tabindex'), '-1');
  assert.equal(title.focused, true);
  assert.equal(focusElement(null), false);
});
