<?php
/*
 * Moteur de calcul du tournoi (§ 4 et § 9 du plan).
 * Fonctions PURES : aucune requête SQL, uniquement des tableaux en entrée/sortie.
 * Testées par bin/test_calc.php.
 *
 * Forme des données attendues (clés minimales) :
 *   reglages : pts_victoire, pts_nul, pts_defaite, pts_forfait, ecart_max, mode_general
 *   equipe   : id, ecole_id, niveau_id, poule, nom (libellé affiché)
 *   match    : id, niveau_id, ordre, phase, poule, place, equipe_a_id, equipe_b_id,
 *              ref_a, ref_b, statut, score_a, score_b, forfait
 */
declare(strict_types=1);

/** Score attribué au vainqueur d'un match gagné par forfait. */
function score_forfait(array $r): int
{
    return (int) $r['ecart_max'] > 0 ? (int) $r['ecart_max'] : 5;
}

/** Différence d'essais plafonnée à ±ecart_max (0 = pas de plafond). */
function diff_plafonnee(int $diff, array $r): int
{
    $max = (int) $r['ecart_max'];
    if ($max <= 0) {
        return $diff;
    }
    return max(-$max, min($max, $diff));
}

/**
 * Résultat d'un match terminé : issue, points, essais et différence plafonnée
 * pour chaque camp. Renvoie null si le match n'est pas terminé ou incomplet.
 */
function resultat_match(array $m, array $r): ?array
{
    if (($m['statut'] ?? '') !== 'termine' || empty($m['equipe_a_id']) || empty($m['equipe_b_id'])) {
        return null;
    }
    $forfait = $m['forfait'] ?? null;
    if ($forfait === 'A') {
        $sa = 0;
        $sb = score_forfait($r);
    } elseif ($forfait === 'B') {
        $sa = score_forfait($r);
        $sb = 0;
    } else {
        $sa = (int) ($m['score_a'] ?? 0);
        $sb = (int) ($m['score_b'] ?? 0);
    }

    $issue = static function (int $pour, int $contre, bool $estForfait) : string {
        if ($estForfait) {
            return 'F';
        }
        return $pour > $contre ? 'V' : ($pour === $contre ? 'N' : 'D');
    };
    $points = [
        'V' => (int) $r['pts_victoire'],
        'N' => (int) $r['pts_nul'],
        'D' => (int) $r['pts_defaite'],
        'F' => (int) $r['pts_forfait'],
    ];
    $ia = $issue($sa, $sb, $forfait === 'A');
    $ib = $issue($sb, $sa, $forfait === 'B');

    return [
        'score_a' => $sa,
        'score_b' => $sb,
        'a' => ['equipe_id' => (int) $m['equipe_a_id'], 'issue' => $ia, 'pts' => $points[$ia],
                'pour' => $sa, 'contre' => $sb, 'diff' => diff_plafonnee($sa - $sb, $r)],
        'b' => ['equipe_id' => (int) $m['equipe_b_id'], 'issue' => $ib, 'pts' => $points[$ib],
                'pour' => $sb, 'contre' => $sa, 'diff' => diff_plafonnee($sb - $sa, $r)],
        // id de l'équipe gagnante, null si nul
        'vainqueur' => $sa > $sb ? (int) $m['equipe_a_id'] : ($sb > $sa ? (int) $m['equipe_b_id'] : null),
    ];
}

/** Ligne de statistiques vide pour une équipe. */
function ligne_vide(array $equipe): array
{
    return [
        'equipe_id' => (int) $equipe['id'],
        'nom' => (string) ($equipe['nom'] ?? ''),
        'J' => 0, 'V' => 0, 'N' => 0, 'D' => 0, 'F' => 0,
        'pour' => 0, 'contre' => 0, 'diff' => 0, 'pts' => 0,
    ];
}

/** Ajoute le résultat d'un camp à une ligne de statistiques. */
function cumuler(array &$ligne, array $camp): void
{
    $ligne['J']++;
    $ligne[$camp['issue']]++;
    $ligne['pour'] += $camp['pour'];
    $ligne['contre'] += $camp['contre'];
    $ligne['diff'] += $camp['diff'];
    $ligne['pts'] += $camp['pts'];
}

/** Comparaison alphabétique insensible à la casse et aux accents. */
function cmp_alpha(string $a, string $b): int
{
    $norm = static function (string $s): string {
        $s = mb_strtolower($s);
        return strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c']);
    };
    return strcmp($norm($a), $norm($b)) ?: strcmp($a, $b);
}

/**
 * Classement d'une poule (§ 4.2).
 * Tri : points, diff. plafonnée, essais marqués, confrontation directe, alphabétique.
 * Renvoie ['lignes' => [...avec 'rang'], 'complete' => bool, 'joues' => n, 'total' => n].
 */
function classement_poule(array $equipes, array $matchs, array $r): array
{
    $lignes = [];
    foreach ($equipes as $eq) {
        $lignes[(int) $eq['id']] = ligne_vide($eq);
    }
    $joues = 0;
    $total = 0;
    $resultats = [];
    foreach ($matchs as $m) {
        if (($m['phase'] ?? 'poule') !== 'poule') {
            continue;
        }
        $total++;
        $res = resultat_match($m, $r);
        if ($res === null) {
            continue;
        }
        $joues++;
        $resultats[] = $res;
        foreach (['a', 'b'] as $c) {
            if (isset($lignes[$res[$c]['equipe_id']])) {
                cumuler($lignes[$res[$c]['equipe_id']], $res[$c]);
            }
        }
    }

    // 1) points, 2) diff, 3) essais marqués
    $cle = static fn(array $l): array => [$l['pts'], $l['diff'], $l['pour']];
    $liste = array_values($lignes);
    usort($liste, static fn($x, $y) => $cle($y) <=> $cle($x));

    // 4) confrontation directe au sein de chaque groupe d'ex-aequo, 5) alphabétique
    $trie = [];
    $i = 0;
    $n = count($liste);
    while ($i < $n) {
        $j = $i;
        while ($j + 1 < $n && $cle($liste[$j + 1]) === $cle($liste[$i])) {
            $j++;
        }
        $groupe = array_slice($liste, $i, $j - $i + 1);
        if (count($groupe) > 1) {
            $groupe = departager_confrontation($groupe, $resultats);
        }
        array_push($trie, ...$groupe);
        $i = $j + 1;
    }
    foreach ($trie as $k => &$l) {
        $l['rang'] = $k + 1;
    }
    unset($l);

    return [
        'lignes' => $trie,
        'complete' => $total > 0 && $joues === $total,
        'joues' => $joues,
        'total' => $total,
    ];
}

/** Départage d'ex-aequo par mini-classement de leurs matchs entre eux, puis alphabétique. */
function departager_confrontation(array $groupe, array $resultats): array
{
    $ids = array_column($groupe, 'equipe_id');
    $mini = array_fill_keys($ids, ['pts' => 0, 'diff' => 0]);
    foreach ($resultats as $res) {
        $a = $res['a']['equipe_id'];
        $b = $res['b']['equipe_id'];
        if (isset($mini[$a], $mini[$b])) {
            $mini[$a]['pts'] += $res['a']['pts'];
            $mini[$a]['diff'] += $res['a']['diff'];
            $mini[$b]['pts'] += $res['b']['pts'];
            $mini[$b]['diff'] += $res['b']['diff'];
        }
    }
    usort($groupe, static function ($x, $y) use ($mini) {
        $mx = $mini[$x['equipe_id']];
        $my = $mini[$y['equipe_id']];
        return [$my['pts'], $my['diff']] <=> [$mx['pts'], $mx['diff']]
            ?: cmp_alpha($x['nom'], $y['nom']);
    });
    return $groupe;
}

/** "A1" → "1er poule A", "B3" → "3e poule B". */
function libelle_ref(?string $ref): string
{
    if ($ref === null || strlen($ref) < 2) {
        return 'À déterminer';
    }
    $rang = (int) substr($ref, 1);
    return ($rang === 1 ? '1er' : $rang . 'e') . ' poule ' . $ref[0];
}

/**
 * Détermine les équipes des matchs de classement à partir des classements de poule.
 *  $classements : [niveau_id => ['A' => classement_poule(...), 'B' => ...]]
 * Règles :
 *  - poule complète → l'équipe au rang demandé ; sinon null (affiché « 1er poule A ») ;
 *  - match « à venir » : on remplace par l'équipe attendue (modif à persister) ;
 *  - match commencé ou terminé : on ne touche à rien, mais on signale l'écart.
 * Renvoie ['matchs' => matchs mis à jour, 'modifs' => [id => [a, b]], 'avertissements' => [...]].
 */
function resoudre_matchs_classement(array $matchs, array $classements): array
{
    $modifs = [];
    $avertissements = [];
    foreach ($matchs as &$m) {
        if (($m['phase'] ?? '') !== 'classement') {
            continue;
        }
        $attendu = [];
        foreach (['a', 'b'] as $c) {
            $ref = $m['ref_' . $c] ?? null;
            $attendu[$c] = null;
            if ($ref) {
                $poule = $ref[0];
                $rang = (int) substr($ref, 1);
                $cl = $classements[(int) $m['niveau_id']][$poule] ?? null;
                if ($cl && $cl['complete'] && isset($cl['lignes'][$rang - 1])) {
                    $attendu[$c] = (int) $cl['lignes'][$rang - 1]['equipe_id'];
                }
            }
        }
        $actuel_a = $m['equipe_a_id'] !== null ? (int) $m['equipe_a_id'] : null;
        $actuel_b = $m['equipe_b_id'] !== null ? (int) $m['equipe_b_id'] : null;
        $m['avertissement'] = null;

        if ($attendu['a'] === $actuel_a && $attendu['b'] === $actuel_b) {
            continue;
        }
        if (($m['statut'] ?? 'a_venir') === 'a_venir') {
            $m['equipe_a_id'] = $attendu['a'];
            $m['equipe_b_id'] = $attendu['b'];
            $modifs[(int) $m['id']] = [$attendu['a'], $attendu['b']];
        } else {
            $m['avertissement'] = 'Le classement de poule a changé depuis le début de ce match : '
                . 'les équipes attendues ne sont plus les mêmes. Vérifier et corriger à la main si besoin.';
            $avertissements[(int) $m['id']] = $m['avertissement'];
        }
    }
    unset($m);
    return ['matchs' => $matchs, 'modifs' => $modifs, 'avertissements' => $avertissements];
}

/**
 * Classement final d'un niveau (§ 4.3).
 *  $poules : ['A' => classement_poule, 'B' => ...] ou ['U' => ...]
 *  $matchs_classement : matchs phase 'classement' du niveau (équipes résolues)
 * Renvoie ['lignes' => [['rang', 'equipe_id', 'nom']...], 'complet' => bool].
 */
function classement_final_niveau(array $poules, array $matchs_classement, array $r): array
{
    // Poule unique : le classement de la poule est le classement final.
    if (isset($poules['U'])) {
        $p = $poules['U'];
        if (!$p['complete']) {
            return ['lignes' => [], 'complet' => false];
        }
        $lignes = array_map(static fn($l) => ['rang' => $l['rang'], 'equipe_id' => $l['equipe_id'], 'nom' => $l['nom']], $p['lignes']);
        return ['lignes' => $lignes, 'complet' => true];
    }

    // Deux poules : les matchs de classement donnent les places.
    $rangPoule = [];
    foreach ($poules as $p) {
        foreach ($p['lignes'] as $l) {
            $rangPoule[$l['equipe_id']] = $l;
        }
    }
    $lignes = [];
    $attendus = 0;
    foreach ($matchs_classement as $m) {
        $attendus++;
        $res = resultat_match($m, $r);
        if ($res === null) {
            continue;
        }
        $a = (int) $m['equipe_a_id'];
        $b = (int) $m['equipe_b_id'];
        if ($res['vainqueur'] !== null) {
            $gagnant = $res['vainqueur'];
        } else {
            // Nul : avantage à l'équipe la mieux classée en poule (points, diff, essais, alpha)
            $la = $rangPoule[$a] ?? ['pts' => 0, 'diff' => 0, 'pour' => 0, 'nom' => ''];
            $lb = $rangPoule[$b] ?? ['pts' => 0, 'diff' => 0, 'pour' => 0, 'nom' => ''];
            $cmp = [$lb['pts'], $lb['diff'], $lb['pour']] <=> [$la['pts'], $la['diff'], $la['pour']]
                ?: cmp_alpha($la['nom'], $lb['nom']);
            $gagnant = $cmp <= 0 ? $a : $b;
        }
        $perdant = $gagnant === $a ? $b : $a;
        $place = (int) $m['place'];
        $lignes[] = ['rang' => $place, 'equipe_id' => $gagnant, 'nom' => $rangPoule[$gagnant]['nom'] ?? ''];
        $lignes[] = ['rang' => $place + 1, 'equipe_id' => $perdant, 'nom' => $rangPoule[$perdant]['nom'] ?? ''];
    }
    usort($lignes, static fn($x, $y) => $x['rang'] <=> $y['rang']);
    return ['lignes' => $lignes, 'complet' => $attendus > 0 && count($lignes) === 2 * $attendus];
}

/**
 * Statistiques et score en % de chaque équipe (§ 4.4), sur tous ses matchs terminés
 * (poule et classement). Score null si aucun match terminé.
 * Renvoie [equipe_id => ligne + 'pct'].
 */
function score_equipes(array $equipes, array $matchs, array $r): array
{
    $stats = [];
    foreach ($equipes as $eq) {
        $stats[(int) $eq['id']] = ligne_vide($eq);
    }
    foreach ($matchs as $m) {
        $res = resultat_match($m, $r);
        if ($res === null) {
            continue;
        }
        foreach (['a', 'b'] as $c) {
            $id = $res[$c]['equipe_id'];
            if (isset($stats[$id])) {
                cumuler($stats[$id], $res[$c]);
            }
        }
    }
    $pv = max(1, (int) $r['pts_victoire']);
    foreach ($stats as &$s) {
        $s['pct'] = $s['J'] > 0 ? $s['pts'] / ($s['J'] * $pv) * 100 : null;
    }
    unset($s);
    return $stats;
}

/**
 * Classement équitable des écoles (§ 4.5).
 *  $ecoles  : [['id', 'nom']...]
 *  $equipes : équipes avec 'categorie' (code de catégorie, ex. 'cat1')
 *  $scores  : résultat de score_equipes()
 *  $portee  : code de catégorie ('cat1', 'cat2'…) ou 'general'
 * Renvoie la liste triée des écoles avec rang, pct, nb_equipes, poids, J, V, N, D, F…
 */
function classement_ecoles(array $ecoles, array $equipes, array $scores, string $portee, array $r): array
{
    $mode = $r['mode_general'] ?? 'categories';
    $lignes = [];
    foreach ($ecoles as $ec) {
        $eid = (int) $ec['id'];
        $eqs = array_values(array_filter($equipes, static fn($q) => (int) $q['ecole_id'] === $eid
            && ($portee === 'general' || $q['categorie'] === $portee)));

        $l = ['ecole_id' => $eid, 'nom' => $ec['nom'], 'nb_equipes' => count($eqs),
              'J' => 0, 'V' => 0, 'N' => 0, 'D' => 0, 'F' => 0, 'pour' => 0, 'diff' => 0,
              'pct' => null, 'par_categorie' => []];
        $parCat = [];
        foreach ($eqs as $q) {
            $s = $scores[(int) $q['id']] ?? null;
            if ($s === null) {
                continue;
            }
            foreach (['J', 'V', 'N', 'D', 'F', 'pour', 'diff'] as $k) {
                $l[$k] += $s[$k];
            }
            $parCat[$q['categorie']]['nb'] = ($parCat[$q['categorie']]['nb'] ?? 0) + 1;
            if ($s['pct'] !== null) {
                $parCat[$q['categorie']]['pcts'][] = $s['pct'];
            }
        }
        ksort($parCat);
        $moyennesCat = [];
        $tous = [];
        foreach ($parCat as $code => $pc) {
            $pcts = $pc['pcts'] ?? [];
            $moy = $pcts ? array_sum($pcts) / count($pcts) : null;
            $l['par_categorie'][$code] = ['nb' => $pc['nb'], 'pct' => $moy];
            if ($moy !== null) {
                $moyennesCat[] = $moy;
            }
            array_push($tous, ...$pcts);
        }
        if ($portee !== 'general' || $mode === 'equipes') {
            $l['pct'] = $tous ? array_sum($tous) / count($tous) : null;
        } else {
            $l['pct'] = $moyennesCat ? array_sum($moyennesCat) / count($moyennesCat) : null;
        }
        $l['poids'] = $l['nb_equipes'] > 0 ? 100 / $l['nb_equipes'] : null;
        $l['diff_par_match'] = $l['J'] > 0 ? $l['diff'] / $l['J'] : 0;
        $l['essais_par_match'] = $l['J'] > 0 ? $l['pour'] / $l['J'] : 0;
        $lignes[] = $l;
    }

    // Tri : score (sans score en dernier), diff/match, essais/match, alphabétique.
    usort($lignes, static function ($x, $y) {
        $px = $x['pct'] === null ? -1 : round($x['pct'], 6);
        $py = $y['pct'] === null ? -1 : round($y['pct'], 6);
        return [$py, $y['diff_par_match'], $y['essais_par_match']] <=> [$px, $x['diff_par_match'], $x['essais_par_match']]
            ?: cmp_alpha($x['nom'], $y['nom']);
    });
    foreach ($lignes as $k => &$l) {
        $l['rang'] = $l['pct'] === null ? null : $k + 1;
    }
    unset($l);
    return $lignes;
}

/* ------------------------------------------------------------------------
 * Génération des matchs et des horaires (utilisée par l'initialisation)
 * --------------------------------------------------------------------- */

/** Toutes les paires d'une liste d'ids, par la méthode du cercle (l'exempt tourne). */
function rondes_cercle(array $ids): array
{
    $ids = array_values($ids);
    if (count($ids) % 2 === 1) {
        $ids[] = null; // exempt
    }
    $n = count($ids);
    $rondes = [];
    for ($tour = 0; $tour < $n - 1; $tour++) {
        $ronde = [];
        for ($i = 0; $i < $n / 2; $i++) {
            $x = $ids[$i];
            $y = $ids[$n - 1 - $i];
            if ($x !== null && $y !== null) {
                $ronde[] = [$x, $y];
            }
        }
        $rondes[] = $ronde;
        // rotation : le premier reste fixe
        $dernier = array_pop($ids);
        array_splice($ids, 1, 0, [$dernier]);
    }
    return $rondes;
}

/** Nombre de fois où une équipe joue deux matchs d'affilée dans une séquence. */
function conflits_consecutifs(array $sequence): int
{
    $c = 0;
    for ($i = 1, $n = count($sequence); $i < $n; $i++) {
        if (array_intersect($sequence[$i - 1], $sequence[$i])) {
            $c++;
        }
    }
    return $c;
}

/**
 * Ordonne les matchs d'une poule unique pour minimiser les matchs consécutifs
 * d'une même équipe. Part de l'ordre de la méthode du cercle, puis recherche
 * exhaustive avec élagage (10 matchs au plus : instantané).
 */
function ordonner_sans_enchainement(array $matchs): array
{
    $n = count($matchs);
    $meilleur = $matchs;
    $meilleurCout = conflits_consecutifs($matchs);
    if ($meilleurCout === 0) {
        return $matchs;
    }
    $utilise = array_fill(0, $n, false);
    $seq = [];
    $explorer = function (int $cout) use (&$explorer, &$seq, &$utilise, &$meilleur, &$meilleurCout, $matchs, $n): void {
        if ($cout >= $meilleurCout) {
            return;
        }
        if (count($seq) === $n) {
            $meilleur = $seq;
            $meilleurCout = $cout;
            return;
        }
        for ($i = 0; $i < $n && $meilleurCout > 0; $i++) {
            if ($utilise[$i]) {
                continue;
            }
            $ajout = ($seq && array_intersect(end($seq), $matchs[$i])) ? 1 : 0;
            $utilise[$i] = true;
            $seq[] = $matchs[$i];
            $explorer($cout + $ajout);
            array_pop($seq);
            $utilise[$i] = false;
        }
    };
    $explorer(0);
    return $meilleur;
}

/**
 * Matchs d'un niveau (§ 3.4), dans l'ordre de passage sur le terrain.
 *  $poules : ['A' => [id, id, id], 'B' => [...]] ou ['U' => [id, ...]]
 * Renvoie une liste de matchs (ordre, phase, poule, place, equipe_a_id, equipe_b_id, ref_a, ref_b).
 */
function generer_matchs_niveau(array $poules): array
{
    $matchs = [];
    if (isset($poules['U'])) {
        $paires = array_merge(...rondes_cercle($poules['U']));
        foreach (ordonner_sans_enchainement($paires) as $p) {
            $matchs[] = ['phase' => 'poule', 'poule' => 'U', 'place' => null,
                'equipe_a_id' => $p[0], 'equipe_b_id' => $p[1], 'ref_a' => null, 'ref_b' => null];
        }
    } else {
        $parPoule = [];
        foreach (['A', 'B'] as $p) {
            $parPoule[$p] = array_merge(...rondes_cercle($poules[$p]));
        }
        // Alternance A1, B1, A2, B2, A3, B3 pour laisser souffler les enfants
        $nb = max(count($parPoule['A']), count($parPoule['B']));
        for ($i = 0; $i < $nb; $i++) {
            foreach (['A', 'B'] as $p) {
                if (isset($parPoule[$p][$i])) {
                    [$x, $y] = $parPoule[$p][$i];
                    $matchs[] = ['phase' => 'poule', 'poule' => $p, 'place' => null,
                        'equipe_a_id' => $x, 'equipe_b_id' => $y, 'ref_a' => null, 'ref_b' => null];
                }
            }
        }
        // Matchs de classement : 5e place, 3e place, finale
        $nbParPoule = min(count($poules['A']), count($poules['B']));
        for ($rang = $nbParPoule; $rang >= 1; $rang--) {
            $matchs[] = ['phase' => 'classement', 'poule' => null, 'place' => 2 * $rang - 1,
                'equipe_a_id' => null, 'equipe_b_id' => null, 'ref_a' => 'A' . $rang, 'ref_b' => 'B' . $rang];
        }
    }
    foreach ($matchs as $i => &$m) {
        $m['ordre'] = $i + 1;
    }
    unset($m);
    return $matchs;
}

/** Heure prévue d'un match : debut + (ordre − 1) × (durée + pause). Format HH:MM:SS. */
function heure_prevue(string $debut, int $ordre, int $duree, int $pause): string
{
    [$h, $mi] = array_map('intval', explode(':', $debut));
    $minutes = $h * 60 + $mi + ($ordre - 1) * ($duree + $pause);
    return sprintf('%02d:%02d:00', intdiv($minutes, 60) % 24, $minutes % 60);
}

/** Libellé d'un match de classement d'après sa place. */
function libelle_place(?int $place): string
{
    return match ($place) {
        1 => 'Finale',
        null => '',
        default => 'Match pour la ' . $place . 'e place',
    };
}
