SELECT r.*, (SELECT count(*) FROM participation p WHERE p.room_id = r.id AND p.parti_a IS NULL) AS joueurs
FROM room r
WHERE r.visibilite = 'publique' AND r.statut IN ('attente', 'prete')
  AND r.max_joueurs - (SELECT count(*) FROM participation p WHERE p.room_id = r.id AND p.parti_a IS NULL) >= 1
ORDER BY r.cree_a DESC, r.id DESC
LIMIT 50
