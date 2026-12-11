# Tournoi de rugby des écoles

Site du tournoi : 6 écoles, 8 terrains, 45 équipes, 70 matchs.
Les parents suivent les matchs, les scores en direct et les classements en scannant un QR code.
Les organisateurs saisissent les scores depuis leur téléphone.

PHP 8.2+ sans framework, MariaDB (PDO), CSS pur, JavaScript minimal. Aucune dépendance externe.

## Arborescence

| Chemin | Rôle |
|---|---|
| `index.php`, `classements.php`, `ecoles.php`, `equipes.php`, `equipe.php` | pages publiques (lisent `cache/live.json`, aucun SQL) |
| `api/live.php` | JSON public servi depuis le cache (ETag, 304, gzip) |
| `admin/` | espace organisateurs (scores, feuilles, équipes, réglages, QR, données, comptes, journal) |
| `inc/calc.php` | **tous les calculs** (fonctions pures, testées) |
| `inc/repo.php` | chargement depuis la base, `calculer_tout()`, export/import |
| `inc/seed.php` | **données initiales** (écoles, équipes, poules) : c'est ici qu'on change une équipe avant le tournoi |
| `inc/auth.php`, `inc/csrf.php` | sessions, rôles, droits par terrain, anti-bruteforce, CSRF |
| `bin/` | scripts en ligne de commande (init, création d'admin, tests, simulation) |
| `sql/schema.sql` | schéma MariaDB (`schema.sqlite.sql` sert uniquement au développement local) |

`inc/`, `bin/`, `sql/`, `cache/` et `sauvegardes/` sont interdits en accès web (`.htaccess`).

## Développement local

```bash
cp inc/config.example.php inc/config.php   # puis choisir la ligne SQLite pour travailler sans MariaDB
php bin/init.php --schema                   # crée les tables et le tournoi
php bin/create_admin.php                    # premier super-admin
php bin/test_calc.php                       # tests du moteur de calcul → « OK »
php bin/simulation.php                      # (facultatif) remplit des scores aléatoires
php -S localhost:8000 bin/router.php        # http://localhost:8000
```

`php bin/simulation.php --effacer` remet tous les matchs « À venir ».

## Déploiement sur alwaysdata

1. **Site** : dans *Web > Sites*, créer un site de type **PHP** (version 8.2 ou plus) dont la racine est le dossier du projet (par exemple `/home/COMPTE/www/`).
2. **Base** : dans *Bases de données > MySQL*, créer la base (par exemple `COMPTE_bd`) et un utilisateur qui y a accès.
3. **Fichiers** : envoyer le projet par SFTP (`ssh-COMPTE.alwaysdata.net`), ou en SSH : `git clone` / `git pull` dans `~/www`.
4. **Configuration** : copier `inc/config.example.php` en `inc/config.php` sur le serveur et renseigner l'hôte (`mysql-COMPTE.alwaysdata.net`), la base, l'utilisateur et le mot de passe, avec `'debug' => false`.
5. **Tables et données**, en SSH depuis le dossier du site :
   ```bash
   php bin/init.php --schema    # crée les tables (EFFACE tout, y compris les comptes) puis le tournoi
   php bin/create_admin.php     # premier super-admin
   ```
   Si le schéma a déjà été importé avec phpMyAdmin (onglet *Importer*, fichier `sql/schema.sql`), lancer seulement `php bin/init.php`.
6. **Droits d'écriture** : `chmod 775 cache sauvegardes`. PHP doit pouvoir y écrire.
7. **HTTPS** : dans *Web > Sites > modifier*, cocher *Forcer HTTPS*. Le `.htaccess` redirige aussi en HTTPS.
8. **Réglages** : se connecter sur `/admin/`, puis renseigner dans *Réglages* le nom, la date, le lieu, les horaires et l'**adresse du site**. Créer les comptes de saisie dans *Comptes*.
9. **QR codes** : dans *QR code*, vérifier l'adresse, puis imprimer l'affiche générale et une affiche par terrain.

À chaque mise à jour du code, supprimer `cache/live.json*` : le cache se régénère tout seul.

### Déploiement automatique (GitHub Actions)

Chaque push sur `main` lance [.github/workflows/deploiement.yml](.github/workflows/deploiement.yml) :
vérification de la syntaxe PHP, tests du calcul, envoi par `rsync` vers `www/` sur alwaysdata, vidage du cache,
puis contrôle que le site répond et que `inc/config.php` reste interdit.
On peut aussi le relancer à la main : onglet *Actions* > *Déploiement alwaysdata* > *Run workflow*.

Mise en place, une seule fois :

```bash
ssh-keygen -t ed25519 -N "" -C "deploiement-github" -f ~/.ssh/deploy_tournoi
ssh-copy-id -i ~/.ssh/deploy_tournoi.pub tournoirugby@ssh-tournoirugby.alwaysdata.net
cat ~/.ssh/deploy_tournoi      # à copier dans le secret GitHub ALWAYSDATA_SSH_KEY
```

Le secret se crée dans *Settings > Secrets and variables > Actions > New repository secret*.
Le serveur garde ses fichiers propres (`inc/config.php`, `cache/`, `sauvegardes/`), jamais écrasés.
Les fichiers supprimés du dépôt ne sont pas supprimés du serveur : à faire à la main si besoin.

Quota gratuit de 100 Mo : le code pèse moins de 1 Mo, la base quelques centaines de Ko. Penser à supprimer de temps en temps les vieilles sauvegardes dans `sauvegardes/`.

## Rôles

| | Saisie | Admin | Super-admin |
|---|---|---|---|
| Saisir les scores | ses terrains | ✅ | ✅ |
| Équipes, réglages, QR, export | | ✅ | ✅ |
| Barème, comptes, import, remise à zéro, journal | | | ✅ |

Pour un compte Saisie, si aucun terrain n'est coché, il a accès à tous les terrains.

## Règles de calcul

* Victoire 3, nul 2, défaite 1, forfait 0. L'équipe forfait perd 0–5. Tout le barème se règle dans *Réglages*.
* Classement de poule : points, différence d'essais plafonnée à ±5 par match, essais marqués, confrontation directe, ordre alphabétique.
* Les matchs de classement (5e, 3e, finale) se remplissent dès que les deux poules sont terminées. Si un score de poule est corrigé après coup, les matchs de classement pas encore commencés sont recalculés. Ceux déjà commencés sont signalés à l'admin.
* Score d'une équipe = points ÷ (matchs joués × 3).
* Score d'une école = moyenne de ses équipes, de sorte que chaque équipe pèse 100 % ÷ nombre d'équipes. Le général est la moyenne des 2 catégories, ou de toutes les équipes, au choix dans le barème.

## Jour J

* **La veille** : faire une répétition avec de faux scores, puis *Données > Effacer tous les scores* (taper `RESET`). Ce bouton garde les équipes, à la différence de « Réinitialiser ».
* **Toutes les heures** : *Données > Exporter en JSON*, et garder le fichier sur un téléphone ou un ordinateur.
* **Plan B papier** : dans *Feuilles*, imprimer une feuille par terrain, puis saisir les scores après coup.
* **Affichage** : un QR code par terrain, plus un à l'accueil.
* **Conflit de saisie** : si deux personnes modifient le même match, la seconde reçoit « Match modifié par X entre-temps ». Elle vérifie alors le score affiché et recommence.

## Points encore à confirmer

* Classe de Cabrière et de Cucuron en D'. Valeurs provisoires dans `inc/seed.php`, modifiables aussi dans *Admin > Équipes*.
* Date, lieu, heure du premier match, durée et pause (dans *Réglages*).
* Mode du classement général (dans *Réglages > Barème*).
* Adresse finale du site (dans *Réglages* ou *QR code*).
