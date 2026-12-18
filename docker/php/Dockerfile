# Image PHP de développement : CLI + serveur intégré, extension PDO PostgreSQL.
FROM php:8.4-cli

# libpq-dev est nécessaire pour compiler pdo_pgsql (pilote PDO pour PostgreSQL).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Plusieurs workers pour qu'une requête lente (interrogation longue) ne bloque pas les autres.
ENV PHP_CLI_SERVER_WORKERS=4

# Point d'entrée unique : game/api/public/index.php reçoit toutes les requêtes.
CMD ["php", "-S", "0.0.0.0:8000", "-t", "game/api/public", "game/api/public/index.php"]
