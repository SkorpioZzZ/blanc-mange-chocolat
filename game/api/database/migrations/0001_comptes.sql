-- 0001 : comptes et sessions (SKO-22)
-- Un joueur est soit un invité (pseudo seul), soit un compte (pseudo, e-mail, mot de passe).

CREATE TABLE joueur (
    id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    type_compte        VARCHAR(6)   NOT NULL DEFAULT 'invite'
                       CHECK (type_compte IN ('invite', 'compte')),
    pseudo             VARCHAR(20)  NOT NULL
                       CHECK (pseudo ~ '^[A-Za-z0-9_-]{2,20}$'),
    email              VARCHAR(254),
    -- password_hash() de PHP (Argon2id). 255 = taille conseillée par la doc PHP.
    mot_de_passe_hash  VARCHAR(255),
    cree_a             TIMESTAMPTZ  NOT NULL DEFAULT now(),

    -- Un compte a un e-mail et un mot de passe, un invité n'a ni l'un ni l'autre.
    CONSTRAINT joueur_compte_complet CHECK (
        (type_compte = 'compte' AND email IS NOT NULL AND mot_de_passe_hash IS NOT NULL)
        OR (type_compte = 'invite' AND email IS NULL AND mot_de_passe_hash IS NULL)
    ),
    -- Contrôle de forme minimal : le vrai format est vérifié par le validateur PHP.
    CONSTRAINT joueur_email_forme CHECK (email IS NULL OR email LIKE '_%@_%')
);

-- Unicité sans tenir compte de la casse : « Alex » et « alex » sont le même pseudo.
CREATE UNIQUE INDEX joueur_pseudo_unique ON joueur (lower(pseudo));
CREATE UNIQUE INDEX joueur_email_unique  ON joueur (lower(email));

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
