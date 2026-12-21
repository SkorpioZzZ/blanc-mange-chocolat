#!/bin/sh
# Applique les migrations SQL versionnées, puis (sur demande) les seeds.
#
#   docker compose run --rm migrate          -> migrations seulement (lancé aussi par "up")
#   docker compose run --rm migrate seed     -> migrations puis seeds
#
# Provisoire : la commande CLI du framework PHP (B1) prendra le relais en relisant
# les mêmes fichiers et la même table schema_migrations.
set -eu

DIR=/database
PSQL="psql -X -q -v ON_ERROR_STOP=1"

# Table de suivi : une ligne par fichier déjà appliqué.
$PSQL -c "CREATE TABLE IF NOT EXISTS schema_migrations (
    version    VARCHAR(100) PRIMARY KEY,
    applique_a TIMESTAMPTZ  NOT NULL DEFAULT now()
);"

for fichier in "$DIR"/migrations/*.sql; do
    version=$(basename "$fichier" .sql)
    # psql n'interpole pas :'v' avec -c : on passe par stdin.
    deja=$(echo "SELECT 1 FROM schema_migrations WHERE version = :'v';" | $PSQL -tA -v v="$version")
    if [ "$deja" = "1" ]; then
        continue
    fi
    echo "migration $version"
    # Fichier et enregistrement dans une seule transaction (-1) : tout ou rien.
    { cat "$fichier"; echo; echo "INSERT INTO schema_migrations (version) VALUES (:'v');"; } \
        | $PSQL -1 -v v="$version"
done
echo "migrations à jour"

# Jeu de cartes de secours : données de référence, indispensables pour lancer une partie
# (SKO-31). Toujours appliqué ; sans effet s'il est déjà chargé (ON CONFLICT DO NOTHING).
$PSQL -1 -f "$DIR/seeds/001_cartes_secours.sql"
echo "cartes de secours à jour"

if [ "${1:-}" = "seed" ]; then
    for fichier in "$DIR"/seeds/*.sql; do
        echo "seed $(basename "$fichier")"
        $PSQL -1 -f "$fichier"
    done
    echo "seeds appliqués"
fi
