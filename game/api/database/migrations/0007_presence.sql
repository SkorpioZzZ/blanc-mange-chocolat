-- 0007 : présence des joueurs dans une room (SKO-30).
-- L'OpenAPI (RoomDetail.participants[].connecte) considère un joueur déconnecté
-- s'il n'a pas appelé GET /api/rooms/{id}/state depuis 60 s. Il faut donc retenir
-- l'heure de son dernier appel. Mise à jour à chaque interrogation, sans changer
-- room.version : la présence seule ne force pas les navigateurs à tout recharger.
ALTER TABLE participation ADD COLUMN vu_a TIMESTAMPTZ NOT NULL DEFAULT now();
