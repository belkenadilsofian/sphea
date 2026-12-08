-- =====================================================================
-- Schéma de la base : gestion des conférences par classe
-- Cible : MySQL 8.0+ / MariaDB 10.5+ (moteur InnoDB, utf8mb4)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS ProjetSPHEA
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE ProjetSPHEA;

-- Suppression dans l'ordre inverse des dépendances (si on relance le script)
DROP TABLE IF EXISTS Presence;
DROP TABLE IF EXISTS Inscription;
DROP TABLE IF EXISTS conference_classe;
DROP TABLE IF EXISTS Conference;
DROP TABLE IF EXISTS Association_Classe_User;
DROP TABLE IF EXISTS Classe;
DROP TABLE IF EXISTS User;

-- ---------------------------------------------------------------------
-- User
-- rôle : 0 = étudiant, 1 = professeur, 2 = intervenant, 3 = admin
-- ---------------------------------------------------------------------
CREATE TABLE User (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    role                TINYINT NOT NULL,
    email               VARCHAR(255) NOT NULL,
    mdp                 VARCHAR(255) NOT NULL,              -- hash (bcrypt / argon2)
    est_videur          BOOLEAN NOT NULL DEFAULT FALSE,
    videur_attribue_par INT NULL,                           -- NULL si pas videur
    cree_par            INT NULL,                           -- prof ayant créé le compte

    CONSTRAINT uq_user_email UNIQUE (email),
    CONSTRAINT ck_user_role CHECK (role IN (0, 1, 2, 3)),
    CONSTRAINT fk_user_videur_attribue_par
        FOREIGN KEY (videur_attribue_par) REFERENCES User (id) ON DELETE SET NULL,
    CONSTRAINT fk_user_cree_par
        FOREIGN KEY (cree_par) REFERENCES User (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Classe
-- section : regroupe les classes d'une même section (ex. SIO_2_SLAM et SIO_2_SISR → SIO)
-- ---------------------------------------------------------------------
CREATE TABLE Classe (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    nom                VARCHAR(100) NOT NULL,               -- ex. SIO_2_SLAM
    section            VARCHAR(50) NOT NULL,                -- ex. SIO
    id_prof_principal  INT NULL,

    CONSTRAINT uq_classe_nom UNIQUE (nom),
    CONSTRAINT fk_classe_prof_principal
        FOREIGN KEY (id_prof_principal) REFERENCES User (id) ON DELETE SET NULL,
    INDEX idx_classe_section (section)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Association_Classe_User
-- fonction : 'élève', 'prof', 'RP'
-- ---------------------------------------------------------------------
CREATE TABLE Association_Classe_User (
    id_user    INT NOT NULL,
    id_classe  INT NOT NULL,
    fonction   ENUM('élève', 'prof', 'RP') NOT NULL,

    PRIMARY KEY (id_user, id_classe, fonction),
    CONSTRAINT fk_acu_user
        FOREIGN KEY (id_user) REFERENCES User (id) ON DELETE CASCADE,
    CONSTRAINT fk_acu_classe
        FOREIGN KEY (id_classe) REFERENCES Classe (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Conference
-- nombre_places : NULL = illimité
-- email_pro : ne doit jamais être renvoyé par l'API
-- lieu : 'Amphi' par défaut
-- ---------------------------------------------------------------------
CREATE TABLE Conference (
    id                       INT AUTO_INCREMENT PRIMARY KEY,
    nom                      VARCHAR(255) NOT NULL,
    id_intervenant           INT NULL,
    email_pro                VARCHAR(255) NULL,
    nom_intervenant          VARCHAR(255) NULL,
    description              TEXT NULL,
    date                     DATETIME NOT NULL,
    duree_minutes            INT NOT NULL,
    nombre_places            INT NULL,
    visibilite               BOOLEAN NOT NULL DEFAULT FALSE,
    enregistrement_autorise  BOOLEAN NOT NULL DEFAULT FALSE,
    lieu                     VARCHAR(255) NOT NULL DEFAULT 'Amphi',
    id_createur              INT NOT NULL,
    id_prof_referent         INT NULL,

    CONSTRAINT ck_conference_duree CHECK (duree_minutes > 0),
    CONSTRAINT ck_conference_places CHECK (nombre_places IS NULL OR nombre_places >= 0),
    CONSTRAINT fk_conference_intervenant
        FOREIGN KEY (id_intervenant) REFERENCES User (id) ON DELETE SET NULL,
    CONSTRAINT fk_conference_createur
        FOREIGN KEY (id_createur) REFERENCES User (id) ON DELETE RESTRICT,
    CONSTRAINT fk_conference_prof_referent
        FOREIGN KEY (id_prof_referent) REFERENCES User (id) ON DELETE SET NULL,
    INDEX idx_conference_date (date)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- conference_classe : quelles classes sont invitées à une conférence
-- ---------------------------------------------------------------------
CREATE TABLE conference_classe (
    id_conference  INT NOT NULL,
    id_classe      INT NOT NULL,

    PRIMARY KEY (id_conference, id_classe),
    CONSTRAINT fk_cc_conference
        FOREIGN KEY (id_conference) REFERENCES Conference (id) ON DELETE CASCADE,
    CONSTRAINT fk_cc_classe
        FOREIGN KEY (id_classe) REFERENCES Classe (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Inscription
-- ---------------------------------------------------------------------
CREATE TABLE Inscription (
    id_user           INT NOT NULL,
    id_conference     INT NOT NULL,
    date_inscription  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id_user, id_conference),
    CONSTRAINT fk_inscription_user
        FOREIGN KEY (id_user) REFERENCES User (id) ON DELETE CASCADE,
    CONSTRAINT fk_inscription_conference
        FOREIGN KEY (id_conference) REFERENCES Conference (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Presence
-- mode : 'QR', 'code' ou 'manuellement'
-- valide_par : NULL si scan QR
-- ---------------------------------------------------------------------
CREATE TABLE Presence (
    id_user          INT NOT NULL,
    id_conference    INT NOT NULL,
    mode             ENUM('QR', 'code', 'manuellement') NOT NULL,
    valide_par       INT NULL,
    date_validation  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id_user, id_conference),
    CONSTRAINT fk_presence_user
        FOREIGN KEY (id_user) REFERENCES User (id) ON DELETE CASCADE,
    CONSTRAINT fk_presence_conference
        FOREIGN KEY (id_conference) REFERENCES Conference (id) ON DELETE CASCADE,
    CONSTRAINT fk_presence_valide_par
        FOREIGN KEY (valide_par) REFERENCES User (id) ON DELETE SET NULL
) ENGINE=InnoDB;
