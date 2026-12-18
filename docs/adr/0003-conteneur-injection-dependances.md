# ADR-0003 : Conteneur d'injection de dépendances du framework PHP

- Date : 18 décembre 2026
- Statut : brouillon (à relire et reformuler par Alexandre)
- Auteur : Alexandre (premier jet rédigé avec Claude, IA)
- Ticket : SKO-27

## Contexte

Une classe a souvent besoin d'autres objets pour travailler : un contrôleur a besoin d'un service, qui a besoin d'un repository, qui a besoin de la `Database`. Deux façons de les obtenir :

- la classe les crée elle-même (`new Database(...)` à l'intérieur) : simple, mais la classe devient impossible à tester sans vraie base, et changer une dépendance oblige à modifier toutes les classes qui la créent ;
- on les lui **donne** par son constructeur : c'est l'injection de dépendances. Il faut alors quelqu'un qui construit les objets dans le bon ordre.

Le sujet (B1) impose un conteneur d'injection de dépendances avec **résolution automatique par l'API Reflection**. Le framework ne doit rien savoir du jeu, et il doit pouvoir être expliqué ligne par ligne devant le jury.

## Options étudiées

### 1. Câblage à la main, sans conteneur

On écrit tous les `new` dans `index.php`.

- Avantages : aucun code magique, tout est visible.
- Inconvénients : ne répond pas au sujet ; le fichier grossit à chaque nouvelle classe.

### 2. Localisateur de services

Les classes demandent elles-mêmes leurs dépendances : `$container->get(Database::class)` au milieu du code.

- Avantages : simple à écrire.
- Inconvénients : les dépendances sont cachées dans le code au lieu d'être visibles dans le constructeur ; chaque classe dépend du conteneur. C'est souvent considéré comme un anti-patron.

### 3. Conteneur avec autowiring par Reflection

Le conteneur lit le constructeur de la classe demandée avec `ReflectionClass`, regarde le type de chaque paramètre, construit ces dépendances (récursivement), puis la classe.

- Avantages : répond au sujet ; les dépendances restent visibles dans les constructeurs ; ajouter une classe ne demande aucune configuration si ses paramètres sont des classes.
- Inconvénients : un peu de « magie » à savoir expliquer ; Reflection a un coût (faible à notre échelle) ; ne sait pas deviner une interface ou une valeur simple (`string $dsn`).

## Décision

Nous retenons l'**option 3** : un conteneur maison, `Framework\Container\Container`, avec ces règles.

- **Autowiring** : pour une classe concrète, le conteneur lit les paramètres typés du constructeur avec `ReflectionClass` et les résout un par un. Un paramètre avec valeur par défaut et sans type résolvable reçoit sa valeur par défaut.
- **Liaisons explicites** pour ce que Reflection ne peut pas deviner : une interface vers sa classe (`bind(Interface::class, Classe::class)`), ou une fabrique (fonction anonyme) pour un objet qui demande des valeurs simples, comme `Database` avec la configuration `.env` : `set` pour un service partagé, `factory` pour une nouvelle instance à chaque appel, `instance` pour un objet déjà construit. On récupère un objet avec `get(Classe::class)`.
- **Une seule instance par requête** pour chaque service : la même `Database` est partagée par tous les repositories, donc une seule connexion.
- **Dépendance circulaire détectée** (A demande B qui demande A) : `ContainerException` avec la chaîne complète, au lieu d'une boucle infinie.
- Seule l'injection **par constructeur** est prise en charge : pas d'injection par propriété ni d'attributs.
- Le routeur demande au conteneur les contrôleurs déclarés sous la forme `[Classe::class, 'méthode']`, ainsi que les middlewares donnés par leur nom de classe : ils reçoivent leurs services sans les créer.

> Noms vérifiés dans la branche `feat/php-middleware-auth` (`frameworks/php/src/Container/`). À revérifier une fois fusionnée.

## Conséquences

- Les classes du jeu déclarent leurs dépendances dans leur constructeur et ne font pas de `new` sur un service.
- Les tests peuvent remplacer une dépendance par une fausse (ex. un faux repository) avec une liaison.
- La configuration se limite aux interfaces et aux objets qui demandent des valeurs simples, regroupés dans un seul fichier de l'application.
- Patrons de conception à documenter dans le code : Injection de dépendances, Factory (les fabriques), Singleton par conteneur (une instance partagée, sans la classe Singleton classique).
- Le conteneur fait partie du « cœur » que chaque étudiant doit savoir expliquer à l'oral (sujet, section Q3).
