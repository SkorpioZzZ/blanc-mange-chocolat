import { test } from 'node:test';
import assert from 'node:assert/strict';
import { suiteSure } from '../src/session.js';
import { dateCourte, nombrePages, ordinal } from '../src/textes.js';

test('FR-20 le rang s’écrit « 1er » puis « 2e »', () => {
  assert.deepEqual([1, 2, 11, 21].map(ordinal), ['1er', '2e', '11e', '21e']);
});

test('FR-21 le nombre de pages couvre toutes les lignes, sans page vide à la fin', () => {
  assert.deepEqual([0, 1, 20, 21, 40, 41].map(nombrePages), [1, 1, 1, 2, 2, 3]);
});

test('FR-22 la date de l’API devient une date française', () => {
  // Midi UTC : même jour du Pacifique à l'Asie, le test ne dépend pas du fuseau de la machine.
  assert.equal(dateCourte('2026-12-27T12:00:00Z'), '27 déc. 2026');
});

test('FR-23 après la connexion, on revient au profil ou au classement demandé', () => {
  assert.equal(suiteSure('/profil'), '/profil');
  assert.equal(suiteSure('/classement'), '/classement');
  assert.equal(suiteSure('/profil/autre'), '/salon');
});
