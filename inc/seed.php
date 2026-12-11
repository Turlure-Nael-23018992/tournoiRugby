<?php
/*
 * Données initiales du tournoi (§ 3) et (ré)initialisation de la base.
 * Pour modifier les équipes avant le tournoi : éditer donnees_tournoi() puis
 * relancer  php bin/init.php  (ou « Réinitialiser » dans admin/donnees.php).
 */
declare(strict_types=1);

require_once __DIR__ . '/calc.php';

function donnees_tournoi(): array
{
    // Poules identiques des niveaux A, B, C (catégorie 1)
    $cat1 = [
        'A' => [['La Bastide', 'CM2'], ['Les Moulières', 'CM2'], ['Mirabeau', 'CM2']],
        'B' => [['Cabrière', 'CM2/CM1'], ['Cucuron', 'CM2/CM1'], ['La Motte', 'CM2/CM1']],
    ];
    // Poules identiques des niveaux A', B', C' (catégorie 2)
    $cat2 = [
        'A' => [['Mirabeau', 'CM1'], ['Les Moulières', 'CM1'], ['La Bastide', 'CM1/CE2']],
        'B' => [['La Motte', 'CE2'], ['Cucuron', 'CM1/CE2'], ['Cabrière', 'CE2/CE1']],
    ];

    return [
        'categories' => [
            ['code' => 'cat1', 'nom' => 'CM2 / CM1'],
            ['code' => 'cat2', 'nom' => 'CM1 / CE'],
        ],
        'ecoles' => ['Cabrière', 'Cucuron', 'La Bastide', 'La Motte', 'Les Moulières', 'Mirabeau'],
        'niveaux' => [
            ['code' => 'A',  'libelle' => 'A',  'cat' => 'cat1', 'terrain' => 1, 'poules' => $cat1],
            ['code' => 'B',  'libelle' => 'B',  'cat' => 'cat1', 'terrain' => 2, 'poules' => $cat1],
            ['code' => 'C',  'libelle' => 'C',  'cat' => 'cat1', 'terrain' => 3, 'poules' => $cat1],
            ['code' => 'D',  'libelle' => 'D',  'cat' => 'cat1', 'terrain' => 4, 'poules' => [
                'U' => [['Cabrière', 'CM2/CM1'], ['Cucuron', 'CM2/CM1'], ['La Bastide', 'CM2'],
                        ['Les Moulières', 'CM2'], ['Mirabeau', 'CM2']],
            ]],
            ['code' => 'A2', 'libelle' => "A'", 'cat' => 'cat2', 'terrain' => 5, 'poules' => $cat2],
            ['code' => 'B2', 'libelle' => "B'", 'cat' => 'cat2', 'terrain' => 6, 'poules' => $cat2],
            ['code' => 'C2', 'libelle' => "C'", 'cat' => 'cat2', 'terrain' => 7, 'poules' => $cat2],
            ['code' => 'D2', 'libelle' => "D'", 'cat' => 'cat2', 'terrain' => 8, 'poules' => [
                // [À CONFIRMER] classes de Cabrière et Cucuron en D' (valeurs provisoires)
                'U' => [['Cabrière', 'CE2/CE1'], ['Cucuron', 'CM1/CE2'], ['La Bastide', 'CM1/CE2'],
                        ['Mirabeau', 'CM1']],
            ]],
        ],
    ];
}

/** Ligne de réglages par défaut si absente. */
function assurer_reglages(PDO $db): void
{
    $n = (int) $db->query('SELECT COUNT(*) FROM reglages')->fetchColumn();
    if ($n === 0) {
        $db->exec('INSERT INTO reglages (id) VALUES (1)');
    }
}

/** Vide les tables du tournoi (sans toucher aux comptes ni au journal). */
function vider_tables_tournoi(PDO $db): void
{
    foreach (['matchs', 'equipes', 'niveaux', 'ecoles', 'categories'] as $t) {
        $db->exec("DELETE FROM $t");
    }
}

/**
 * (Ré)initialise équipes et matchs depuis donnees_tournoi(). Idempotent.
 * Conserve les réglages existants, les comptes et le journal.
 * Renvoie un résumé (nombre d'écoles, niveaux, équipes, matchs).
 */
function seed_tournoi(PDO $db): array
{
    $data = donnees_tournoi();
    $db->beginTransaction();
    try {
        assurer_reglages($db);
        vider_tables_tournoi($db);

        $catIds = [];
        $st = $db->prepare('INSERT INTO categories (code, nom) VALUES (?, ?)');
        foreach ($data['categories'] as $c) {
            $st->execute([$c['code'], $c['nom']]);
            $catIds[$c['code']] = (int) $db->lastInsertId();
        }

        $ecoleIds = [];
        $st = $db->prepare('INSERT INTO ecoles (nom) VALUES (?)');
        foreach ($data['ecoles'] as $nom) {
            $st->execute([$nom]);
            $ecoleIds[$nom] = (int) $db->lastInsertId();
        }

        $reg = $db->query('SELECT debut, duree, pause FROM reglages WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        $stNiv = $db->prepare('INSERT INTO niveaux (code, libelle, categorie_id, terrain, ordre) VALUES (?, ?, ?, ?, ?)');
        $stEq = $db->prepare('INSERT INTO equipes (ecole_id, niveau_id, poule, ordre, classe) VALUES (?, ?, ?, ?, ?)');
        $stM = $db->prepare('INSERT INTO matchs (niveau_id, ordre, phase, poule, place, equipe_a_id, equipe_b_id, ref_a, ref_b, heure_prevue)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $nbEq = 0;
        $nbM = 0;
        foreach ($data['niveaux'] as $i => $n) {
            $stNiv->execute([$n['code'], $n['libelle'], $catIds[$n['cat']], $n['terrain'], $i + 1]);
            $nivId = (int) $db->lastInsertId();

            $poulesIds = [];
            foreach ($n['poules'] as $poule => $equipes) {
                foreach ($equipes as $k => [$ecole, $classe]) {
                    if (!isset($ecoleIds[$ecole])) {
                        throw new RuntimeException("École inconnue : $ecole");
                    }
                    $stEq->execute([$ecoleIds[$ecole], $nivId, $poule, $k + 1, $classe]);
                    $poulesIds[$poule][] = (int) $db->lastInsertId();
                    $nbEq++;
                }
            }

            foreach (generer_matchs_niveau($poulesIds) as $m) {
                $stM->execute([$nivId, $m['ordre'], $m['phase'], $m['poule'], $m['place'],
                    $m['equipe_a_id'], $m['equipe_b_id'], $m['ref_a'], $m['ref_b'],
                    heure_prevue((string) $reg['debut'], $m['ordre'], (int) $reg['duree'], (int) $reg['pause'])]);
                $nbM++;
            }
        }
        $db->commit();
    } catch (Throwable $ex) {
        $db->rollBack();
        throw $ex;
    }
    return ['ecoles' => count($ecoleIds), 'niveaux' => count($data['niveaux']), 'equipes' => $nbEq, 'matchs' => $nbM];
}
