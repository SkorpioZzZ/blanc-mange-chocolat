WITH total AS (
    SELECT participation_id, sum(points) AS points FROM score GROUP BY participation_id
), resultat AS (
    SELECT p.joueur_id, COALESCE(t.points, 0) AS points,
           RANK() OVER (PARTITION BY p.room_id ORDER BY COALESCE(t.points, 0) DESC) AS rang
    FROM participation p
    JOIN room r ON r.id = p.room_id AND r.statut = 'terminee'
    LEFT JOIN manche m ON m.room_id = p.room_id AND m.numero = 1
    LEFT JOIN total t ON t.participation_id = p.id
    WHERE p.parti_a IS NULL OR p.parti_a > m.cree_a
), bilan AS (
    SELECT joueur_id, count(*) FILTER (WHERE rang = 1) AS victoires, count(*) AS parties, sum(points) AS points
    FROM resultat GROUP BY joueur_id
)
SELECT RANK() OVER (ORDER BY b.victoires DESC, b.points DESC) AS rang,
       b.joueur_id, j.pseudo, b.victoires, b.parties, b.points
FROM bilan b JOIN joueur j ON j.id = b.joueur_id
WHERE j.supprime_a IS NULL
ORDER BY rang, lower(j.pseudo), j.id
LIMIT 20
