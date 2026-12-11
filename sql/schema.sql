-- Schéma MariaDB du tournoi de rugby des écoles (InnoDB, utf8mb4)
-- Import : phpMyAdmin (onglet Importer) ou  mysql -h HOTE -u USER -p BASE < sql/schema.sql
-- ATTENTION : supprime les tables existantes.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS journal, matchs, equipes, niveaux, ecoles, categories, reglages, tentatives_connexion, admins;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(80) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  mot_de_passe_hash VARCHAR(255) NOT NULL,
  role ENUM('super','admin','saisie') NOT NULL DEFAULT 'saisie',
  terrains VARCHAR(40) NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  derniere_connexion DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tentatives_connexion (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190),
  ip VARCHAR(45),
  le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_tc_email (email, le),
  INDEX idx_tc_ip (ip, le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(10) NOT NULL UNIQUE,
  nom VARCHAR(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ecoles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE niveaux (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(5) NOT NULL UNIQUE,
  libelle VARCHAR(5) NOT NULL,
  categorie_id INT NOT NULL,
  terrain TINYINT NOT NULL,
  ordre TINYINT NOT NULL,
  CONSTRAINT fk_niveau_cat FOREIGN KEY (categorie_id) REFERENCES categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE equipes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ecole_id INT NOT NULL,
  niveau_id INT NOT NULL,
  poule ENUM('A','B','U') NOT NULL,
  ordre TINYINT NOT NULL,
  classe VARCHAR(20) NULL,
  nom_affiche VARCHAR(100) NULL,
  responsable VARCHAR(100) NULL,
  joueurs TEXT NULL,
  notes TEXT NULL,
  CONSTRAINT fk_equipe_ecole FOREIGN KEY (ecole_id) REFERENCES ecoles(id),
  CONSTRAINT fk_equipe_niveau FOREIGN KEY (niveau_id) REFERENCES niveaux(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE matchs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  niveau_id INT NOT NULL,
  ordre TINYINT NOT NULL,
  phase ENUM('poule','classement') NOT NULL,
  poule ENUM('A','B','U') NULL,
  place TINYINT NULL,
  equipe_a_id INT NULL,
  equipe_b_id INT NULL,
  ref_a VARCHAR(3) NULL,
  ref_b VARCHAR(3) NULL,
  heure_prevue TIME NULL,
  heure_forcee TIME NULL,
  statut ENUM('a_venir','en_cours','termine') NOT NULL DEFAULT 'a_venir',
  score_a TINYINT UNSIGNED NULL,
  score_b TINYINT UNSIGNED NULL,
  forfait ENUM('A','B') NULL,
  version INT NOT NULL DEFAULT 0,
  modifie_par INT NULL,
  modifie_le DATETIME NULL,
  UNIQUE KEY uq_match_niveau_ordre (niveau_id, ordre),
  CONSTRAINT fk_match_niveau FOREIGN KEY (niveau_id) REFERENCES niveaux(id),
  CONSTRAINT fk_match_eq_a FOREIGN KEY (equipe_a_id) REFERENCES equipes(id),
  CONSTRAINT fk_match_eq_b FOREIGN KEY (equipe_b_id) REFERENCES equipes(id),
  CONSTRAINT fk_match_admin FOREIGN KEY (modifie_par) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reglages (
  id TINYINT PRIMARY KEY DEFAULT 1,
  nom_tournoi VARCHAR(120) NOT NULL DEFAULT 'Tournoi de rugby des écoles',
  date_tournoi DATE NULL,
  lieu VARCHAR(120) NULL,
  annonce VARCHAR(255) NULL,
  debut TIME NOT NULL DEFAULT '09:30:00',
  duree TINYINT NOT NULL DEFAULT 10,
  pause TINYINT NOT NULL DEFAULT 5,
  pts_victoire TINYINT NOT NULL DEFAULT 3,
  pts_nul TINYINT NOT NULL DEFAULT 2,
  pts_defaite TINYINT NOT NULL DEFAULT 1,
  pts_forfait TINYINT NOT NULL DEFAULT 0,
  ecart_max TINYINT NOT NULL DEFAULT 5,
  mode_general ENUM('categories','equipes') NOT NULL DEFAULT 'categories',
  url_site VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE journal (
  id INT AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NULL,
  action VARCHAR(40) NOT NULL,
  cible VARCHAR(60) NULL,
  avant JSON NULL,
  apres JSON NULL,
  le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_journal_le (le),
  INDEX idx_journal_cible (cible),
  CONSTRAINT fk_journal_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO reglages (id) VALUES (1);
