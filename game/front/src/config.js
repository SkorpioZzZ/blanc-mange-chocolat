/**
 * Adresse de l'API.
 *
 * On reprend le nom de la machine affiché dans la barre d'adresse : « localhost » sur
 * l'ordinateur, ou son adresse IP depuis un téléphone du même réseau (dans ce cas, ajouter
 * aussi http://<ip>:8080 à CORS_ALLOWED_ORIGINS dans .env).
 * Si API_PORT change dans .env, changer 8000 ici ET dans la règle CSP d'index.html.
 */
export const API_URL = `${location.protocol}//${location.hostname}:8000/api`;
