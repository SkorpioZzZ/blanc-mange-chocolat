# Blanc Mangé Chocolat

Projet semestriel PS1 3A (Decode) : jeu de cartes d'humour multijoueur, construit sur trois frameworks maison (PHP API, JavaScript, SASS).

## Lancer le projet

Prérequis : Docker et Docker Compose.

```bash
cp .env.example .env        # puis changer au moins DB_PASSWORD
docker compose up --build
```

| Service | Adresse | Rôle |
|---|---|---|
| front | http://localhost:8080 | fichiers statiques du jeu (nginx) |
| api | http://localhost:8000 | API PHP 8.4 (serveur intégré de PHP) |
| db | 127.0.0.1:5432 | PostgreSQL 18 |

Vérification rapide : `curl http://localhost:8000/api/health` doit renvoyer `{"status":"ok", ...}`.

Au démarrage, le service `migrate` applique les migrations SQL (`game/api/database/migrations/`) avant de lancer l'API.
Données de démonstration (60 joueurs, 1 000 parties terminées, environ 30 s) : `docker compose run --rm migrate seed`.
Modèle de données : `docs/modele-donnees.md`.

Outils internes no code (n8n, modération, fausse boîte mail) : `docker compose --profile n8n up --build`, après avoir rempli les secrets de `.env`. Voir `docs/no-code.md`.

Tests :

```bash
docker compose exec api php frameworks/php/tests/run.php   # framework PHP
docker compose exec api php game/api/tests/run.php         # API du jeu, sur une base séparée <DB_NAME>_test
```

Les tests de l'API du jeu créent et vident leur propre base (`bmc_test` par défaut) : la base de développement n'est jamais touchée.

Arrêter : `docker compose down`. Effacer aussi la base : `docker compose down -v` (supprime le volume, donc toutes les données).

## Arborescence

```
frameworks/php   framework API (aucune notion du jeu)
frameworks/js    framework front (aucune notion du jeu)
frameworks/sass  framework de styles (aucune notion du jeu)
game/api         application PHP du jeu
game/front       application JS du jeu
no-code/n8n      workflows n8n et leur import (outils internes)
demo-app/        mini-application qui prouve la généricité des frameworks
docs/adr         décisions d'architecture
docs/ai-journal  journal des sessions IA
docker/          images et configuration de l'environnement de développement
```

## Règles de contribution

Voir `CLAUDE.md` (stack imposée, workflow Git, décisions de l'équipe). En bref : une branche par tâche, Conventional Commits, PR relue par un autre membre, aucun secret dans le dépôt.
