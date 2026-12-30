SELECT c.room_id, c.rang, c.joueur_id, j.pseudo, c.total
FROM classement c
JOIN participation_jouee pj ON pj.participation_id = c.participation_id
JOIN joueur j ON j.id = c.joueur_id
WHERE c.room_id IN (10, 60, 110, 160, 210, 260, 310, 360, 410, 460, 510, 560, 610, 660, 710, 760, 810, 860, 910, 960)
ORDER BY c.room_id, c.rang, j.pseudo, j.id
