#!/bin/sh
# Mesure les requêtes de lecture avant et après la migration 0015 (SKO-50). Environ 1 minute.
#
#   docker compose run --rm --entrypoint sh migrate /database/mesures/mesures.sh
#   … mesures.sh plans     -> affiche aussi les plans d'exécution complets
#
# Ne touche PAS à la base du jeu : tout se passe dans deux bases temporaires, supprimées à la fin.
set -eu

DIR=$(cd "$(dirname "$0")/.." && pwd)
PLANS=${1:-}
BASES="bmc_mesures_demo bmc_mesures_volume"
PSQL="psql -X -q -v ON_ERROR_STOP=1"

nettoyer() {
    for base in $BASES; do
        $PSQL -c "DROP DATABASE IF EXISTS $base" 2>/dev/null || true
    done
}
trap nettoyer EXIT
nettoyer

# mesurer(requête) : exécute 15 fois EXPLAIN ANALYZE et garde la médiane, moins sensible
# qu'une moyenne à un ralentissement passager de la machine.
# « blocs » = pages de 8 Ko lues. Ce nombre ne dépend pas de la vitesse du PC : c'est la mesure
# la plus fiable pour comparer deux plans.
FONCTION='
CREATE FUNCTION pg_temp.mesurer(requete TEXT, OUT ms NUMERIC, OUT blocs BIGINT) LANGUAGE plpgsql AS $$
DECLARE plan JSON; temps NUMERIC[];
BEGIN
    FOR i IN 1..15 LOOP
        EXECUTE $q$EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) $q$ || requete INTO plan;
        temps := temps || (plan->0->>$q$Execution Time$q$)::NUMERIC;
        blocs := (plan->0->$q$Plan$q$->>$q$Shared Hit Blocks$q$)::BIGINT
               + (plan->0->$q$Plan$q$->>$q$Shared Read Blocks$q$)::BIGINT;
    END LOOP;
    SELECT round(percentile_cont(0.5) WITHIN GROUP (ORDER BY t)::NUMERIC, 2) INTO ms FROM unnest(temps) AS t;
END $$;'

# mesures BASE avant|apres
mesures() {
    for fichier in "$DIR"/mesures/requetes/[0-9]*.sql; do
        nom=$(basename "$fichier" .sql)
        case $nom in *.avant) continue ;; esac
        # Avant : l'ancienne version de la requête, quand son texte a changé aussi.
        if [ "$2" = avant ] && [ -f "$DIR/mesures/requetes/$nom.avant.sql" ]; then
            fichier="$DIR/mesures/requetes/$nom.avant.sql"
        fi
        { echo "$FONCTION"; echo "SELECT ms, blocs FROM pg_temp.mesurer(\$req\$"; cat "$fichier"; echo "\$req\$);"; } \
            | $PSQL -d "$1" -tA -F ' ' | while read -r ms blocs; do
                printf '%-24s %-6s %10s ms %8s blocs\n' "$nom" "$2" "$ms" "$blocs"
            done
        if [ "$PLANS" = plans ]; then
            { echo "EXPLAIN (ANALYZE, BUFFERS)"; cat "$fichier"; } | $PSQL -d "$1" -tA
            echo
        fi
    done
}

# 1. Base « démo » dans l'état d'avant : migrations 0001 à 0014, seeds, 200 rooms ouvertes.
$PSQL -c "CREATE DATABASE bmc_mesures_demo"
for fichier in "$DIR"/migrations/*.sql; do
    case $(basename "$fichier") in 0015_*) break ;; esac
    $PSQL -d bmc_mesures_demo -1 -f "$fichier"
done
echo "Création des 1 000 parties de démo…"
for fichier in "$DIR"/seeds/*.sql; do $PSQL -d bmc_mesures_demo -1 -f "$fichier"; done
# 2. Base « volume » : copie de la démo, avec 20 000 parties et 2 000 rooms ouvertes de plus.
$PSQL -c "CREATE DATABASE bmc_mesures_volume TEMPLATE bmc_mesures_demo"
$PSQL -d bmc_mesures_demo -1 -v rooms=200 -v parties=0 -f "$DIR/mesures/donnees.sql"
$PSQL -d bmc_mesures_volume -1 -v rooms=2000 -v parties=20000 -f "$DIR/mesures/donnees.sql"

for base in $BASES; do
    echo
    echo "=== $base"
    # VACUUM ANALYZE : statistiques à jour, sinon PostgreSQL choisit ses plans à l'aveugle.
    $PSQL -d "$base" -c "VACUUM ANALYZE"
    mesures "$base" avant
    $PSQL -d "$base" -1 -f "$DIR"/migrations/0015_*.sql
    $PSQL -d "$base" -c "VACUUM ANALYZE"
    mesures "$base" apres
done
