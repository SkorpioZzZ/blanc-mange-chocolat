/**
 * Test de généricité (règle d'or du CLAUDE.md, section 2) : le code de
 * frameworks/ ne doit contenir aucun terme propre à l'application.
 * Recherche par mots entiers, sans tenir compte de la casse.
 *
 * Exclusions volontaires (faux positifs fréquents) :
 *   - « main » : balise HTML <main> et fichiers main.js ;
 *   - « round » : Math.round().
 * Elles sont retirées de la liste ; à revoir en équipe si besoin.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, dirname, relative, basename } from 'node:path';
import { fileURLToPath } from 'node:url';

const FRAMEWORKS_DIR = join(dirname(fileURLToPath(import.meta.url)), '..', '..');

const FORBIDDEN = [
  'cartes?', 'juges?', 'manches?', 'rooms?', 'joueurs?', 'scores?', 'parties',
  'cards?', 'judges?', 'hands?', 'players?', 'games?',
];
const pattern = new RegExp(`\\b(${FORBIDDEN.join('|')})\\b`, 'i');
const SCANNED = /\.(js|php|scss|md|json|html)$/;

function* walk(dir) {
  for (const name of readdirSync(dir)) {
    if (name === 'node_modules' || name === 'vendor' || name.startsWith('.')) continue;
    const path = join(dir, name);
    if (statSync(path).isDirectory()) yield* walk(path);
    else if (SCANNED.test(name)) yield path;
  }
}

test('JS-32 aucun terme métier dans frameworks/', () => {
  const offenders = [];
  for (const file of walk(FRAMEWORKS_DIR)) {
    // Les tests de généricité (celui-ci et GenericityTest.php du framework PHP)
    // contiennent la liste des termes interdits elle-même : on les ignore.
    if (/genericity/i.test(basename(file))) continue;
    readFileSync(file, 'utf8').split('\n').forEach((line, index) => {
      const match = line.match(pattern);
      if (match) offenders.push(`${relative(FRAMEWORKS_DIR, file)}:${index + 1} « ${match[0]} »`);
    });
  }
  assert.deepEqual(offenders, [], `Termes interdits trouvés :\n${offenders.join('\n')}`);
});
