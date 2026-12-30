-- 0015 : index pour le salon et l'historique (SKO-50)
-- Plans d'exécution et temps avant / après, essais rejetés : docs/mesures-sql.md

-- 1. Salon : 50 rooms ouvertes, les plus récentes d'abord.
-- L'index est déjà trié par date : PostgreSQL lit les premières lignes et s'arrête à 50.
-- L'ancien index retrouvait les rooms ouvertes, mais il fallait toutes les lire puis les trier.
-- Index partiel (WHERE) : les rooms terminées, de loin les plus nombreuses, n'y sont pas.
CREATE INDEX room_salon_recentes_idx ON room (cree_a DESC, id DESC)
    WHERE visibilite = 'publique' AND statut IN ('attente', 'prete');
DROP INDEX room_salon_idx; -- plus utilisé, et chaque index ralentit un peu les écritures

-- 2. Historique : quand s'est finie chaque partie du joueur ?
-- INCLUDE ajoute la date dans l'index : PostgreSQL y trouve tout ce qu'il lui faut, sans ouvrir
-- la table room (« Index Only Scan »). Sans cet index, il lisait toute la table à chaque fois.
CREATE INDEX room_terminee_idx ON room (id) INCLUDE (terminee_a) WHERE statut = 'terminee';

-- 3. Classements affichés dans l'historique : total des points de chaque participation.
-- Même principe : les points sont dans l'index, la table score n'est pas ouverte.
CREATE INDEX score_participation_idx ON score (participation_id) INCLUDE (points);
