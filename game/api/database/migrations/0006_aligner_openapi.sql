-- 0006 : alignement sur le contrat OpenAPI (PR #8), demandé par Aatish à la relecture croisée.
-- Nouvelle migration et non modification de 0001/0004 : celles-ci sont déjà fusionnées
-- et peuvent avoir été appliquées sur d'autres postes.
--
-- Attention : échoue si la base contient déjà un pseudo de 2 caractères
-- (le seed de démo n'en crée pas). Dans ce cas, renommer le joueur avant.

-- 1. Plus d'e-mail : le jeu ne s'en sert pas (minimisation RGPD).
ALTER TABLE joueur DROP CONSTRAINT joueur_compte_complet;
ALTER TABLE joueur DROP CONSTRAINT joueur_email_forme;
DROP INDEX joueur_email_unique;
ALTER TABLE joueur DROP COLUMN email;
-- Un compte a un mot de passe, un invité n'en a pas.
ALTER TABLE joueur ADD CONSTRAINT joueur_compte_complet CHECK (
    (type_compte = 'compte' AND mot_de_passe_hash IS NOT NULL)
    OR (type_compte = 'invite' AND mot_de_passe_hash IS NULL)
);

-- 2. Pseudo de 3 à 20 caractères (schéma Pseudo de l'OpenAPI).
ALTER TABLE joueur DROP CONSTRAINT joueur_pseudo_check;
ALTER TABLE joueur ADD CONSTRAINT joueur_pseudo_check CHECK (pseudo ~ '^[A-Za-z0-9_-]{3,20}$');

-- 3. Motif de signalement « personne_reelle » : contenu visant une personne réelle,
--    interdit même en mode hard (CDC 4.3).
ALTER TABLE signalement DROP CONSTRAINT signalement_motif_check;
ALTER TABLE signalement ALTER COLUMN motif TYPE VARCHAR(15);
ALTER TABLE signalement ADD CONSTRAINT signalement_motif_check
    CHECK (motif IN ('haineux', 'sexuel', 'violent', 'personne_reelle', 'autre'));
