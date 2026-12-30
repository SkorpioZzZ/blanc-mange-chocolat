/**
 * Enregistre un objet dans un fichier JSON sur l'ordinateur du joueur.
 *
 * Pourquoi pas un simple lien vers l'API ? Un lien n'envoie pas l'en-tête Authorization, donc
 * pas le jeton : l'API répondrait 401. Mettre le jeton dans l'adresse le laisserait dans
 * l'historique du navigateur. On récupère donc les données avec le client HTTP, puis on
 * fabrique le fichier ici, dans la page.
 */
export function telechargerJson(donnees, nomFichier) {
  // Blob = un fichier en mémoire. « null, 2 » indente le JSON pour qu'il soit lisible.
  const fichier = new Blob([JSON.stringify(donnees, null, 2)], { type: 'application/json' });
  const adresse = URL.createObjectURL(fichier); // adresse « blob:… », valable dans cet onglet seulement
  const lien = document.createElement('a');
  lien.href = adresse;
  lien.download = nomFichier; // enregistrer au lieu d'ouvrir
  document.body.append(lien); // un lien hors de la page n'est pas cliquable dans tous les navigateurs
  lien.click();
  lien.remove();
  // Libère la mémoire. Un peu plus tard : le navigateur doit avoir eu le temps de lire le fichier.
  setTimeout(() => URL.revokeObjectURL(adresse), 10_000);
}
