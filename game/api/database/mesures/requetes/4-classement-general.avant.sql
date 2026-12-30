WITH bilan AS (
    SELECT pj.joueur_id, count(*) FILTER (WHERE c.rang = 1) AS victoires, count(*) AS parties, sum(c.total) AS points
    FROM participation_jouee pj JOIN classement c ON c.participation_id = pj.participation_id
    GROUP BY pj.joueur_id
)
SELECT RANK() OVER (ORDER BY b.victoires DESC, b.points DESC) AS rang,
       b.joueur_id, j.pseudo, b.victoires, b.parties, b.points
FROM bilan b JOIN joueur j ON j.id = b.joueur_id
WHERE j.supprime_a IS NULL
ORDER BY rang, lower(j.pseudo), j.id
LIMIT 20
