<?php
/*
 * Initialisation / remise à zéro du tournoi (CLI uniquement).
 *
 *   php bin/init.php            recrée catégories, écoles, niveaux, équipes et les 70 matchs
 *   php bin/init.php --schema   (re)crée d'abord TOUTES les tables (efface aussi comptes et journal !)
 *
 * Idempotent : sans --schema, ne touche ni aux comptes, ni au journal, ni aux réglages.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require __DIR__ . '/../inc/bootstrap.php';
require_once RACINE . '/inc/seed.php';
require_once RACINE . '/inc/repo.php';

$db = db();

if (in_array('--schema', $argv, true)) {
    $fichier = RACINE . '/sql/' . (db_est_sqlite($db) ? 'schema.sqlite.sql' : 'schema.sql');
    echo "Création des tables depuis " . basename($fichier) . "…\n";
    $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($fichier));
    foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $instr) {
        $db->exec(rtrim($instr, ';'));
    }
}

$r = seed_tournoi($db);
log_action(null, 'init', 'cli', null, $r);
regen_live_cache();

printf("OK : %d écoles, %d niveaux, %d équipes, %d matchs.\n", $r['ecoles'], $r['niveaux'], $r['equipes'], $r['matchs']);
