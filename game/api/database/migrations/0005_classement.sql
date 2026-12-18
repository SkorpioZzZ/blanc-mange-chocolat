-- 0005 : classement calculé (3FN : les totaux et le vainqueur ne sont pas stockés)

-- Total de chaque participant, rang dans sa room (rang 1 = en tête).
-- Plusieurs participants au rang 1 dans une partie terminée = victoire partagée
-- (après deux manches de départage annulées, docs/machine-etats.md).
CREATE VIEW classement AS
SELECT
    p.room_id,
    p.id                         AS participation_id,
    p.joueur_id,
    COALESCE(SUM(s.points), 0)   AS total,
    RANK() OVER (PARTITION BY p.room_id ORDER BY COALESCE(SUM(s.points), 0) DESC) AS rang
FROM participation p
LEFT JOIN score s ON s.participation_id = p.id
GROUP BY p.room_id, p.id, p.joueur_id;
