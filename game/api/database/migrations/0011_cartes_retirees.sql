-- Migration 0011 : se souvenir des cartes retirées par le modérateur.
--
-- Pourquoi : chaque partie reçoit sa propre COPIE du paquet (table carte). Masquer une carte
-- ne cachait que cette copie : la partie suivante recopiait le paquet et la carte revenait.
--
-- Pourquoi une table à part et pas une colonne dans carte_secours : le seed 001 vide et
-- recharge carte_secours à chaque lancement (les id changent). On repère donc la carte par
-- sa couleur et son texte, et cette table n'est jamais touchée par le seed.
CREATE TABLE carte_retiree (
    couleur    VARCHAR(7)   NOT NULL CHECK (couleur IN ('noire', 'blanche')),
    texte      VARCHAR(200) NOT NULL,
    retiree_a  TIMESTAMPTZ  NOT NULL DEFAULT now()
);

-- Même règle d'unicité que le paquet (casse ignorée) : retirer deux fois la même carte ne fait rien.
CREATE UNIQUE INDEX carte_retiree_unique ON carte_retiree (couleur, lower(texte));
