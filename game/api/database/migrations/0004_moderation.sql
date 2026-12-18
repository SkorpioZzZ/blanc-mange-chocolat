-- 0004 : signalements et journal des actions refusées (SKO-22, CDC 5.3)

CREATE TABLE signalement (
    id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    auteur_id   BIGINT        NOT NULL REFERENCES joueur (id) ON DELETE CASCADE,
    carte_id    BIGINT        REFERENCES carte (id) ON DELETE CASCADE,
    reponse_id  BIGINT        REFERENCES reponse (id) ON DELETE CASCADE,
    -- personne_reelle : contenu visant une personne réelle, interdit même en mode hard (CDC 4.3).
    motif       VARCHAR(15)   NOT NULL DEFAULT 'autre'
                CHECK (motif IN ('haineux', 'sexuel', 'violent', 'personne_reelle', 'autre')),
    statut      VARCHAR(6)    NOT NULL DEFAULT 'ouvert'
                CHECK (statut IN ('ouvert', 'traite', 'rejete')),
    cree_a      TIMESTAMPTZ   NOT NULL DEFAULT now(),
    traite_a    TIMESTAMPTZ,

    -- On signale soit une carte, soit une proposition, jamais les deux.
    CONSTRAINT signalement_cible CHECK (num_nonnulls(carte_id, reponse_id) = 1),
    CONSTRAINT signalement_traitement CHECK ((statut <> 'ouvert') = (traite_a IS NOT NULL)),
    CONSTRAINT signalement_carte_unique UNIQUE (auteur_id, carte_id),
    CONSTRAINT signalement_reponse_unique UNIQUE (auteur_id, reponse_id)
);

CREATE INDEX signalement_ouvert_idx ON signalement (cree_a) WHERE statut = 'ouvert';
CREATE INDEX signalement_carte_idx ON signalement (carte_id);
CREATE INDEX signalement_reponse_idx ON signalement (reponse_id);

-- Toute action illégale est refusée puis journalisée, hors de la transaction annulée.
CREATE TABLE journal_action (
    id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    joueur_id      BIGINT        REFERENCES joueur (id) ON DELETE SET NULL,
    room_id        BIGINT        REFERENCES room (id) ON DELETE SET NULL,
    action         VARCHAR(40)   NOT NULL CHECK (btrim(action) <> ''),
    motif          VARCHAR(200)  NOT NULL,
    -- Tronquée avant écriture (/24 en IPv4, /48 en IPv6) : le CHECK le vérifie.
    ip_anonymisee  INET          NOT NULL CHECK (
        (family(ip_anonymisee) = 4 AND ip_anonymisee = set_masklen(network(set_masklen(ip_anonymisee, 24)), 32))
        OR (family(ip_anonymisee) = 6 AND ip_anonymisee = set_masklen(network(set_masklen(ip_anonymisee, 48)), 128))
    ),
    cree_a         TIMESTAMPTZ   NOT NULL DEFAULT now()
);

CREATE INDEX journal_action_room_idx ON journal_action (room_id, cree_a);
