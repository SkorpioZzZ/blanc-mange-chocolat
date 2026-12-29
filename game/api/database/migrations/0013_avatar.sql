-- 0013 : avatar du joueur (SKO-41).
-- (0012 est pris par la branche du chat de partie.)
--
-- On enregistre un NUMÉRO, pas une image : les images restent dans le front
-- (game/front/assets/avatars/<numéro>.webp). La base reste légère et aucun fichier n'est
-- envoyé par les joueurs, donc aucun fichier dangereux à vérifier.
--
-- Valeur par défaut : un numéro au hasard de 0 à 5. Un joueur qui ne choisit rien a quand
-- même un visage, et tout le monde n'a pas le même dans la salle.
--
-- La base vérifie seulement « pas de numéro négatif ». La borne haute est dans PHP
-- (CompteController::DERNIER_AVATAR) : ajouter une image ne demande pas de migration.
ALTER TABLE joueur ADD COLUMN avatar SMALLINT NOT NULL DEFAULT floor(random() * 6)
    CONSTRAINT joueur_avatar_positif CHECK (avatar >= 0);

-- Joueurs déjà inscrits : on garde le visage que le front leur donnait jusqu'ici (id % 6).
UPDATE joueur SET avatar = id % 6;
