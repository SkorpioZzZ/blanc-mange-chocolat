-- Seed 002 : données de démonstration (exigence B2 : au moins 50 joueurs et 1 000 parties terminées).
-- À ne PAS charger en production.
--
-- Chaque partie est simulée en suivant les règles de docs/machine-etats.md :
-- mains de 7 cartes, pose, votes (ou choix du juge), égalités, bonus de rapidité,
-- critère de fin, manche de départage entre ex æquo. Les données respectent donc
-- les contraintes de la base ET celles que vérifiera le service PHP.
--
-- Aléatoire reproductible : setseed() donne les mêmes parties à chaque chargement.
-- Idempotent : ne fait rien si les joueurs de démo existent déjà.
-- Prérequis : seed 001 (cartes de secours).

DO $seed$
DECLARE
    -- Mot de passe des comptes de démo : « demo-mot-de-passe » (Argon2id, password_hash de PHP).
    hash_demo CONSTANT TEXT :=
        '$argon2id$v=19$m=65536,t=4,p=1$VC5UUnVmd1FPLm1qeVo2Lg$vqz9ciyUQJEqefDdg/xT0ZeylmzAv6iZeRkl6OGZsSs';
    nb_parties CONSTANT INT := 1000;
    taille_main CONSTANT INT := 7;

    rid BIGINT; mid BIGINT; resp_id BIGINT;
    n INT; v_mode TEXT; v_fin_type TEXT; v_fin_valeur INT;
    t TIMESTAMPTZ;                 -- horloge simulée de la partie
    parts BIGINT[];                -- participations, dans l'ordre d'arrivée
    noires BIGINT[]; blanches BIGINT[];
    pioche INT;                    -- prochaine carte blanche à distribuer
    tot INT[];                     -- total de points par participant (miroir de la vue classement)
    numero INT; ji INT; juge INT;
    v_type TEXT; eff_mode TEXT; dep BOOLEAN; egaux INT[]; annul_dep INT; fini BOOLEAN;
    trous INT; duree_pose INT;
    poseurs INT[];
    r_auteur INT[]; r_id BIGINT[]; r_heure TIMESTAMPTZ[]; r_voix INT[];
    cartes BIGINT[];
    k INT; i INT; cible INT; voix_max INT; choix_juge INT; nb_votes INT;
    candidats INT[]; manque INT; heure TIMESTAMPTZ;
BEGIN
    IF EXISTS (SELECT 1 FROM joueur WHERE pseudo = 'demo_01') THEN
        RAISE NOTICE 'données de démo déjà présentes, rien à faire';
        RETURN;
    END IF;
    IF (SELECT count(*) FROM carte_secours WHERE couleur = 'noire') < 60 THEN
        RAISE EXCEPTION 'charger d''abord le seed 001 (cartes de secours)';
    END IF;

    PERFORM setseed(0.42);

    -- 60 joueurs : 2 sur 3 avec un compte, 1 sur 3 invité. E-mails fictifs (RGPD).
    INSERT INTO joueur (type_compte, pseudo, email, mot_de_passe_hash, cree_a)
    SELECT CASE WHEN g % 3 = 0 THEN 'invite' ELSE 'compte' END,
           format('demo_%s', lpad(g::TEXT, 2, '0')),
           CASE WHEN g % 3 = 0 THEN NULL ELSE format('demo_%s@example.test', lpad(g::TEXT, 2, '0')) END,
           CASE WHEN g % 3 = 0 THEN NULL ELSE hash_demo END,
           now() - INTERVAL '120 days'
    FROM generate_series(1, 60) AS g;

    FOR p IN 1..nb_parties LOOP
        n := 3 + floor(random() * 6)::INT;                          -- 3 à 8 joueurs
        v_mode := CASE WHEN random() < 0.5 THEN 'juge' ELSE 'collectif' END;
        IF random() < 0.6 THEN
            v_fin_type := 'manches'; v_fin_valeur := 3 + floor(random() * 6)::INT;   -- 3 à 8 manches
        ELSE
            v_fin_type := 'points';  v_fin_valeur := 2 + floor(random() * 3)::INT;   -- 2 à 4 points
        END IF;
        t := now() - (1 + random() * 90) * INTERVAL '1 day';

        INSERT INTO room (code, nom, visibilite, mode, contenu, fin_type, fin_valeur,
                          statut, max_joueurs, cree_a)
        VALUES ('DM' || lpad(p::TEXT, 4, '0'), format('Partie de démo %s', p),
                CASE WHEN random() < 0.7 THEN 'publique' ELSE 'privee' END,
                v_mode, 'classique', v_fin_type, v_fin_valeur,
                'en_cours', n + floor(random() * (9 - n))::INT, t)
        RETURNING id INTO rid;

        -- Participants tirés au hasard ; le premier arrivé est l'hôte.
        WITH choisis AS (
            SELECT id, row_number() OVER () AS rang
            FROM (SELECT id FROM joueur WHERE pseudo LIKE 'demo\_%' ORDER BY random() LIMIT n) AS j
        ), ins AS (
            INSERT INTO participation (room_id, joueur_id, est_hote, est_prete, rejoint_a)
            SELECT rid, id, rang = 1, true, t + rang * INTERVAL '5 seconds'
            FROM choisis
            RETURNING id
        )
        SELECT array_agg(id ORDER BY id) INTO parts FROM ins;
        t := t + INTERVAL '2 minutes';

        -- Cartes de la partie : copie du jeu de secours (comme si l'IA n'avait pas répondu).
        INSERT INTO carte (room_id, couleur, texte, nb_trous)
        SELECT rid, couleur, texte, nb_trous FROM carte_secours WHERE contenu = 'classique';
        SELECT array_agg(id ORDER BY random()) INTO noires
            FROM carte WHERE room_id = rid AND couleur = 'noire';
        SELECT array_agg(id ORDER BY random()) INTO blanches
            FROM carte WHERE room_id = rid AND couleur = 'blanche';

        -- Distribution initiale : 7 cartes par joueur.
        pioche := 1;
        FOR k IN 1..n LOOP
            INSERT INTO main_carte (participation_id, carte_id, recue_a)
            SELECT parts[k], blanches[pioche + g], t FROM generate_series(0, taille_main - 1) AS g;
            pioche := pioche + taille_main;
        END LOOP;

        tot := array_fill(0, ARRAY[n]);
        numero := 0; ji := 0; egaux := NULL; annul_dep := 0; fini := false;

        WHILE NOT fini LOOP
            numero := numero + 1;
            IF numero > array_length(noires, 1) THEN
                RAISE EXCEPTION 'partie % : plus de cartes noires', p;
            END IF;
            dep := egaux IS NOT NULL;
            ji := ji % n + 1;                                      -- juge tournant
            juge := ji;
            eff_mode := v_mode;

            IF dep THEN
                v_type := 'classique';
                poseurs := egaux;
                IF v_mode = 'juge' THEN
                    -- Juge = prochain joueur qui n'est pas à égalité ; s'il n'y en a pas, vote collectif.
                    juge := NULL;
                    FOR i IN 0..n - 1 LOOP
                        IF NOT ((ji + i - 1) % n + 1 = ANY (egaux)) THEN
                            juge := (ji + i - 1) % n + 1; EXIT;
                        END IF;
                    END LOOP;
                    IF juge IS NULL THEN juge := ji; eff_mode := 'collectif'; END IF;
                END IF;
            ELSE
                v_type := CASE WHEN random() < 0.5 THEN 'classique'
                               WHEN random() < 0.5 THEN 'eliminatoire' ELSE 'eclair' END;
                IF v_mode = 'juge' THEN
                    SELECT array_agg(x) INTO poseurs FROM generate_series(1, n) AS x WHERE x <> juge;
                ELSE
                    SELECT array_agg(x) INTO poseurs FROM generate_series(1, n) AS x;
                END IF;
            END IF;

            SELECT nb_trous INTO trous FROM carte WHERE id = noires[numero];
            duree_pose := CASE WHEN v_type = 'eclair' THEN 20 ELSE 60 + 20 * (trous - 1) END;

            INSERT INTO manche (room_id, numero, type, statut, est_departage, carte_noire_id,
                                juge_id, echeance_a, cree_a)
            VALUES (rid, numero, v_type, 'pose', dep, noires[numero], parts[juge],
                    t + duree_pose * INTERVAL '1 second', t)
            RETURNING id INTO mid;

            -- Pose : 5 % des joueurs laissent passer le minuteur.
            r_auteur := '{}'; r_id := '{}'; r_heure := '{}'; r_voix := '{}';
            FOREACH k IN ARRAY poseurs LOOP
                CONTINUE WHEN random() < 0.05;
                SELECT array_agg(mc.id) INTO cartes FROM (
                    SELECT mc.id FROM main_carte mc
                    WHERE mc.participation_id = parts[k]
                      AND NOT EXISTS (SELECT 1 FROM reponse_carte rc WHERE rc.main_carte_id = mc.id)
                    ORDER BY random() LIMIT trous
                ) AS mc;
                CONTINUE WHEN coalesce(array_length(cartes, 1), 0) < trous;
                INSERT INTO reponse (manche_id, participation_id, recue_a)
                VALUES (mid, parts[k], t + (1 + random() * (duree_pose - 1)) * INTERVAL '1 second')
                RETURNING id, recue_a INTO resp_id, heure;
                r_auteur := r_auteur || k; r_id := r_id || resp_id;
                r_heure := r_heure || heure; r_voix := r_voix || 0;
                INSERT INTO reponse_carte (reponse_id, position, main_carte_id)
                SELECT resp_id, g, cartes[g] FROM generate_series(1, trous) AS g;
            END LOOP;

            cible := NULL; choix_juge := NULL; nb_votes := 0;
            IF coalesce(array_length(r_id, 1), 0) > 0 THEN
                IF eff_mode = 'juge' THEN
                    -- Le choix du juge est enregistré comme son vote.
                    choix_juge := 1 + floor(random() * array_length(r_id, 1))::INT;
                    INSERT INTO vote (manche_id, votant_id, reponse_id, recu_a)
                    VALUES (mid, parts[juge], r_id[choix_juge],
                            t + (duree_pose + 5 + random() * 35) * INTERVAL '1 second');
                    r_voix[choix_juge] := 1; nb_votes := 1;
                ELSE
                    -- Tous votent (8 % s'abstiennent), jamais pour leur propre proposition.
                    FOR k IN 1..n LOOP
                        CONTINUE WHEN random() < 0.08;
                        SELECT array_agg(x) INTO candidats
                            FROM generate_series(1, array_length(r_id, 1)) AS x WHERE r_auteur[x] <> k;
                        CONTINUE WHEN candidats IS NULL;
                        i := candidats[1 + floor(random() * array_length(candidats, 1))::INT];
                        INSERT INTO vote (manche_id, votant_id, reponse_id, recu_a)
                        VALUES (mid, parts[k], r_id[i],
                                t + (duree_pose + 5 + random() * 35) * INTERVAL '1 second');
                        r_voix[i] := r_voix[i] + 1; nb_votes := nb_votes + 1;
                        IF k = juge THEN choix_juge := i; END IF;
                    END LOOP;
                END IF;
            END IF;

            IF nb_votes = 0 THEN
                -- Aucune proposition ou aucune voix : manche annulée.
                UPDATE manche SET statut = 'annulee', version = 3 WHERE id = mid;
                IF dep THEN annul_dep := annul_dep + 1; END IF;
            ELSE
                -- Proposition désignée : le plus de voix ; égalité -> voix du juge,
                -- sinon la plus rapide (Classique, Éclair) ou la plus lente (Éliminatoire).
                SELECT max(x) INTO voix_max FROM unnest(r_voix) AS x;
                IF choix_juge IS NOT NULL AND r_voix[choix_juge] = voix_max THEN
                    cible := choix_juge;
                ELSE
                    SELECT x INTO cible FROM generate_series(1, array_length(r_id, 1)) AS x
                    WHERE r_voix[x] = voix_max
                    ORDER BY CASE WHEN v_type = 'eliminatoire' THEN -extract(epoch FROM r_heure[x])
                                  ELSE extract(epoch FROM r_heure[x]) END
                    LIMIT 1;
                END IF;

                IF v_type = 'eliminatoire' THEN
                    -- L'auteur de la pire carte perd 1 point, jamais en dessous de 0.
                    IF tot[r_auteur[cible]] > 0 THEN
                        INSERT INTO score (participation_id, manche_id, motif, points)
                        VALUES (parts[r_auteur[cible]], mid, 'pire_carte', -1);
                        tot[r_auteur[cible]] := tot[r_auteur[cible]] - 1;
                    END IF;
                ELSE
                    INSERT INTO score (participation_id, manche_id, motif, points)
                    VALUES (parts[r_auteur[cible]], mid, 'victoire', 1);
                    tot[r_auteur[cible]] := tot[r_auteur[cible]] + 1;
                    -- Bonus de rapidité : la première pose, si elle a reçu au moins une voix.
                    -- Pas de bonus en manche de départage (sinon l'égalité pourrait persister).
                    IF NOT dep THEN
                        SELECT x INTO i FROM generate_series(1, array_length(r_id, 1)) AS x
                        ORDER BY r_heure[x] LIMIT 1;
                        IF r_voix[i] > 0 THEN
                            INSERT INTO score (participation_id, manche_id, motif, points)
                            VALUES (parts[r_auteur[i]], mid, 'bonus_rapidite',
                                    CASE WHEN v_type = 'eclair' THEN 2 ELSE 1 END);
                            tot[r_auteur[i]] := tot[r_auteur[i]] + CASE WHEN v_type = 'eclair' THEN 2 ELSE 1 END;
                        END IF;
                    END IF;
                END IF;
                -- pose -> vote -> resultat -> terminee : 3 transitions, version 4.
                UPDATE manche SET statut = 'terminee', version = 4,
                       echeance_a = t + (duree_pose + 45) * INTERVAL '1 second'
                WHERE id = mid;
            END IF;

            t := t + (duree_pose + 55) * INTERVAL '1 second';

            -- Réapprovisionnement des mains à 7 cartes (tant qu'il reste des cartes).
            FOR k IN 1..n LOOP
                SELECT taille_main - count(*) INTO manque FROM main_carte mc
                WHERE mc.participation_id = parts[k]
                  AND NOT EXISTS (SELECT 1 FROM reponse_carte rc WHERE rc.main_carte_id = mc.id);
                manque := least(manque, array_length(blanches, 1) - pioche + 1);
                IF manque > 0 THEN
                    INSERT INTO main_carte (participation_id, carte_id, recue_a)
                    SELECT parts[k], blanches[pioche + g], t FROM generate_series(0, manque - 1) AS g;
                    pioche := pioche + manque;
                END IF;
            END LOOP;

            -- Fin de partie ?
            IF dep THEN
                -- Le gagnant du départage prend 1 point d'avance ; après 2 annulations, victoire partagée.
                fini := cible IS NOT NULL OR annul_dep >= 2;
            ELSIF (v_fin_type = 'manches' AND numero >= v_fin_valeur)
               OR (v_fin_type = 'points' AND (SELECT max(x) FROM unnest(tot) AS x) >= v_fin_valeur) THEN
                SELECT array_agg(x) INTO egaux FROM generate_series(1, n) AS x
                WHERE tot[x] = (SELECT max(y) FROM unnest(tot) AS y);
                IF array_length(egaux, 1) = 1 THEN
                    fini := true;
                ELSE
                    annul_dep := 0;                                -- départage au prochain tour
                END IF;
            END IF;
        END LOOP;

        UPDATE room SET statut = 'terminee', terminee_a = t, version = 3 + numero WHERE id = rid;
    END LOOP;

    -- Quelques signalements et actions refusées, pour l'outil de modération et le journal.
    INSERT INTO signalement (auteur_id, carte_id, motif, statut, cree_a, traite_a)
    SELECT DISTINCT ON (c.id) p.joueur_id, c.id,
           (ARRAY['haineux', 'sexuel', 'violent', 'autre'])[1 + floor(random() * 4)::INT],
           CASE WHEN c.id % 3 = 0 THEN 'traite' ELSE 'ouvert' END,
           r.terminee_a, CASE WHEN c.id % 3 = 0 THEN r.terminee_a + INTERVAL '1 day' END
    FROM carte c
    JOIN room r ON r.id = c.room_id
    JOIN participation p ON p.room_id = r.id AND p.est_hote
    WHERE c.couleur = 'blanche' AND c.id % 997 = 0;

    INSERT INTO journal_action (joueur_id, room_id, action, motif, ip_anonymisee, cree_a)
    SELECT p.joueur_id, p.room_id, 'voter', 'vote pour sa propre proposition (409)',
           '192.168.1.0'::INET, r.cree_a + INTERVAL '10 minutes'
    FROM participation p JOIN room r ON r.id = p.room_id
    WHERE p.id % 50 = 0;
END
$seed$;
