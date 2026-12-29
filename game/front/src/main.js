/** Point d'entrée : assemble les pièces et affiche l'application. */
import { h, render } from './framework.js';
import { App } from './App.js';
import { brancher } from './navigation.js';
import { routeur } from './routeur.js';
import { session } from './services.js';

brancher(routeur);

// Session fermée (déconnexion ou jeton expiré) : retour à la connexion, quelle que soit la page.
session.select((etat) => etat.token, (token) => {
  if (token === null) {
    routeur.navigate(`/connexion?suite=${encodeURIComponent(location.pathname)}`, { replace: true });
  }
});

routeur.start(); // lit l'adresse affichée, avant le premier rendu
render(h(App, { routeur }), document.getElementById('app'));
