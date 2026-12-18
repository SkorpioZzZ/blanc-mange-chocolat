# Changelog — framework SASS

Format : [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/), versions [SemVer](https://semver.org/lang/fr/).

## [Non publié]

### Ajouté
- Architecture en couches (abstracts, themes, base, layout, components, utilities).
- Tokens en maps SASS (palette, couleurs sémantiques par thème, typographie, espacements, rayons, ombres, durées, points de rupture) exposés en propriétés CSS `--ui-*`, surchargeables par l'application.
- 5 fonctions (`rem`, `token`, `space`, `color`, `breakpoint`) et 7 mixins (`breakpoint-up`, `breakpoint-down`, `focus-ring`, `visually-hidden`, `motion-safe`, `touch-target`, `custom-properties`).
- Thèmes clair et sombre (préférence système + attribut `data-theme`), prise en compte de `prefers-reduced-motion`.
- Grille responsive 12 colonnes, conteneur, empilement (`l-stack`, `l-cluster`).
- 12 composants : bouton, champ, choix (case/radio), panneau, liste, avatar, badge, onglets, notification, barre de progression, minuteur, modale.
- Tokens `warning`, `on-warning`, `on-success` et échelle `z` (ordre d'empilement).
- Utilitaires générés par boucles (espacements, affichage, alignement, couleurs).
- Guide de style `docs/styleguide.html`.
