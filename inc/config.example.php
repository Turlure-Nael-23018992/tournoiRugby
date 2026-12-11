<?php
/*
 * Copier ce fichier en inc/config.php puis renseigner les valeurs.
 * inc/config.php n'est PAS versionné (voir .gitignore).
 */
return [
    // --- Base de données (alwaysdata : Bases de données > MySQL) ---
    // Hôte de la forme mysql-<compte>.alwaysdata.net, base <compte>_tournoi
    'db_dsn'  => 'mysql:host=mysql-COMPTE.alwaysdata.net;dbname=COMPTE_tournoi;charset=utf8mb4',
    'db_user' => 'COMPTE',
    'db_pass' => 'MOT_DE_PASSE',

    // En local, sans MariaDB, on peut utiliser SQLite (développement uniquement) :
    // 'db_dsn' => 'sqlite:' . __DIR__ . '/../cache/dev.sqlite',

    // Fuseau horaire du tournoi
    'timezone' => 'Europe/Paris',

    // true en local pour afficher les erreurs PHP ; false en production
    'debug' => false,
];
