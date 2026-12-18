# Framework SASS

Framework de styles maison, **générique** : il ne contient aucune notion propre à l'application qui l'utilise. Écrit pour Dart Sass, sans aucun framework CSS tiers.

## Compiler

Le seul outil nécessaire est le compilateur **Dart Sass** (autorisé par le sujet). Deux façons de l'obtenir :

- **Avec Node.js** (rien à installer dans le projet) :

  ```bash
  # depuis la racine du dépôt
  npx sass@2.1.0 frameworks/sass/framework.scss frameworks/sass/dist/framework.css
  ```

- **Sans Node.js** : télécharger l'exécutable autonome sur la page des versions de Dart Sass (github.com/sass/dart-sass/releases), puis lancer `sass` avec les mêmes arguments.

Options utiles :

| Option | Effet |
|---|---|
| `--watch` | recompile à chaque modification d'un fichier `.scss` |
| `--style=compressed` | CSS minifié (pour la mise en production) |
| `--no-source-map` | pas de fichier `.map` |

Testé avec Dart Sass **1.109.0** et **2.1.0** (résultat identique, aucun avertissement). Le dossier `dist/` est ignoré par Git : le CSS se régénère.

Voir le résultat : compiler, puis ouvrir `frameworks/sass/docs/styleguide.html` dans un navigateur (bouton « Thème sombre » en haut à droite).

## Architecture

Inspirée d'**ITCSS** (couches de la plus générale à la plus spécifique) et simplifiée par rapport au 7-1 : les dossiers `pages/` et `vendors/` du 7-1 n'ont pas de sens dans un framework (les pages appartiennent à l'application, et il n'y a aucune dépendance tierce).

```
framework.scss      point d'entrée : charge les couches dans l'ordre
abstracts/          outils Sass, ne produisent AUCUN CSS
  _config.scss        préfixe des variables CSS, taille racine
  _tokens.scss        tous les tokens de design (source de vérité)
  _functions.scss     rem(), token(), space(), color(), breakpoint()
  _mixins.scss        breakpoint-up/down, focus-ring, visually-hidden…
themes/             tokens → propriétés CSS (:root), thèmes clair/sombre
base/               éléments HTML sans classe : reset, typographie, accessibilité
layout/             mise en page : .l-container, .l-grid, .l-stack, .l-cluster
components/         12 composants BEM (.c-button, .c-modal…), voir ci-dessous
utilities/          classes à usage unique : .u-mt-4, .u-display-none…
docs/styleguide.html guide de style
```

Pourquoi cet ordre : chaque couche ne surcharge que les précédentes. Un utilitaire (`u-`) gagne toujours sur un composant, un composant sur un élément HTML brut. On évite ainsi la course à la spécificité.

## Convention de nommage

**BEM** avec un préfixe de couche :

| Préfixe | Couche | Exemple |
|---|---|---|
| `l-` | mise en page | `.l-grid__item--md-6` |
| `c-` | composant | `.c-panel__title`, `.c-button--danger` |
| `u-` | utilitaire | `.u-mt-4` |

`bloc__element--modificateur` : `.c-panel` (bloc), `.c-panel__footer` (élément), `.c-panel--elevated` (variante). Les **états** passent par les attributs ARIA quand ils existent (`aria-invalid`, `aria-busy`, `aria-disabled`, `disabled`) plutôt que par une classe : le style suit la sémantique lue par les lecteurs d'écran.

## Tokens

Les composants n'écrivent **jamais** de valeur brute (`#3b54d4`, `16px`). Ils appellent une fonction qui renvoie une propriété CSS :

```scss
.c-exemple {
  padding: space(4);                 // var(--ui-space-4)
  border-radius: token('radius', 'md'); // var(--ui-radius-md)
  color: color('primary');           // var(--ui-color-primary), change avec le thème
}
```

Une clé inexistante arrête la compilation avec un message qui liste les clés valides.

Deux niveaux de couleurs :

1. `$palette` : couleurs brutes, sans signification (`brand-600`, `neutral-900`…) ;
2. `$themes` : couleurs **sémantiques** par thème (`bg`, `surface`, `text`, `primary`, `danger`, `focus`…). Un composant n'utilise que ce niveau.

Les points de rupture restent des variables Sass : `var()` ne fonctionne pas dans une media query.

### Changer la charte sans toucher au framework

L'application passe ses surcharges au chargement. Seules les clés données changent, le reste garde sa valeur par défaut :

```scss
// feuille de styles de l'application (exemple)
@use '../../../frameworks/sass/framework' as ui with (
  $prefix: 'ui',
  $palette-overrides: ('brand-600': #8a3ffc, 'brand-700': #6929c4),
  $theme-overrides: ('dark': ('primary': #be95ff)),
  $token-overrides: ('radius': ('md': 0.75rem)),
);

// les fonctions et mixins restent utilisables pour les styles propres à l'application
.ma-zone { padding: ui.space(6); }
```

⚠️ La palette actuelle est **provisoire** en attendant la charte graphique.

## Thèmes

Ordre de priorité : attribut `data-theme="dark"` ou `"light"` sur `<html>` (choix de l'utilisateur) > préférence du système > thème clair. Changer de thème = changer cet attribut en JavaScript ; aucun CSS n'est recompilé. L'attribut fonctionne aussi sur un sous-bloc.

## Accessibilité

- Contrastes vérifiés (WCAG 2.1) pour les deux thèmes : texte ≥ 4,5:1 (minimum mesuré : 5,31:1, `primary` sur `surface-alt` en clair), bord des champs et focus ≥ 3:1 (minimum : 3,67:1, `border-strong` en sombre). À revérifier quand la charte remplacera la palette.
- Focus toujours visible au clavier (`:focus-visible`, `outline` de 3 px, conservé en mode contraste élevé).
- Cibles d'au moins 44 × 44 px (boutons, champs), même en taille `--sm`.
- Erreur de champ jamais portée par la couleur seule : bordure épaissie + message texte précédé de ⚠.
- `prefers-reduced-motion` : les durées `--ui-duration-*` passent à 0, plus un filet de sécurité global.
- `.u-visually-hidden` (texte pour lecteurs d'écran) et `.u-skip-link` (lien d'évitement).

## Référence rapide

**Fonctions (5)** : `rem($px)`, `token($categorie, $cle)`, `space($cle)`, `color($cle)`, `breakpoint($nom)`.

**Mixins (7)** : `breakpoint-up($nom)`, `breakpoint-down($nom)`, `focus-ring`, `visually-hidden`, `motion-safe`, `touch-target`, `custom-properties($map, $categorie)`.

**Points de rupture** : `sm` 576 px, `md` 768 px, `lg` 1024 px, `xl` 1280 px (mobile first).

**Composants (12)** :

| Composant | Classe | Points clés |
|---|---|---|
| Bouton | `.c-button` | variantes secondary/ghost/danger, tailles, `aria-busy` pendant un envoi |
| Champ | `.c-field` | libellé, aide, erreur liée à `aria-invalid` |
| Choix | `.c-choice`, `.c-choice-group` | case à cocher et radio natives, `fieldset` + `legend` |
| Panneau | `.c-panel` | en-tête, corps, pied ; `--elevated`, `--interactive` |
| Liste | `.c-list` | élément courant via `aria-current`, `--divided` |
| Avatar | `.c-avatar`, `.c-avatar-group` | image ou initiales, 3 tailles, pastille d'état |
| Badge | `.c-badge` | 4 variantes de couleur + neutre |
| Onglets | `.c-tabs` | motif ARIA tabs (`aria-selected`), clavier géré par le JS |
| Notification | `.c-notification`, `.c-notification-stack` | 4 variantes avec symbole, pile en région live |
| Barre de progression | `.c-progress` | `<progress>` natif |
| Minuteur | `.c-timer` | anneau piloté par `--c-timer-progress` (1 → 0), `--warning`, `--critical` |
| Modale | `.c-modal` | `<dialog>` natif : focus piégé, Échap, retour du focus |

Chaque fichier de `components/` commence par un exemple de HTML à copier.

**Grille** : `.l-grid` + `.l-grid__item--{1..12}` et `.l-grid__item--{sm|md|lg|xl}-{1..12}` ; variante `.l-grid--auto` (colonnes automatiques, largeur minimale réglable par `--l-grid-min`).

## Reste à faire (sujet B5)

- Confronter les 12 composants à l'inventaire des maquettes (A4) et ajuster.
- Le JavaScript des composants interactifs (onglets, modale, minuteur, notifications) appartient au framework JS : le guide de style n'en contient qu'une version de démonstration.
- Remplacer la palette provisoire par la charte, puis revérifier les contrastes.
- Tester sur téléphone et ordinateur réels.
- Test de généricité : `docs/styleguide.html` contient la balise `<main>` (nécessaire à l'accessibilité). Le test doit ignorer les balises HTML ou ne scanner que les `.scss`.
