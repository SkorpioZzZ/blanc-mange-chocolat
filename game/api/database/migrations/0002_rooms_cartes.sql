-- 0002 : rooms, participations et cartes (SKO-22, SKO-6)

CREATE TABLE room (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    -- Code d'invitation, stocké en clair : l'hôte doit pouvoir repartager le lien.
    code         CHAR(6)      NOT NULL UNIQUE CHECK (code ~ '^[A-Z0-9]{6}$'),
    nom          VARCHAR(40)  NOT NULL CHECK (char_length(btrim(nom)) BETWEEN 3 AND 40),
    visibilite   VARCHAR(8)   NOT NULL DEFAULT 'publique'
                 CHECK (visibilite IN ('publique', 'privee')),
    mode         VARCHAR(9)   NOT NULL DEFAULT 'collectif'
                 CHECK (mode IN ('juge', 'collectif')),
    contenu      VARCHAR(9)   NOT NULL DEFAULT 'classique'
                 CHECK (contenu IN ('classique', 'hard')),
    -- Critère de fin choisi par l'hôte (SKO-7) : nombre de manches ou de points.
    fin_type     VARCHAR(7)   NOT NULL DEFAULT 'manches'
                 CHECK (fin_type IN ('manches', 'points')),
    fin_valeur   SMALLINT     NOT NULL DEFAULT 10 CHECK (fin_valeur BETWEEN 1 AND 50),
    statut       VARCHAR(10)  NOT NULL DEFAULT 'attente'
                 CHECK (statut IN ('attente', 'prete', 'en_cours', 'terminee', 'abandonnee')),
    max_joueurs  SMALLINT     NOT NULL DEFAULT 8 CHECK (max_joueurs BETWEEN 3 AND 8),
    -- Verrou optimiste : UPDATE ... WHERE version = :version, puis version + 1.
    version      INTEGER      NOT NULL DEFAULT 1 CHECK (version >= 1),
    cree_a       TIMESTAMPTZ  NOT NULL DEFAULT now(),
    terminee_a   TIMESTAMPTZ,

    -- Une date de fin existe si et seulement si la partie est dans un état final.
    CONSTRAINT room_fin_coherente CHECK (
        (statut IN ('terminee', 'abandonnee')) = (terminee_a IS NOT NULL)
    ),
    CONSTRAINT room_fin_apres_debut CHECK (terminee_a IS NULL OR terminee_a >= cree_a)
);

-- Le salon liste les rooms publiques qui attendent des joueurs.
CREATE INDEX room_salon_idx ON room (statut) WHERE visibilite = 'publique';

CREATE TABLE participation (
    id                      BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    room_id                 BIGINT       NOT NULL REFERENCES room (id) ON DELETE CASCADE,
    joueur_id               BIGINT       NOT NULL REFERENCES joueur (id) ON DELETE CASCADE,
    est_hote                BOOLEAN      NOT NULL DEFAULT false,
    est_prete               BOOLEAN      NOT NULL DEFAULT false,
    rejoint_a               TIMESTAMPTZ  NOT NULL DEFAULT now(),
    parti_a                 TIMESTAMPTZ,
    -- Déconnexion + délai de reconnexion. Effacée au retour du joueur.
    echeance_reconnexion_a  TIMESTAMPTZ,

    CONSTRAINT participation_unique UNIQUE (room_id, joueur_id),
    -- Cible des clés étrangères composées : garantit « même room » sans trigger.
    CONSTRAINT participation_id_room UNIQUE (id, room_id),
    CONSTRAINT participation_depart CHECK (parti_a IS NULL OR parti_a >= rejoint_a)
);

-- Un seul hôte par room (index unique partiel).
CREATE UNIQUE INDEX participation_un_hote ON participation (room_id) WHERE est_hote;
CREATE INDEX participation_joueur_idx ON participation (joueur_id);

-- Cartes générées par l'IA pour une partie (CDC 4.1).
CREATE TABLE carte (
    id        BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    room_id   BIGINT        NOT NULL REFERENCES room (id) ON DELETE CASCADE,
    couleur   VARCHAR(7)    NOT NULL CHECK (couleur IN ('noire', 'blanche')),
    texte     VARCHAR(200)  NOT NULL CHECK (btrim(texte) <> ''),
    nb_trous  SMALLINT,
    active    BOOLEAN       NOT NULL DEFAULT true,

    -- Une carte noire a 1 à 3 trous, une carte blanche n'en a pas.
    -- « IS NOT NULL » est indispensable : un CHECK qui vaut NULL est considéré comme respecté.
    CONSTRAINT carte_trous CHECK (
        (couleur = 'noire' AND nb_trous IS NOT NULL AND nb_trous BETWEEN 1 AND 3)
        OR (couleur = 'blanche' AND nb_trous IS NULL)
    ),
    CONSTRAINT carte_id_room UNIQUE (id, room_id)
);

-- Pas de doublon dans une partie. Le PHP normalise aussi accents et ponctuation
-- avant l'insertion ; la base garantit au moins l'unicité sans la casse.
CREATE UNIQUE INDEX carte_unique_par_room ON carte (room_id, couleur, lower(texte));

-- Jeu de secours préenregistré (risque T5) : copié dans carte au lancement
-- si l'IA ne répond pas. carte.room_id reste ainsi obligatoire.
CREATE TABLE carte_secours (
    id        BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    couleur   VARCHAR(7)    NOT NULL CHECK (couleur IN ('noire', 'blanche')),
    texte     VARCHAR(200)  NOT NULL CHECK (btrim(texte) <> ''),
    nb_trous  SMALLINT,
    contenu   VARCHAR(9)    NOT NULL DEFAULT 'classique'
              CHECK (contenu IN ('classique', 'hard')),
    CONSTRAINT carte_secours_trous CHECK (
        (couleur = 'noire' AND nb_trous IS NOT NULL AND nb_trous BETWEEN 1 AND 3)
        OR (couleur = 'blanche' AND nb_trous IS NULL)
    )
);

CREATE UNIQUE INDEX carte_secours_unique ON carte_secours (couleur, lower(texte));
