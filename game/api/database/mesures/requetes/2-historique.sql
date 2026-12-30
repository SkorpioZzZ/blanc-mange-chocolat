WITH page AS (
    SELECT room_id, terminee_a FROM participation_jouee
    WHERE joueur_id = 5
    ORDER BY terminee_a DESC, room_id DESC
    LIMIT 20
)
SELECT r.id AS room_id, r.nom, r.mode, r.terminee_a
FROM page JOIN room r ON r.id = page.room_id
ORDER BY r.terminee_a DESC, r.id DESC
