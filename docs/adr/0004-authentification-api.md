# ADR-0004 : Authentification de l'API

- Date : 18 décembre 2026
- Statut : brouillon (à relire et reformuler par Alexandre)
- Auteur : Alexandre (premier jet rédigé avec Claude, IA)
- Ticket : SKO-27

## Contexte

Le sujet impose des comptes joueurs (inscription, connexion, déconnexion), des mots de passe hachés avec `password_hash`, des **jetons d'authentification à durée limitée** et un contrôle des droits sur chaque action de jeu. L'authentification doit être prise en charge par le framework PHP, sans bibliothèque tierce.

Points propres à notre jeu :

- le front est une application JavaScript qui appelle l'API en JSON, sans rechargement de page ;
- chaque joueur interroge l'API toutes les secondes pendant une partie (ADR-0001), donc la vérification de l'identité doit rester légère et ne pas bloquer les requêtes parallèles ;
- un joueur doit pouvoir se déconnecter vraiment : son jeton ne doit plus marcher ensuite.

## Options étudiées

### 1. Session PHP avec cookie (`session_start()`)

- Avantages : intégré à PHP, rien à coder pour stocker la session.
- Inconvénients : un cookie envoyé automatiquement par le navigateur expose aux attaques CSRF, donc il faut en plus un jeton anti-CSRF ; par défaut, PHP verrouille le fichier de session pendant toute la requête, donc les requêtes d'un même joueur passent une par une (gênant avec l'interrogation chaque seconde) ; peu d'intérêt pédagogique pour un framework « maison ».

### 2. Jeton signé (JWT)

Le serveur signe un jeton qui contient l'identifiant du joueur et sa date d'expiration ; il vérifie la signature sans lire la base.

- Avantages : pas de lecture en base à chaque requête ; format standard.
- Inconvénients : sans bibliothèque, il faut coder soi-même l'encodage et la signature HMAC, avec des pièges connus (algorithme `none`, comparaison de signature non constante) ; un jeton reste valide jusqu'à son expiration, même après déconnexion, sauf à tenir une liste noire en base (ce qui annule l'avantage).

### 3. Jeton opaque stocké en base

À la connexion, le serveur tire un jeton aléatoire, en garde une empreinte en base avec une date d'expiration, et l'envoie au client. Le client le renvoie dans l'en-tête `Authorization: Bearer <jeton>`.

- Avantages : peu de code et facile à expliquer ; déconnexion immédiate (on supprime la ligne) ; si la base fuit, les empreintes ne permettent pas de se connecter.
- Inconvénients : une lecture en base à chaque requête authentifiée (une requête indexée, acceptable à notre échelle) ; le front doit stocker le jeton lui-même.

## Décision

Nous retenons l'**option 3, jeton opaque stocké en base**.

Le code est dans `Framework\Auth` (branche `feat/php-middleware-auth`) :

- **Mots de passe** (`PasswordHasher`) : `password_hash($motDePasse, PASSWORD_DEFAULT)` à l'inscription, `password_verify()` à la connexion, `password_needs_rehash()` pour mettre à jour un ancien hachage. Un mot de passe de plus de 72 octets est refusé, car l'algorithme actuel (bcrypt) ignorerait la suite sans prévenir. Les mots de passe ne sont jamais renvoyés par l'API.
- **Connexion** (`Authenticator`) : même erreur 401 `INVALID_CREDENTIALS` que le compte existe ou non. Si le compte n'existe pas, on vérifie quand même un hachage factice, pour que le temps de réponse ne révèle pas quels pseudos existent.
- **Jeton** (`TokenService`) : `bin2hex(random_bytes(32))`, envoyé une seule fois au client. En base (table `auth_token`), on ne stocke que son empreinte SHA-256, l'identifiant du compte et la date d'expiration.
- **Durée de vie** : 8 heures par défaut (une soirée de jeu), configurable. Expiration fixe : le jeton n'est pas prolongé à chaque requête.
- **Vérification** (`AuthMiddleware`) : lit l'en-tête `Authorization`, retrouve l'empreinte non expirée et place l'identifiant dans l'attribut de requête `auth.user_id` ; sinon 401 au format d'erreur unique.
- **Généricité** : le framework définit des interfaces (`TokenStore`, `UserStore`) et ne parle que d'« utilisateurs ». Le jeu fournit l'implémentation de `UserStore` ; `DatabaseTokenStore` est l'implémentation par défaut de `TokenStore`.
- **Déconnexion** : suppression de la ligne du jeton.
- **Droits** : être membre de la room, être le juge… sont vérifiés par le jeu sur chaque action, en plus de l'authentification (403 sinon).
- **CSRF** : pas de protection dédiée, car le jeton n'est pas dans un cookie, donc le navigateur ne l'envoie jamais tout seul. En plus, le framework exige `Content-Type: application/json` sur POST, PUT et PATCH (415 sinon), ce qu'un formulaire HTML d'un autre site ne peut pas envoyer sans vérification CORS préalable.

**Risque assumé** : un jeton lisible par le JavaScript peut être volé par une faille XSS. D'où l'échappement systématique des données dans le framework JS, et le stockage du jeton en mémoire ou dans `sessionStorage` (effacé à la fermeture de l'onglet) plutôt que dans `localStorage`.

**Stockage côté front (SKO-32, 28 décembre 2026) : `sessionStorage`.** En mémoire seule, un simple rechargement déconnecterait le joueur, et un invité, qui n'a pas de mot de passe, perdrait définitivement son compte et sa place dans la partie. Le risque XSS reste réel ; il est réduit par trois protections : aucun `innerHTML` dans le framework, une règle CSP (`script-src` limité à notre serveur, dans `game/front/index.html`) et l'expiration au bout de 8 h.

## Conséquences

- Une table `auth_token` (empreinte unique et indexée, compte, date d'expiration) dans les migrations ; les jetons expirés sont supprimés régulièrement (commande CLI ou à la connexion).
- Le client HTTP du framework JS ajoute l'en-tête `Authorization` et renvoie vers la connexion sur une réponse 401.
- La limitation du débit du framework (`RateLimitMiddleware`, fenêtre fixe stockée en fichiers verrouillés par `flock`) doit être appliquée avec une limite plus stricte sur la connexion et l'inscription (proposition : 5 essais par minute), contre les essais de mots de passe en série.
- Évolution possible : passer à un cookie `HttpOnly` avec jeton anti-CSRF, sans changer le stockage en base.
