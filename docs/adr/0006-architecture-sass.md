# ADR-0006 : Architecture du framework SASS

- Date : 28 décembre 2026
- Statut : brouillon (à relire par Alexandre et Aatish)
- Auteur : premier jet rédigé avec Claude (IA), à la demande d'Alexandre ; intègre la proposition d'Axel Dabadie (commentaire SKO-28 du 28 décembre 2026)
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

- Avantages : à spécificité égale, la règle chargée en dernier l'emporte : comme composants et utilitaires visent une seule classe, un utilitaire (`.u-mt-4`) passe devant un composant (`.c-button`). Ce n'est vrai que si l'on garde des sélecteurs à une classe : un sélecteur plus spécifique (`.c-panel .c-button`, un id) gagne quel que soit l'ordre ; colle à un framework, puisque les couches spécifiques à une page restent dans l'application.
- Inconvénients : moins connu que 7-1 ; il faut savoir expliquer pourquoi une règle va dans telle couche.

### 3. Proposition d'Axel : 7-1 adapté

Axel Dabadie a proposé le 28 décembre (commentaire de SKO-28) une architecture 7-1 avec `main.scss` comme point d'entrée, un `_index.scss` par dossier, `@use` et `@forward` sans `@import`, BEM avec des classes d'état `.is-selected` / `.has-error`, et des tokens repris d'un fichier `design-tokens.json` issu de ses maquettes Figma.

- Avantages : rangement lisible par fonctionnalité ; un dossier `pages/` par écran (connexion, salon, salle d'attente, partie, fin, profil) ; tokens alignés sur Figma.
- Inconvénients pour notre cas : elle décrit les styles **d'une application**, pas d'un framework générique. `pages/` et des composants comme `_player-list.scss` ou `_card.scss` contiennent des notions du jeu, interdites dans `frameworks/` ; ces styles ont leur place dans `game/front/`. `vendors/` reste vide, faute de dépendance tierce. Elle arrive après le code : le framework ITCSS est déjà écrit, fusionné (PR #5) et utilisé par le front.

### 4. Tokens : variables SASS seules, ou propriétés CSS

- Variables SASS seules (`$color-primary`) : simple, mais la valeur est figée à la compilation, donc changer de thème demande deux feuilles de styles.
- Propriétés CSS (`--ui-color-primary`) générées depuis des maps SASS : le thème change en JavaScript en modifiant un attribut, sans recompiler. Limite : `var()` ne marche pas dans une media query, donc les points de rupture restent des variables SASS.

## Décision

Nous gardons ITCSS pour le framework, et la proposition d'Axel est reprise là où elle s'applique : rangement de `game/front/` par écran, et charte.

- **Rangement ITCSS simplifié**, chargé dans cet ordre par `framework.scss` : `abstracts` (outils sans CSS produit), `themes`, `base`, `layout`, `components`, `utilities`.
- **BEM avec un préfixe de couche** : `l-` pour la mise en page (`.l-grid`), `c-` pour les composants (`.c-button--danger`), `u-` pour les utilitaires (`.u-mt-4`). Les états passent par les attributs ARIA (`aria-invalid`, `aria-busy`, `disabled`) plutôt que par une classe, pour que le style suive ce que lisent les lecteurs d'écran.
- **Tokens en deux niveaux** : une `$palette` de couleurs brutes, puis des couleurs **sémantiques** par thème (`primary`, `danger`, `surface`…). Les composants n'utilisent que le second niveau, via des fonctions (`color()`, `space()`, `token()`) qui renvoient une propriété CSS. Une clé inconnue arrête la compilation.
- **Surcharge par l'application** : le jeu charge le framework avec `@use … with (...)` et ne passe que les valeurs qu'il change (`$palette-overrides`, `$theme-overrides`, `$token-overrides`, `$prefix`).
- **Repris de la proposition d'Axel**, déjà vrai dans notre code : modules `@use` et `@forward` uniquement (aucun `@import`), `_index.scss` par dossier, un seul niveau d'élément BEM (`.c-panel__title`, jamais `.c-panel__title__icon`).
- **Thèmes** : attribut `data-theme` sur `<html>`, sinon préférence du système, sinon thème clair.

## Conséquences

- Le jeu garde ses propres styles dans `game/front/` et ne modifie jamais `frameworks/sass/`. Un composant propre au jeu s'écrit avec les fonctions et mixins du framework, jamais avec une valeur brute.
- Le nom « card » est évité dans le framework (règle de généricité) : le composant s'appelle `c-panel`.
- Le CSS se compile avec Dart Sass, seul outil autorisé ; le dossier `dist/` n'est pas versionné.
- La palette actuelle est provisoire. La charte retenue (maquettes SKO-26, ou les valeurs du `design-tokens.json` d'Axel) se passe en surcharge avec `@use … with`, sans toucher au framework ; il faudra ensuite revérifier les contrastes indiqués dans le README.
- Les styles propres à chaque écran du jeu peuvent suivre le découpage par page proposé par Axel, dans `game/front/`.
- Coût : des noms de classes plus longs dans le HTML, et une règle de couche à respecter en relecture de code.
