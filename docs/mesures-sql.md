# Mesures SQL avant / après (SKO-50)

Quatre lectures du jeu ont été mesurées avec `EXPLAIN (ANALYZE, BUFFERS)`, puis optimisées par la migration `0015_index_lecture.sql` et deux requêtes réécrites dans `ClassementRepository`.

## Refaire les mesures

```bash
docker compose run --rm --entrypoint sh migrate /database/mesures/mesures.sh          # tableau, environ 1 minute
docker compose run --rm --entrypoint sh migrate /database/mesures/mesures.sh plans    # avec les plans complets
```

Le script crée deux bases temporaires et les supprime à la fin. Il ne touche pas à la base du jeu.

- **Démo** : le seed du projet (60 joueurs, 1 000 parties terminées) + 200 rooms ouvertes, car la démo n'en contient aucune et le salon serait vide.
- **Volume** : la démo + 20 000 parties simplifiées, 2 000 joueurs et 2 000 rooms ouvertes. Elle montre ce qui se passe quand le jeu grandit.

## Résultats

PostgreSQL 18, 30 décembre 2026. Temps d'exécution : médiane de 15 essais, données déjà en mémoire. Un bloc = une page de 8 Ko lue. Les temps changent d'une machine à l'autre ; le nombre de blocs, presque pas.

| Requête | Démo : avant → après | Volume : avant → après | Volume : blocs lus |
|---|---|---|---|
| Salon (`RoomRepository::lobby`) | 0,60 → 0,59 ms | 4,27 → **0,58 ms** | 10 287 → 504 |
| Historique d'un joueur (`parties`) | 0,50 → 0,29 ms | 3,13 → **0,40 ms** | 990 → 490 |
| Classements d'une page d'historique (`classements`) | 1,53 → 0,80 ms | 4,02 → **1,13 ms** | 923 → 799 |
| Classement général (`general`) | 14,72 → 8,53 ms | 644,77 → **166,85 ms** | 166 501 → 1 879 |

Avec les seules données de démo, tout était déjà rapide et le salon ne gagne rien : lire 200 rooms puis les trier ne coûte presque rien. L'intérêt des index apparaît quand les tables grossissent.

### Mêmes mesures sur le PC d'Alex

Relancées par Alex le 30 décembre 2026 avec Docker. Sa machine est plus lente, mais **les nombres de blocs sont exactement les mêmes** : le gain vient des plans, pas de l'ordinateur.

| Requête | Démo : avant → après | Volume : avant → après | Volume : blocs lus |
|---|---|---|---|
| Salon | 1,25 → 1,31 ms | 9,61 → **0,58 ms** | 10 287 → 504 |
| Historique d'un joueur | 0,97 → 0,74 ms | 4,83 → **0,79 ms** | 990 → 490 |
| Classements d'une page d'historique | 2,49 → 1,84 ms | 6,16 → **1,87 ms** | 923 → 799 |
| Classement général | 27,58 → 18,88 ms | 1 178,95 → **296,40 ms** | 166 501 → 1 879 |

Les plans ci-dessous sont des extraits (base « volume »).

## 1. Salon

La page affiche les 50 rooms ouvertes les plus récentes.

**Avant** : l'index `room_salon_idx (statut)` trouve les 2 000 rooms ouvertes. Il faut compter les joueurs de chacune, tout trier, puis jeter 1 950 lignes.

```
Limit (rows=50)
  -> Sort (Sort Key: r.cree_a DESC, r.id DESC)
       -> Index Scan using room_salon_idx on room r (rows=2000)
            SubPlan 2 (loops=2000)
```

**Après** : `room_salon_recentes_idx (cree_a DESC, id DESC)`, limité aux rooms publiques ouvertes, est déjà dans le bon ordre. Plus de tri, et la lecture s'arrête à la 50e ligne.

```
Limit (rows=50)
  -> Index Scan using room_salon_recentes_idx on room r (rows=50)
       SubPlan 2 (loops=50)
```

L'ancien index ne servait plus : supprimé.

## 2. Historique d'un joueur

**Avant** : pour connaître la date de fin des parties d'un joueur, PostgreSQL lisait toute la table `room`.

```
Sort -> Nested Loop -> Hash Join
  -> Seq Scan on room r (rows=23000)
  -> Bitmap Index Scan on participation_joueur_idx (rows=166)
```

**Après** : `room_terminee_idx (id) INCLUDE (terminee_a) WHERE statut = 'terminee'` contient la date. La table n'est plus ouverte (« Index Only Scan »). La requête choisit aussi les 20 parties d'abord, et lit le nom et le mode de ces 20-là seulement.

```
Limit -> Sort -> Nested Loop
  -> Bitmap Index Scan on participation_joueur_idx (rows=166)
  -> Index Only Scan using room_terminee_idx on room (loops=166, Heap Fetches: 0)
```

## 3. Classements des 20 parties affichées

**Avant** : `Seq Scan on score (rows=26872)`, toute la table lue pour environ 100 participations.

**Après** : `score_participation_idx (participation_id) INCLUDE (points)` donne directement les points de ces participations.

Sur la démo, le nombre de blocs monte un peu (722 → 764) alors que le temps baisse : relire plusieurs fois les mêmes pages d'index coûte moins que parcourir toutes les lignes de la table.

## 4. Classement général

Ici, **aucun index ne peut aider** : il faut lire toutes les parties. C'est la requête qui a été réécrite.

**Avant** : la vue `participation_jouee` contient une sous-requête sur `manche`, utile seulement pour les joueurs partis en cours de route. Elle n'était jamais exécutée sur ces données (`never executed`), mais PostgreSQL comptait son coût pour chaque ligne. Il croyait donc la requête énorme et lançait la compilation JIT, faite pour les très gros calculs :

```
JIT: Total 355.699 ms      (plus de la moitié du temps)
```

**Après** : une jointure avec la manche n° 1 remplace la sous-requête, et `participation` n'est plus lue deux fois. Le coût estimé redevient réaliste et le JIT ne se déclenche plus.

Résultat vérifié identique à l'ancienne requête sur les deux bases, y compris après avoir ajouté des joueurs partis avant et pendant les parties.

**Contrepartie** : la condition « partie jouée » existe maintenant à deux endroits, la vue et cette requête. Si la règle change, modifier les deux.

## Essais rejetés

| Essai | Pourquoi non |
|---|---|
| Mettre la jointure dans la vue elle-même | le classement général va mieux, mais l'historique d'un joueur devient plus lent (3,1 → 5,7 ms) |
| Couper la vue en deux avec `UNION ALL` | les classements d'une page passent de 4 à 86 ms |
| Index `participation (joueur_id, room_id) INCLUDE (parti_a)` | gain inférieur à 0,1 ms, alors que chaque index ralentit les écritures |

## Limites

- Le classement général reste recalculé à chaque lecture. S'il devenait trop lent, l'étape suivante serait une vue matérialisée, donc un classement un peu en retard.
- Le script contient une copie des requêtes du PHP (`game/api/database/mesures/requetes/`, filtres du salon non compris). Si une requête change, mettre sa copie à jour.
