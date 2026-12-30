-- Données ajoutées à la démo pour les mesures. Jamais chargées dans la base du jeu.
-- :rooms = rooms ouvertes dans le salon (la démo n'en a aucune) ; :parties = parties terminées en plus.
INSERT INTO room (code, nom, visibilite, mode, contenu, fin_type, fin_valeur, max_joueurs, statut, cree_a)
SELECT 'S' || lpad(g::TEXT, 5, '0'), 'Room ouverte ' || g, 'publique',
       CASE WHEN g % 2 = 0 THEN 'juge' ELSE 'collectif' END, 'classique', 'manches', 5, 3 + g % 6,
       'attente', now() - g * INTERVAL '1 minute'
FROM generate_series(1, :rooms) AS g;

INSERT INTO participation (room_id, joueur_id, est_hote)
SELECT r.id, 1 + (r.id * 7 + k * 13) % 60, k = 0
FROM room r CROSS JOIN generate_series(0, 1) AS k WHERE r.code LIKE 'S_____';

INSERT INTO joueur (type_compte, pseudo)
SELECT 'invite', 'vol_' || g FROM generate_series(1, 2000) AS g WHERE :parties > 0;

-- Parties simplifiées : 5 joueurs, 1 manche, 1 point.
INSERT INTO room (code, nom, mode, contenu, fin_type, fin_valeur, statut, cree_a, terminee_a)
SELECT 'V' || lpad(g::TEXT, 5, '0'), 'Volume ' || g, 'juge', 'classique', 'manches', 1, 'terminee',
       now() - g * INTERVAL '5 minutes', now() - g * INTERVAL '5 minutes' + INTERVAL '4 minutes'
FROM generate_series(1, :parties) AS g;

INSERT INTO participation (room_id, joueur_id, est_hote, rejoint_a)
SELECT r.id, j.id, k = 0, r.cree_a
FROM room r CROSS JOIN generate_series(0, 4) AS k
JOIN joueur j ON j.pseudo = 'vol_' || (1 + (r.id * 7 + k * (1 + r.id % 97)) % 2000)
WHERE r.code LIKE 'V_____';

INSERT INTO carte (room_id, couleur, texte, nb_trous)
SELECT id, 'noire', 'Volume ____', 1 FROM room WHERE code LIKE 'V_____';

INSERT INTO manche (room_id, numero, type, statut, carte_noire_id, juge_id, cree_a)
SELECT r.id, 1, 'classique', 'terminee', c.id, p.id, r.cree_a
FROM room r JOIN carte c ON c.room_id = r.id JOIN participation p ON p.room_id = r.id AND p.est_hote
WHERE r.code LIKE 'V_____';

INSERT INTO score (participation_id, manche_id, motif, points)
SELECT p.id, m.id, 'victoire', 1
FROM manche m JOIN room r ON r.id = m.room_id
JOIN LATERAL (SELECT max(id) AS id FROM participation WHERE room_id = m.room_id) AS p ON true
WHERE r.code LIKE 'V_____';
