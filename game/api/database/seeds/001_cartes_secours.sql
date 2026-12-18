-- Seed 001 : jeu de cartes de secours (risque T5), contenu « classique ».
-- Données de référence : à charger aussi en production.
-- Cartes construites par combinaison (modèle x contexte, sujet x complément)
-- pour en avoir assez sans les écrire une à une. À remplacer ou compléter par
-- de vraies cartes rédigées par l'équipe.
-- Idempotent : ON CONFLICT DO NOTHING sur l'index unique (couleur, lower(texte)).

INSERT INTO carte_secours (couleur, texte, nb_trous, contenu)
SELECT 'noire', replace(m.modele, '{c}', c.contexte), m.nb_trous, 'classique'
FROM (VALUES
    ('{c}, rien ne vaut ____.', 1),
    ('{c}, mon secret, c''est ____.', 1),
    ('{c}, j''ai été surpris par ____.', 1),
    ('{c}, tout le monde parlait de ____.', 1),
    ('{c}, on m''a confisqué ____.', 1),
    ('{c}, j''ai remplacé ____ par ____.', 2),
    ('{c}, ____ a fini avec ____.', 2),
    ('{c}, ____ m''a présenté ____.', 2),
    ('{c}, j''ai dû choisir entre ____ et ____.', 2),
    ('{c}, il y avait ____, ____ et ____.', 3)
) AS m (modele, nb_trous)
CROSS JOIN (VALUES
    ('En réunion de famille'), ('Pendant mon entretien d''embauche'),
    ('À la soirée raclette'), ('Au mariage de ma cousine'), ('En cours de SVT'),
    ('Dans le métro'), ('Au camping'), ('Pendant le match')
) AS c (contexte)
ON CONFLICT DO NOTHING;

INSERT INTO carte_secours (couleur, texte, nb_trous, contenu)
SELECT 'blanche', s.sujet || ' ' || c.complement, NULL, 'classique'
FROM (VALUES
    ('un pingouin'), ('ma grand-mère'), ('un influenceur'), ('le prof de maths'),
    ('un hamster'), ('un plombier'), ('mon ex'), ('un robot'), ('un dinosaure'),
    ('le voisin du dessus'), ('une licorne'), ('un vampire'), ('le président du club'),
    ('un chat'), ('ma belle-mère'), ('un astronaute'), ('un pirate'), ('le facteur'),
    ('un clown'), ('un développeur PHP'), ('un lama'), ('le maire du village'),
    ('un coach sportif'), ('une tortue'), ('mon banquier')
) AS s (sujet)
CROSS JOIN (VALUES
    ('en pyjama'), ('sous caféine'), ('qui fait du yoga'), ('en pleine crise existentielle'),
    ('déguisé en carotte'), ('qui chante faux'), ('avec un mulet'), ('en trottinette'),
    ('qui parle aux plantes'), ('accro au fromage'), ('sans wifi'), ('en tongs'),
    ('qui fait des claquettes'), ('très en retard'), ('en mode avion'), ('qui collectionne les cailloux')
) AS c (complement)
ON CONFLICT DO NOTHING;
