# ADR-0005 : Architecture du framework SASS

- Date : 28 décembre 2026
- Statut : brouillon (à relire par Axel, titulaire du ticket, et par Alexandre)
- Auteur : premier jet rédigé avec Claude (IA), à la demande d'Alexandre
- Ticket : SKO-28

## Contexte

Le sujet (B5) impose un framework SASS maison : architecture **7-1 ou ITCSS**, nommage **BEM**, tokens en maps SASS exposés en propriétés CSS, au moins 5 mixins et 3 fonctions, une grille, 12 composants, thèmes clair et sombre, `prefers-reduced-motion` et un guide de style. Aucun framework CSS tiers n'est permis.

Comme les autres frameworks, il ne doit rien savoir du jeu : le jeu doit pouvoir changer la charte graphique sans modifier le code du framework.

Trois questions à trancher : comment ranger les fichiers, comment nommer les classes, comment rendre les tokens (couleurs, espacements…) modifiables.

## Options étudiées

### 1. Rangement : 7-1

Sept dossiers (`abstracts`, `vendors`, `base`, `layout`, `components`, `pages`, `themes`) et un fichier principal.

- Avantages : très connu, beaucoup d'exemples.
- Inconvénients : pensé pour un site, pas pour un framework. `pages/` appartient à l'application et `vendors/` n'a pas de sens sans dépendance tierce. L'ordre de chargement n'est pas une règle de la méthode.

### 2. Rangement : ITCSS

Des couches de la plus générale à la plus spécifique ; chaque couche ne surcharge que les précédentes.

- Avantages : l'ordre de chargement règle les conflits de spécificité (un utilitaire gagne toujours sur un composant) ; colle à un framework, puisque les couches spécifiques à une page restent dans l'application.
- Inconvénients : moins connu que 7-1 ; il faut savoir expliquer pourquoi une règle va dans telle couche.

### 3. Tokens : variables SASS seules, ou propriétés CSS

- Variables SASS seules (`$color-primary`) : simple, mais la valeur est figée à la compilation, donc changer de thème demande deux feuilles de styles.
- Propriétés CSS (`--ui-color-primary`) générées depuis des maps SASS : le thème change en JavaScript en modifiant un attribut, sans recompiler. Limite : `var()` ne marche pas dans une media query, donc les points de rupture restent des variables SASS.

## Décision

- **Rangement ITCSS simplifié**, chargé dans cet ordre par `framework.scss` : `abstracts` (outils sans CSS produit), `themes`, `base`, `layout`, `components`, `utilities`.
- **BEM avec un préfixe de couche** : `l-` pour la mise en page (`.l-grid`), `c-` pour les composants (`.c-button--danger`), `u-` pour les utilitaires (`.u-mt-4`). Les états passent par les attributs ARIA (`aria-invalid`, `aria-busy`, `disabled`) plutôt que par une classe, pour que le style suive ce que lisent les lecteurs d'écran.
- **Tokens en deux niveaux** : une `$palette` de couleurs brutes, puis des couleurs **sémantiques** par thème (`primary`, `danger`, `surface`…). Les composants n'utilisent que le second niveau, via des fonctions (`color()`, `space()`, `token()`) qui renvoient une propriété CSS. Une clé inconnue arrête la compilation.
- **Surcharge par l'application** : le jeu charge le framework avec `@use … with (...)` et ne passe que les valeurs qu'il change (`$palette-overrides`, `$theme-overrides`, `$token-overrides`, `$prefix`).
- **Thèmes** : attribut `data-theme` sur `<html>`, sinon préférence du système, sinon thème clair.

## Conséquences

- Le jeu garde ses propres styles dans `game/front/` et ne modifie jamais `frameworks/sass/`. Un composant propre au jeu s'écrit avec les fonctions et mixins du framework, jamais avec une valeur brute.
- Le nom « card » est évité dans le framework (règle de généricité) : le composant s'appelle `c-panel`.
- Le CSS se compile avec Dart Sass, seul outil autorisé ; le dossier `dist/` n'est pas versionné.
- La palette actuelle est provisoire : quand la charte d'Axel (SKO-26) sera prête, il suffira de la passer en surcharge, puis de revérifier les contrastes indiqués dans le README.
- Coût : des noms de classes plus longs dans le HTML, et une règle de couche à respecter en relecture de code.
