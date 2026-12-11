<?php
/*
 * Simule un tournoi complet avec des scores aléatoires (répétition, tests).
 *   php bin/simulation.php           joue tous les matchs (poules puis classement)
 *   php bin/simulation.php --moitie  ne joue que la moitié des matchs de chaque terrain
 *   php bin/simulation.php --effacer remet tous les matchs « À venir »
 * Passe par les mêmes fonctions que l'admin (remplissage des matchs de classement, cache).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require __DIR__ . '/../inc/bootstrap.php';
require_once RACINE . '/inc/repo.php';

$db = db();
if (in_array('--effacer', $argv, true)) {
    $db->exec("UPDATE matchs SET statut = 'a_venir', score_a = NULL, score_b = NULL, forfait = NULL, version = version + 1, modifie_par = NULL, modifie_le = NULL");
    apres_ecriture($db);
    echo "Scores effacés.\n";
    exit;
}
$moitie = in_array('--moitie', $argv, true);
mt_srand((int) ($argv[array_search('--graine', $argv, true) + 1] ?? time()));

$st = $db->prepare("UPDATE matchs SET statut = 'termine', score_a = ?, score_b = ?, forfait = ?, version = version + 1, modifie_le = ? WHERE id = ?");
$joues = 0;
// Deux passes : poules, puis classement (dont les équipes se remplissent entre-temps)
foreach (['poule', 'classement'] as $phase) {
    $q = $db->prepare("SELECT id, niveau_id, ordre, equipe_a_id, equipe_b_id FROM matchs WHERE phase = ? AND statut <> 'termine' ORDER BY niveau_id, ordre");
    $q->execute([$phase]);
    foreach ($q->fetchAll() as $m) {
        if ($moitie && (int) $m['ordre'] > 5) {
            continue;
        }
        if (!$m['equipe_a_id'] || !$m['equipe_b_id']) {
            continue;
        }
        $forfait = mt_rand(1, 40) === 1 ? (mt_rand(0, 1) ? 'A' : 'B') : null;
        $sa = $forfait === 'A' ? 0 : ($forfait === 'B' ? 5 : mt_rand(0, 6));
        $sb = $forfait === 'B' ? 0 : ($forfait === 'A' ? 5 : mt_rand(0, 6));
        $st->execute([$sa, $sb, $forfait, maintenant(), (int) $m['id']]);
        $joues++;
    }
    apres_ecriture($db);
}

$calc = calculer_tout($db);
echo "$joues matchs joués.\n\nClassement général des écoles :\n";
foreach ($calc['ecoles_classement']['general'] as $l) {
    printf("  %s. %-15s %6s %%  (%d équipes, %d matchs, %dV %dN %dD %dF)\n", $l['rang'] ?? '-', $l['nom'],
        $l['pct'] === null ? '—' : number_format($l['pct'], 1, ',', ''), $l['nb_equipes'], $l['J'], $l['V'], $l['N'], $l['D'], $l['F']);
}
echo "\nVainqueurs par niveau :\n";
foreach ($calc['niveaux'] as $n) {
    $p = $n['final']['lignes'][0] ?? null;
    printf("  %-3s %s\n", $n['libelle'], $p ? $calc['equipes'][$p['equipe_id']]['nom'] : '(incomplet)');
}
