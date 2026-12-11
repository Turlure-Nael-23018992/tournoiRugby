<?php
/*
 * Tests du moteur de calcul (sans base de données, sans PHPUnit).
 *   php bin/test_calc.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require __DIR__ . '/../inc/calc.php';
require __DIR__ . '/../inc/seed.php';

$R = ['pts_victoire' => 3, 'pts_nul' => 2, 'pts_defaite' => 1, 'pts_forfait' => 0,
      'ecart_max' => 5, 'mode_general' => 'categories'];
$echecs = 0;
$total = 0;

function verifier(string $nom, bool $ok, string $detail = ''): void
{
    global $echecs, $total;
    $total++;
    if ($ok) {
        echo "OK      $nom\n";
    } else {
        $echecs++;
        echo "ÉCHEC   $nom" . ($detail !== '' ? "  ($detail)" : '') . "\n";
    }
}

function m(int $id, ?int $a, ?int $b, ?int $sa, ?int $sb, string $statut = 'termine', array $extra = []): array
{
    return array_merge(['id' => $id, 'niveau_id' => 1, 'ordre' => $id, 'phase' => 'poule', 'poule' => 'A',
        'place' => null, 'equipe_a_id' => $a, 'equipe_b_id' => $b, 'ref_a' => null, 'ref_b' => null,
        'statut' => $statut, 'score_a' => $sa, 'score_b' => $sb, 'forfait' => null], $extra);
}

function eq(int $id, string $nom, int $ecole = 1, string $poule = 'A', string $cat = 'cat1'): array
{
    return ['id' => $id, 'nom' => $nom, 'ecole_id' => $ecole, 'niveau_id' => 1, 'poule' => $poule, 'categorie' => $cat];
}

// --- 1. Victoire / nul / défaite / forfait --------------------------------
$r = resultat_match(m(1, 1, 2, 3, 1), $R);
verifier('victoire = 3 pts, défaite = 1 pt', $r['a']['pts'] === 3 && $r['b']['pts'] === 1 && $r['a']['issue'] === 'V' && $r['b']['issue'] === 'D');
$r = resultat_match(m(1, 1, 2, 2, 2), $R);
verifier('nul = 2 pts chacun', $r['a']['pts'] === 2 && $r['b']['pts'] === 2 && $r['vainqueur'] === null);
$r = resultat_match(m(1, 1, 2, null, null, 'termine', ['forfait' => 'A']), $R);
verifier('forfait : 0 pt, perd 0–5, adversaire 3 pts',
    $r['a']['pts'] === 0 && $r['a']['issue'] === 'F' && $r['score_a'] === 0 && $r['score_b'] === 5
    && $r['b']['pts'] === 3 && $r['vainqueur'] === 2);
verifier('match non terminé ignoré', resultat_match(m(1, 1, 2, 4, 0, 'en_cours'), $R) === null);

// --- 2. Plafond d'écart ----------------------------------------------------
$r = resultat_match(m(1, 1, 2, 12, 0), $R);
verifier('écart plafonné à ±5', $r['a']['diff'] === 5 && $r['b']['diff'] === -5 && $r['a']['pour'] === 12);
$r = resultat_match(m(1, 1, 2, 12, 0), ['ecart_max' => 0] + $R);
verifier('écart_max = 0 : pas de plafond', $r['a']['diff'] === 12);

// --- 3. Départage par confrontation directe --------------------------------
// « Zèbre » (1) et « Alpha » (2) : mêmes points (6), même diff (0), mêmes essais (3).
// Zèbre a battu Alpha → Zèbre devant malgré l'ordre alphabétique.
$equipes = [eq(1, 'Zèbre'), eq(2, 'Alpha'), eq(3, 'Gamma'), eq(4, 'Delta')];
$matchs = [
    m(1, 1, 2, 2, 1), m(2, 1, 3, 0, 1), m(3, 1, 4, 1, 1),
    m(4, 2, 3, 1, 0), m(5, 2, 4, 1, 1), m(6, 3, 4, 0, 0),
];
$cl = classement_poule($equipes, $matchs, $R);
$l = $cl['lignes'];
verifier('ex-aequo à 6 pts / diff 0 / 3 essais', $l[0]['pts'] === 6 && $l[1]['pts'] === 6 && $l[0]['diff'] === 0 && $l[1]['diff'] === 0 && $l[0]['pour'] === 3 && $l[1]['pour'] === 3);
verifier('départage par confrontation directe', $l[0]['nom'] === 'Zèbre' && $l[1]['nom'] === 'Alpha', $l[0]['nom'] . ' / ' . $l[1]['nom']);
verifier('poule complète 6/6', $cl['complete'] && $cl['joues'] === 6 && $cl['total'] === 6);

// --- 4. Remplissage automatique des matchs de classement ------------------
$equipesA = [eq(11, 'A-un'), eq(12, 'A-deux'), eq(13, 'A-trois')];
$equipesB = [eq(21, 'B-un', 1, 'B'), eq(22, 'B-deux', 1, 'B'), eq(23, 'B-trois', 1, 'B')];
$poolA = [m(1, 11, 12, 3, 0), m(3, 11, 13, 3, 0), m(5, 12, 13, 2, 0)];
$poolB = [m(2, 21, 22, 3, 0, 'termine', ['poule' => 'B']), m(4, 21, 23, 3, 0, 'termine', ['poule' => 'B']),
          m(6, 22, 23, 2, 0, 'a_venir', ['poule' => 'B', 'score_a' => null, 'score_b' => null])];
$classement = [
    m(7, null, null, null, null, 'a_venir', ['phase' => 'classement', 'poule' => null, 'place' => 5, 'ref_a' => 'A3', 'ref_b' => 'B3']),
    m(8, null, null, null, null, 'a_venir', ['phase' => 'classement', 'poule' => null, 'place' => 3, 'ref_a' => 'A2', 'ref_b' => 'B2']),
    m(9, null, null, null, null, 'a_venir', ['phase' => 'classement', 'poule' => null, 'place' => 1, 'ref_a' => 'A1', 'ref_b' => 'B1']),
];
$cls = [1 => ['A' => classement_poule($equipesA, $poolA, $R), 'B' => classement_poule($equipesB, $poolB, $R)]];
$res = resoudre_matchs_classement(array_merge($poolA, $poolB, $classement), $cls);
$finale = $res['matchs'][8];
verifier('poule B incomplète : finale côté B vide', $finale['equipe_a_id'] === 11 && $finale['equipe_b_id'] === null);
verifier('libellé « 1er poule B »', libelle_ref('B1') === '1er poule B' && libelle_ref('A3') === '3e poule A');

$poolB[2] = m(6, 22, 23, 2, 0, 'termine', ['poule' => 'B']);
$cls = [1 => ['A' => classement_poule($equipesA, $poolA, $R), 'B' => classement_poule($equipesB, $poolB, $R)]];
$res = resoudre_matchs_classement(array_merge($poolA, $poolB, $classement), $cls);
[$m5, $m3, $m1] = array_slice($res['matchs'], 6, 3);
verifier('finale remplie automatiquement (1er A vs 1er B)', $m1['equipe_a_id'] === 11 && $m1['equipe_b_id'] === 21);
verifier('match pour la 3e et la 5e place remplis', $m3['equipe_a_id'] === 12 && $m3['equipe_b_id'] === 22 && $m5['equipe_a_id'] === 13 && $m5['equipe_b_id'] === 23);
verifier('modifications à persister listées', count($res['modifs']) === 3);

// Match de classement déjà commencé : on ne change rien, avertissement
$commence = $classement;
$commence[2] = array_merge($commence[2], ['equipe_a_id' => 12, 'equipe_b_id' => 21, 'statut' => 'en_cours']);
$res2 = resoudre_matchs_classement(array_merge($poolA, $poolB, $commence), $cls);
verifier('match commencé : équipes conservées + avertissement',
    $res2['matchs'][8]['equipe_a_id'] === 12 && isset($res2['avertissements'][9]));

// --- 5. Classement final avec match de classement nul ----------------------
$joues = [$m5, $m3, $m1];
$joues[0] = array_merge($joues[0], ['statut' => 'termine', 'score_a' => 1, 'score_b' => 0]); // 13 bat 23
$joues[1] = array_merge($joues[1], ['statut' => 'termine', 'score_a' => 0, 'score_b' => 2]); // 22 bat 12
$joues[2] = array_merge($joues[2], ['statut' => 'termine', 'score_a' => 1, 'score_b' => 1]); // nul en finale
// A-un (11) : 6 pts, diff +6 ; B-un (21) : 6 pts, diff +6, 6 essais… → égalité parfaite, on départage
// en rendant B-un meilleur : un essai de plus en poule.
$poolB[0] = m(2, 21, 22, 4, 0, 'termine', ['poule' => 'B']);
$poulesFin = ['A' => classement_poule($equipesA, $poolA, $R), 'B' => classement_poule($equipesB, $poolB, $R)];
$fin = classement_final_niveau($poulesFin, $joues, $R);
$rangs = array_column($fin['lignes'], 'equipe_id', 'rang');
verifier('finale nulle : avantage au mieux classé en poule (B-un)', $rangs[1] === 21 && $rangs[2] === 11, json_encode($rangs));
verifier('places 3 à 6 attribuées', $rangs[3] === 22 && $rangs[4] === 12 && $rangs[5] === 13 && $rangs[6] === 23 && $fin['complet']);

// Poule unique : classement de poule = classement final
$fu = classement_final_niveau(['U' => classement_poule($equipes, $matchs, $R)], [], $R);
verifier('poule unique : classement final = classement de poule', $fu['complet'] && $fu['lignes'][0]['nom'] === 'Zèbre');

// --- 6. Score des écoles : La Motte 63,0 % vs Mirabeau 66,7 % -------------
// Chaque équipe joue contre des adversaires « Autre » (école 99) de la catégorie 2.
$ecoles = [['id' => 1, 'nom' => 'La Motte'], ['id' => 2, 'nom' => 'Mirabeau']];
$eqs = [];
$ms = [];
$adv = 1000;
$mid = 100;
$profils = [
    // [école, issues]
    [1, ['V', 'V', 'V']],        // 9/9
    [1, ['V', 'D', 'D']],        // 5/9
    [1, ['D', 'D', 'D']],        // 3/9
    [1, []],                     // équipe sans match : exclue de la moyenne
    [2, ['V', 'V', 'V']],        // 9/9
    [2, ['V', 'N', 'N']],        // 7/9
    [2, ['V', 'D', 'D']],        // 5/9
    [2, ['D', 'D', 'D', 'D']],   // 4/12
];
foreach ($profils as $i => [$ecole, $issues]) {
    $id = $i + 1;
    $eqs[] = eq($id, "Équipe $id", $ecole);
    foreach ($issues as $is) {
        $adv++;
        $eqs[] = eq($adv, "Adv $adv", 99, 'A', 'cat2');
        [$sa, $sb] = ['V' => [2, 0], 'N' => [1, 1], 'D' => [0, 2]][$is];
        $ms[] = m(++$mid, $id, $adv, $sa, $sb);
    }
}
$scores = score_equipes($eqs, $ms, $R);
verifier('score équipe 7/9 = 77,8 %', abs($scores[6]['pct'] - 77.777) < 0.01);
verifier('score équipe 4/12 = 33,3 %', abs($scores[8]['pct'] - 33.333) < 0.01);
verifier('équipe sans match : pas de score', $scores[4]['pct'] === null);
$ce = classement_ecoles($ecoles, $eqs, $scores, 'cat1', $R);
$parNom = array_column($ce, null, 'nom');
verifier('La Motte = 63,0 %', round($parNom['La Motte']['pct'], 1) === 63.0, (string) $parNom['La Motte']['pct']);
verifier('Mirabeau = 66,7 %', round($parNom['Mirabeau']['pct'], 1) === 66.7, (string) $parNom['Mirabeau']['pct']);
verifier('Mirabeau 1re, La Motte 2e', $ce[0]['nom'] === 'Mirabeau' && $ce[1]['nom'] === 'La Motte');
verifier('poids : 4 équipes = 25 % chacune', $parNom['Mirabeau']['nb_equipes'] === 4 && $parNom['Mirabeau']['poids'] == 25);

// Général : moyenne des catégories (50/50) vs moyenne des équipes
$eqsG = [eq(1, 'X1', 1, 'A', 'cat1'), eq(2, 'X2', 1, 'A', 'cat1'), eq(3, 'X3', 1, 'A', 'cat2'), eq(9, 'Adv', 99)];
$msG = [m(1, 1, 9, 2, 0), m(2, 2, 9, 2, 0), m(3, 3, 9, 0, 2)]; // cat1 : 100 %, 100 % ; cat2 : 33,3 %
$sG = score_equipes($eqsG, $msG, $R);
$gCat = classement_ecoles([['id' => 1, 'nom' => 'X']], $eqsG, $sG, 'general', $R)[0]['pct'];
$gEq = classement_ecoles([['id' => 1, 'nom' => 'X']], $eqsG, $sG, 'general', ['mode_general' => 'equipes'] + $R)[0]['pct'];
verifier('général mode catégories = (100 + 33,3) / 2', abs($gCat - 66.667) < 0.01, (string) $gCat);
verifier('général mode équipes = (100 + 100 + 33,3) / 3', abs($gEq - 77.778) < 0.01, (string) $gEq);

// --- 7. Génération des matchs ----------------------------------------------
$total2 = 0;
$nbParNiveau = [];
$conflitsEvitables = 0;
foreach (donnees_tournoi()['niveaux'] as $n) {
    $ids = [];
    $k = 0;
    foreach ($n['poules'] as $p => $l) {
        foreach ($l as $_) {
            $ids[$p][] = ++$k;
        }
    }
    $gen = generer_matchs_niveau($ids);
    $nbParNiveau[$n['libelle']] = count($gen);
    $total2 += count($gen);
    $seq = array_map(static fn($x) => array_filter([$x['equipe_a_id'], $x['equipe_b_id']]), array_filter($gen, static fn($x) => $x['phase'] === 'poule'));
    $c = conflits_consecutifs(array_values($seq));
    // Poule de 4 : 2 enchaînements inévitables ; sinon 0
    $min = isset($ids['U']) && count($ids['U']) === 4 ? 2 : 0;
    if ($c > $min) {
        $conflitsEvitables++;
    }
    if (!isset($ids['U'])) {
        $places = array_column(array_filter($gen, static fn($x) => $x['phase'] === 'classement'), 'place');
        verifier("niveau {$n['libelle']} : ordre 5e, 3e, finale", $places === [5, 3, 1]);
        $poulesOrdre = implode('', array_map(static fn($x) => $x['poule'], array_slice($gen, 0, 6)));
        verifier("niveau {$n['libelle']} : alternance des poules", $poulesOrdre === 'ABABAB');
    }
}
verifier('70 matchs générés (9 × 6 + 10 + 6)', $total2 === 70, (string) $total2);
verifier('D : 10 matchs, D\' : 6 matchs', $nbParNiveau['D'] === 10 && $nbParNiveau["D'"] === 6);
verifier('aucun enchaînement évitable', $conflitsEvitables === 0);
verifier('horaires : 09:30 + 2 × 15 min = 10:00', heure_prevue('09:30:00', 3, 10, 5) === '10:00:00');

echo "\n" . ($echecs === 0 ? "OK — $total tests réussis.\n" : "$echecs échec(s) sur $total tests.\n");
exit($echecs === 0 ? 0 : 1);
