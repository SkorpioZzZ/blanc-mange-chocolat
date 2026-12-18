/**
 * props.js — validation des props d'un composant.
 *
 * PROVISOIRE : le sujet demande de valider les props avec notre type_checker
 * (v3 minimum, issu du TP). Ce vérificateur minimal sert en attendant que le
 * type_checker soit intégré au dépôt ; il suffira alors de remplacer le corps
 * de checkProps() par un appel au type_checker, sans toucher aux composants.
 *
 * Schéma déclaré sur la classe du composant :
 *
 *   static props = {
 *     label: { type: 'string', required: true },
 *     count: 'number',          // forme courte = facultatif
 *     onClick: 'function',
 *     items: 'array',
 *     date: Date,               // une classe = test instanceof
 *   };
 */

/**
 * Vérifie qu'une valeur correspond au type attendu.
 * @param {unknown} value
 * @param {string|Function} expected
 */
function matchesType(value, expected) {
  if (typeof expected === 'function') return value instanceof expected;
  if (expected === 'array') return Array.isArray(value);
  if (expected === 'object') return value !== null && typeof value === 'object' && !Array.isArray(value);
  if (expected === 'any') return true;
  return typeof value === expected; // 'string', 'number', 'boolean', 'function'
}

/**
 * Lève une TypeError si les props ne respectent pas le schéma du composant.
 * Ne fait rien si le composant ne déclare pas de schéma.
 *
 * @param {Function} ComponentClass classe du composant (pour le message d'erreur)
 * @param {object} props
 */
export function checkProps(ComponentClass, props) {
  const schema = ComponentClass.props;
  if (!schema) return;

  for (const [name, rule] of Object.entries(schema)) {
    const { type, required = false } = typeof rule === 'object' ? rule : { type: rule };
    const value = props[name];

    if (value === undefined || value === null) {
      if (required) {
        throw new TypeError(`${ComponentClass.name} : la prop « ${name} » est obligatoire.`);
      }
      continue;
    }

    if (!matchesType(value, type)) {
      const expected = typeof type === 'function' ? type.name : type;
      throw new TypeError(
        `${ComponentClass.name} : la prop « ${name} » doit être de type ${expected}, reçu ${typeof value}.`,
      );
    }
  }
}
