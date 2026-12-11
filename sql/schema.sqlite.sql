-- Équivalent SQLite de schema.sql, pour le DÉVELOPPEMENT LOCAL uniquement.
-- Production : MariaDB avec sql/schema.sql.
PRAGMA foreign_keys = OFF;
DROP TABLE IF EXISTS journal; DROP TABLE IF EXISTS matchs; DROP TABLE IF EXISTS equipes;
DROP TABLE IF EXISTS niveaux; DROP TABLE IF EXISTS ecoles; DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS reglages; DROP TABLE IF EXISTS tentatives_connexion; DROP TABLE IF EXISTS admins;
PRAGMA foreign_keys = ON;

CREATE TABLE admins (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nom TEXT NOT NULL,
  email TEXT NOT NULL UNIQUE,
  mot_de_passe_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'saisie' CHECK (role IN ('super','admin','saisie')),
  terrains TEXT NULL,
  actif INTEGER NOT NULL DEFAULT 1,
  cree_le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  derniere_connexion TEXT NULL
);
CREATE TABLE tentatives_connexion (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT, ip TEXT,
  le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_tc_email ON tentatives_connexion (email, le);
CREATE INDEX idx_tc_ip ON tentatives_connexion (ip, le);
CREATE TABLE categories (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  code TEXT NOT NULL UNIQUE,
  nom TEXT NOT NULL
);
CREATE TABLE ecoles (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nom TEXT NOT NULL UNIQUE
);
CREATE TABLE niveaux (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  code TEXT NOT NULL UNIQUE,
  libelle TEXT NOT NULL,
  categorie_id INTEGER NOT NULL REFERENCES categories(id),
  terrain INTEGER NOT NULL,
  ordre INTEGER NOT NULL
);
CREATE TABLE equipes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ecole_id INTEGER NOT NULL REFERENCES ecoles(id),
  niveau_id INTEGER NOT NULL REFERENCES niveaux(id),
  poule TEXT NOT NULL CHECK (poule IN ('A','B','U')),
  ordre INTEGER NOT NULL,
  classe TEXT NULL,
  nom_affiche TEXT NULL,
  responsable TEXT NULL,
  joueurs TEXT NULL,
  notes TEXT NULL
);
CREATE TABLE matchs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  niveau_id INTEGER NOT NULL REFERENCES niveaux(id),
  ordre INTEGER NOT NULL,
  phase TEXT NOT NULL CHECK (phase IN ('poule','classement')),
  poule TEXT NULL CHECK (poule IN ('A','B','U')),
  place INTEGER NULL,
  equipe_a_id INTEGER NULL REFERENCES equipes(id),
  equipe_b_id INTEGER NULL REFERENCES equipes(id),
  ref_a TEXT NULL,
  ref_b TEXT NULL,
  heure_prevue TEXT NULL,
  heure_forcee TEXT NULL,
  statut TEXT NOT NULL DEFAULT 'a_venir' CHECK (statut IN ('a_venir','en_cours','termine')),
  score_a INTEGER NULL,
  score_b INTEGER NULL,
  forfait TEXT NULL CHECK (forfait IN ('A','B')),
  version INTEGER NOT NULL DEFAULT 0,
  modifie_par INTEGER NULL REFERENCES admins(id) ON DELETE SET NULL,
  modifie_le TEXT NULL,
  UNIQUE (niveau_id, ordre)
);
CREATE TABLE reglages (
  id INTEGER PRIMARY KEY DEFAULT 1,
  nom_tournoi TEXT NOT NULL DEFAULT 'Tournoi de rugby des écoles',
  date_tournoi TEXT NULL,
  lieu TEXT NULL,
  annonce TEXT NULL,
  debut TEXT NOT NULL DEFAULT '09:30:00',
  duree INTEGER NOT NULL DEFAULT 10,
  pause INTEGER NOT NULL DEFAULT 5,
  pts_victoire INTEGER NOT NULL DEFAULT 3,
  pts_nul INTEGER NOT NULL DEFAULT 2,
  pts_defaite INTEGER NOT NULL DEFAULT 1,
  pts_forfait INTEGER NOT NULL DEFAULT 0,
  ecart_max INTEGER NOT NULL DEFAULT 5,
  mode_general TEXT NOT NULL DEFAULT 'categories' CHECK (mode_general IN ('categories','equipes')),
  url_site TEXT NULL
);
CREATE TABLE journal (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  admin_id INTEGER NULL REFERENCES admins(id) ON DELETE SET NULL,
  action TEXT NOT NULL,
  cible TEXT NULL,
  avant TEXT NULL,
  apres TEXT NULL,
  le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_journal_le ON journal (le);
CREATE INDEX idx_journal_cible ON journal (cible);
INSERT INTO reglages (id) VALUES (1);
