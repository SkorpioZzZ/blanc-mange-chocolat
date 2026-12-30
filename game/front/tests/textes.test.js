import { test } from 'node:test';
import assert from 'node:assert/strict';
import { HttpError } from '../src/framework.js';
import { erreurChat, erreursParChamp, messageErreur, phraseAttente, texteFin } from '../src/textes.js';

const room = (...joueurs) => ({
  hoteId: 1,
  participants: joueurs.map(([pseudo, pret], i) => ({ joueur: { id: i + 1, pseudo }, pret })),
});

test('FR-06 la fin de partie s’accorde au singulier et au pluriel', () => {
  assert.equal(texteFin({ finType: 'manches', finValeur: 8 }), '8 manches');
  assert.equal(texteFin({ finType: 'points', finValeur: 1 }), '1 point');
});

test('FR-07 sous 3 joueurs, la phrase dit combien il en manque', () => {
  assert.equal(phraseAttente(room(['Lina', true]), 1), 'Encore 2 joueurs à attendre : il faut être 3 pour lancer.');
});

test('FR-08 la phrase nomme les joueurs pas prêts', () => {
  assert.equal(
    phraseAttente(room(['Lina', true], ['Noah', true], ['Enzo', false]), 1),
    'Encore 1 joueur à attendre : Enzo n’est pas prêt.',
  );
  assert.equal(
    phraseAttente(room(['Lina', false], ['Noah', false], ['Enzo', false]), 1),
    'Encore 3 joueurs à attendre : Lina, Noah et Enzo ne sont pas prêts.',
  );
});

test('FR-09 quand tous sont prêts, l’hôte et les autres lisent une phrase différente', () => {
  const prete = room(['Lina', true], ['Noah', true], ['Enzo', true]);
  assert.match(phraseAttente(prete, 1), /tu peux lancer/);
  assert.match(phraseAttente(prete, 2), /Lina va lancer/);
});

test('FR-10 chaque sorte d’erreur donne une phrase compréhensible', () => {
  const http = (status, code) => new HttpError('http', 'message de l’API', { status, code });
  assert.match(messageErreur(new HttpError('network', 'x')), /injoignable/);
  assert.match(messageErreur(http(429, 'TOO_MANY_REQUESTS')), /Attends/);
  assert.match(messageErreur(http(409, 'ROOM_FULL')), /complète/);
  assert.equal(messageErreur(http(409, 'CODE_INCONNU')), 'message de l’API');
  assert.doesNotMatch(messageErreur(http(500, 'INTERNAL')), /API/);
});

test('FR-11 les erreurs de validation sont rangées par champ', () => {
  const erreur = new HttpError('http', 'x', {
    status: 422,
    details: { fields: { nom: ['doit contenir 3 caractères', 'autre'], finValeur: ['est obligatoire'] } },
  });
  assert.deepEqual(erreursParChamp(erreur), { nom: 'Doit contenir 3 caractères', finValeur: 'Est obligatoire' });
  assert.deepEqual(erreursParChamp(new HttpError('network', 'x')), {});
});

test('FR-13 chat : écrire trop vite dit combien de secondes attendre', () => {
  const trop = (details) => new HttpError('http', 'x', { status: 429, code: 'TOO_MANY_REQUESTS', details });
  assert.equal(erreurChat(trop({ retry_after: 4 })), 'Tu écris trop vite. Réessaie dans 4 s.');
  assert.match(erreurChat(trop(null)), /Attends/); // sans délai connu, phrase générale
});
