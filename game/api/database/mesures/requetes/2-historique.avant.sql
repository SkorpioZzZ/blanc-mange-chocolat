SELECT r.id AS room_id, r.nom, r.mode, r.terminee_a
FROM participation_jouee pj JOIN room r ON r.id = pj.room_id
WHERE pj.joueur_id = 5
ORDER BY r.terminee_a DESC, r.id DESC
LIMIT 20
