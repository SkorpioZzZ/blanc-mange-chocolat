-- 0001 : comptes et sessions (SKO-22)
-- Un joueur est soit un invité (pseudo seul), soit un compte (pseudo et mot de passe).
-- Pas d'e-mail : le jeu ne s'en sert pas (minimisation RGPD, contrat OpenAPI, PR #8).

CREATE TABLE joueur (
    id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    type_compte        VARCHAR(6)   NOT NULL DEFAULT 'invite'
                       CHECK (type_compte IN ('invite', 'compte')),
    pseudo             VARCHAR(20)  NOT NULL
                       CHECK (pseudo ~ '^[A-Za-z0-9_-]{3,20}$'),
    -- password_hash() de PHP (Argon2id). 255 = taille conseillée par la doc PHP.
    mot_de_passe_hash  VARCHAR(255),
    cree_a             TIMESTAMPTZ  NOT NULL DEFAULT now(),

    -- Un compte a un mot de passe, un invité n'en a pas.
    CONSTRAINT joueur_compte_complet CHECK (
        (type_compte = 'compte' AND mot_de_passe_hash IS NOT NULL)
        OR (type_compte = 'invite' AND mot_de_passe_hash IS NULL)
    )
);

-- Unicité sans tenir compte de la casse : « Alex » et « alex » sont le même pseudo.
CREATE UNIQUE INDEX joueur_pseudo_unique ON joueur (lower(pseudo));

-- Une ligne par appareil connecté. Le jeton en clair n'est jamais stocké :
-- seulement son SHA-256 (64 caractères hexadécimaux).
CREATE TABLE session (
    jeton_hash  CHAR(64)     PRIMARY KEY CHECK (jeton_hash ~ '^[0-9a-f]{64}$'),
    joueur_id   BIGINT       NOT NULL REFERENCES joueur (id) ON DELETE CASCADE,
    expire_a    TIMESTAMPTZ  NOT NULL,
    cree_a      TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CONSTRAINT session_duree CHECK (expire_a > cree_a)
);

CREATE INDEX session_joueur_idx ON session (joueur_id);
-- Sert à la purge régulière des jetons expirés.
CREATE INDEX session_expire_idx ON session (expire_a);
