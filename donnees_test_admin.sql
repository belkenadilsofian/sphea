-- =====================================================================
-- Données de test : interface admin (adminAgenda.php)
-- À lancer APRÈS conferences_schema.sql.
-- Ne crée AUCUN utilisateur : utilise les comptes déjà présents dans User
--   - créateur : le premier admin (rôle 3)
--   - référent : le premier professeur (rôle 1), sinon aucun
--   - inscrits : les premiers étudiants (rôle 0)
-- Les dates sont calculées par rapport à la semaine EN COURS : les conférences
-- apparaissent toujours dans la grille quand vous ouvrez la page.
-- Le script peut être relancé : il supprime d'abord ses propres conférences [TEST].
-- =====================================================================

USE ProjetSPHEA;

-- ---------------------------------------------------------------------
-- 0. Nettoyage des anciennes conférences de test (cascade : inscriptions, classes liées)
-- ---------------------------------------------------------------------
DELETE FROM Conference WHERE nom LIKE '[TEST]%';

-- ---------------------------------------------------------------------
-- 1. Utilisateurs existants utilisés par les conférences
-- ---------------------------------------------------------------------
SET @createur = COALESCE((SELECT id FROM User WHERE role = 3 ORDER BY id LIMIT 1),
                         (SELECT id FROM User ORDER BY id LIMIT 1));       -- id_createur est NOT NULL
SET @prof     = (SELECT id FROM User WHERE role = 1 ORDER BY id LIMIT 1);  -- NULL si aucun prof
SET @nbEleves = (SELECT COUNT(*) FROM User WHERE role = 0);

-- Lundi de la semaine en cours
SET @lundi = DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY);

-- ---------------------------------------------------------------------
-- 2. Conférences
-- ---------------------------------------------------------------------

-- Lundi 09:00 : conférence MAJEURE (amphi, 340 places, ouverte à tous)
INSERT INTO Conference (nom, email_pro, nom_intervenant, description, date, duree_minutes,
                        nombre_places, visibilite, enregistrement_autorise, lieu, id_createur, id_prof_referent)
VALUES ('[TEST] Cybersécurité : retours d''expérience', 'contact@securitas-demo.fr', 'Claire Martin (Securitas)',
        'Retours d''expérience sur la gestion d''incidents.\nDémonstration d''une attaque et de sa détection.',
        TIMESTAMP(@lundi, '09:00:00'), 90, 340, TRUE, TRUE, 'Amphi', @createur, @prof);
SET @c1 = LAST_INSERT_ID();

-- Lundi 10:45 : conférence FERMEE (privée), salle B104, 30 places
INSERT INTO Conference (nom, email_pro, nom_intervenant, description, date, duree_minutes,
                        nombre_places, visibilite, enregistrement_autorise, lieu, id_createur, id_prof_referent)
VALUES ('[TEST] Atelier réseau (privé)', 'rh@reseaux-demo.fr', 'Paul Durand (ReseauPlus)',
        'Atelier réservé à une classe.',
        TIMESTAMP(@lundi, '10:45:00'), 75, 30, FALSE, FALSE, 'B104', @createur, @prof);
SET @c2 = LAST_INSERT_ID();

-- Mardi 14:00 : places ILLIMITEES (NULL)
INSERT INTO Conference (nom, email_pro, nom_intervenant, description, date, duree_minutes,
                        nombre_places, visibilite, enregistrement_autorise, lieu, id_createur, id_prof_referent)
VALUES ('[TEST] Les métiers du développement web', 'jobs@webagency-demo.fr', 'Sophie Leroy (WebAgency)',
        'Panorama des métiers et des parcours.',
        TIMESTAMP(DATE_ADD(@lundi, INTERVAL 1 DAY), '14:00:00'), 120, NULL, TRUE, FALSE, 'Amphi', @createur, @prof);
SET @c3 = LAST_INSERT_ID();

-- Mercredi 09:00 : MEME LIEU ET MEME HEURE que la conférence du lundi.
-- Test : glisser la conférence majeure du lundi sur le mercredi -> refus « Lieu déjà occupé ».
INSERT INTO Conference (nom, email_pro, nom_intervenant, description, date, duree_minutes,
                        nombre_places, visibilite, enregistrement_autorise, lieu, id_createur, id_prof_referent)
VALUES ('[TEST] Intelligence artificielle et éthique', 'ia@labo-demo.fr', 'Dr Nadia Benali (Labo IA)',
        'Enjeux éthiques de l''IA générative.',
        TIMESTAMP(DATE_ADD(@lundi, INTERVAL 2 DAY), '09:00:00'), 90, 200, TRUE, FALSE, 'Amphi', @createur, @prof);
SET @c4 = LAST_INSERT_ID();

-- Jeudi 16:00 : COMPLET (jusqu'à 5 places, toutes prises par des étudiants existants)
INSERT INTO Conference (nom, email_pro, nom_intervenant, description, date, duree_minutes,
                        nombre_places, visibilite, enregistrement_autorise, lieu, id_createur, id_prof_referent)
VALUES ('[TEST] Masterclass cloud (places limitées)', 'cloud@hebergeur-demo.fr', 'Marc Petit (CloudHost)',
        'Atelier pratique en petit groupe.',
        TIMESTAMP(DATE_ADD(@lundi, INTERVAL 3 DAY), '16:00:00'), 45,
        GREATEST(LEAST(5, @nbEleves), 1), TRUE, TRUE, 'B104', @createur, @prof);
SET @c5 = LAST_INSERT_ID();

-- Vendredi 10:00 : champs VIDES (le créateur remplira plus tard) -> "Non renseigné"
INSERT INTO Conference (nom, date, duree_minutes, id_createur)
VALUES ('[TEST] Conférence à compléter',
        TIMESTAMP(DATE_ADD(@lundi, INTERVAL 4 DAY), '10:00:00'), 60, @createur);

-- Samedi 10:00 : test de l'avertissement « conférence le week-end »
INSERT INTO Conference (nom, email_pro, nom_intervenant, date, duree_minutes, id_createur, id_prof_referent)
VALUES ('[TEST] Journée portes ouvertes', 'jpo@demo.fr', 'Équipe pédagogique',
        TIMESTAMP(DATE_ADD(@lundi, INTERVAL 5 DAY), '10:00:00'), 180, @createur, @prof);

-- Lundi PROCHAIN 14:00 : test de la navigation entre semaines
INSERT INTO Conference (nom, email_pro, nom_intervenant, description, date, duree_minutes,
                        nombre_places, visibilite, enregistrement_autorise, lieu, id_createur, id_prof_referent)
VALUES ('[TEST] Conférence de la semaine prochaine', 'next@demo.fr', 'Julie Moreau (NextCorp)',
        'Visible en cliquant sur « Semaine suivante ».',
        TIMESTAMP(DATE_ADD(@lundi, INTERVAL 7 DAY), '14:00:00'), 60, 50, TRUE, FALSE, 'Amphi', @createur, @prof);

-- ---------------------------------------------------------------------
-- 3. Inscriptions (étudiants existants ; rien n'est inséré s'il n'y en a pas)
-- ---------------------------------------------------------------------
-- Majeure : jusqu'à 3 inscrits sur 340
INSERT INTO Inscription (id_user, id_conference)
SELECT id, @c1 FROM User WHERE role = 0 ORDER BY id LIMIT 3;

-- Illimitée : 1 inscrit
INSERT INTO Inscription (id_user, id_conference)
SELECT id, @c3 FROM User WHERE role = 0 ORDER BY id LIMIT 1;

-- Complète : autant d'inscrits que de places
INSERT INTO Inscription (id_user, id_conference)
SELECT id, @c5 FROM User WHERE role = 0 ORDER BY id LIMIT 5;

-- Vérification rapide
SELECT c.id, c.nom, c.date, c.lieu, c.nombre_places,
       (SELECT COUNT(*) FROM Inscription i WHERE i.id_conference = c.id) AS inscrits
FROM Conference c
WHERE c.nom LIKE '[TEST]%'
ORDER BY c.date;
