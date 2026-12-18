-- 0003 : manches, mains, propositions, votes et points (SKO-22, SKO-18, SKO-19)
-- Types de manches validés sur SKO-18 le 18 déc. 2026 : classique, eliminatoire, eclair.
-- Statuts : ceux de la machine à états (docs/machine-etats.md).

CREATE TABLE manche (
    id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    room_id         BIGINT       NOT NULL REFERENCES room (id) ON DELETE CASCADE,
    numero          SMALLINT     NOT NULL CHECK (numero >= 1),
    type            VARCHAR(12)  NOT NULL DEFAULT 'classique'
                    CHECK (type IN ('classique', 'eliminatoire', 'eclair')),
    statut          VARCHAR(8)   NOT NULL DEFAULT 'pose'
                    CHECK (statut IN ('pose', 'vote', 'resultat', 'terminee', 'annulee')),
    -- Manche jouée entre les ex æquo en fin de partie : toujours de type classique.
    est_departage   BOOLEAN      NOT NULL DEFAULT false,
    carte_noire_id  BIGINT       NOT NULL,
    -- Obligatoire dans les deux modes : en Collectif, sa voix départage (CDC 2.3).
    juge_id         BIGINT       NOT NULL,
    -- Date limite de l'étape en cours, fixée par le serveur (angle B).
    echeance_a      TIMESTAMPTZ,
    version         INTEGER      NOT NULL DEFAULT 1 CHECK (version >= 1),
    cree_a          TIMESTAMPTZ  NOT NULL DEFAULT now(),

    CONSTRAINT manche_numero_unique UNIQUE (room_id, numero),
    -- Une carte noire ne sert qu'une fois.
    CONSTRAINT manche_carte_unique UNIQUE (carte_noire_id),
    CONSTRAINT manche_departage_classique CHECK (NOT est_departage OR type = 'classique'),
    -- Clés étrangères composées : la carte noire et le juge sont de la même room.
    CONSTRAINT manche_carte_meme_room FOREIGN KEY (carte_noire_id, room_id)
        REFERENCES carte (id, room_id),
    CONSTRAINT manche_juge_meme_room FOREIGN KEY (juge_id, room_id)
        REFERENCES participation (id, room_id)
);

-- Une seule manche en cours par room.
CREATE UNIQUE INDEX manche_une_active ON manche (room_id)
    WHERE statut NOT IN ('terminee', 'annulee');
CREATE INDEX manche_juge_idx ON manche (juge_id);

-- Cartes blanches distribuées. La main actuelle = cartes pas encore jouées
-- (absentes de reponse_carte) : elle est calculée, pas stockée.
CREATE TABLE main_carte (
    id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    participation_id  BIGINT       NOT NULL REFERENCES participation (id) ON DELETE CASCADE,
    -- Une carte n'est distribuée qu'une fois.
    carte_id          BIGINT       NOT NULL UNIQUE REFERENCES carte (id) ON DELETE CASCADE,
    recue_a           TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE INDEX main_carte_participation_idx ON main_carte (participation_id);

-- Proposition complète d'un joueur pour une manche.
CREATE TABLE reponse (
    id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    manche_id         BIGINT       NOT NULL REFERENCES manche (id) ON DELETE CASCADE,
    participation_id  BIGINT       NOT NULL REFERENCES participation (id) ON DELETE CASCADE,
    -- Heure de réception par le serveur : sert au bonus de rapidité et aux égalités.
    -- clock_timestamp() et non now() : now() est figé au début de la transaction.
    recue_a           TIMESTAMPTZ  NOT NULL DEFAULT clock_timestamp(),

    CONSTRAINT reponse_une_par_manche UNIQUE (manche_id, participation_id),
    CONSTRAINT reponse_id_manche UNIQUE (id, manche_id)
);

CREATE INDEX reponse_participation_idx ON reponse (participation_id);

-- Cartes d'une proposition, dans l'ordre des trous (l'ordre fait partie de la réponse).
CREATE TABLE reponse_carte (
    reponse_id     BIGINT    NOT NULL REFERENCES reponse (id) ON DELETE CASCADE,
    position       SMALLINT  NOT NULL CHECK (position BETWEEN 1 AND 3),
    -- Une carte de la main ne se joue qu'une fois.
    main_carte_id  BIGINT    NOT NULL UNIQUE REFERENCES main_carte (id) ON DELETE CASCADE,
    PRIMARY KEY (reponse_id, position)
);

-- Un vote par votant et par manche. En mode Juge, le choix du juge est son vote.
-- manche_id est une redondance contrôlée : la clé étrangère composée garantit
-- qu'elle est celle de la réponse, et elle permet la contrainte « un vote par manche »
-- sans trigger.
CREATE TABLE vote (
    manche_id   BIGINT       NOT NULL,
    votant_id   BIGINT       NOT NULL REFERENCES participation (id) ON DELETE CASCADE,
    reponse_id  BIGINT       NOT NULL,
    recu_a      TIMESTAMPTZ  NOT NULL DEFAULT clock_timestamp(),

    PRIMARY KEY (manche_id, votant_id),
    CONSTRAINT vote_reponse_meme_manche FOREIGN KEY (reponse_id, manche_id)
        REFERENCES reponse (id, manche_id) ON DELETE CASCADE
);

CREATE INDEX vote_reponse_idx ON vote (reponse_id);

-- Points gagnés ou perdus. Les totaux sont calculés (vue classement), jamais stockés.
CREATE TABLE score (
    id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    participation_id  BIGINT       NOT NULL REFERENCES participation (id) ON DELETE CASCADE,
    manche_id         BIGINT       NOT NULL REFERENCES manche (id) ON DELETE CASCADE,
    motif             VARCHAR(14)  NOT NULL
                      CHECK (motif IN ('victoire', 'bonus_rapidite', 'pire_carte')),
    points            SMALLINT     NOT NULL,

    CONSTRAINT score_unique UNIQUE (participation_id, manche_id, motif),
    -- Barème de SKO-18 : victoire +1, bonus +1 (+2 en Éclair), pire carte -1.
    CONSTRAINT score_bareme CHECK (
        (motif = 'victoire' AND points = 1)
        OR (motif = 'bonus_rapidite' AND points IN (1, 2))
        OR (motif = 'pire_carte' AND points = -1)
    )
);

CREATE INDEX score_manche_idx ON score (manche_id);
