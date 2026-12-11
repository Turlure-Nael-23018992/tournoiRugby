<?php
/*
 * Accès aux données : chargement depuis la base, calcul complet, écritures communes.
 */
declare(strict_types=1);

require_once __DIR__ . '/calc.php';
require_once __DIR__ . '/cache.php';
require_once __DIR__ . '/journal.php';

/** Version du format de calculer_tout() / live.json (incrémenter si la structure change). */
const FORMAT_DONNEES = 3;

const REGLAGES_DEFAUT = [
    'id' => 1, 'nom_tournoi' => 'Tournoi de rugby des écoles', 'date_tournoi' => null, 'lieu' => null,
    'annonce' => null, 'debut' => '09:30:00', 'duree' => 10, 'pause' => 5, 'pts_victoire' => 3,
    'pts_nul' => 2, 'pts_defaite' => 1, 'pts_forfait' => 0, 'ecart_max' => 5,
    'mode_general' => 'categories', 'url_site' => null,
];

function charger_reglages(PDO $db): array
{
    $r = $db->query('SELECT * FROM reglages WHERE id = 1')->fetch() ?: [];
    $r = array_merge(REGLAGES_DEFAUT, $r);
    foreach (['duree', 'pause', 'pts_victoire', 'pts_nul', 'pts_defaite', 'pts_forfait', 'ecart_max'] as $k) {
        $r[$k] = (int) $r[$k];
    }
    return $r;
}

/** Normalise les colonnes entières d'une ligne (MariaDB/SQLite renvoient parfois des chaînes). */
function entiers(array $ligne, array $cles): array
{
    foreach ($cles as $k) {
        if (array_key_exists($k, $ligne) && $ligne[$k] !== null) {
            $ligne[$k] = (int) $ligne[$k];
        }
    }
    return $ligne;
}

/** "09:30:00" → "09:30" */
function hm(?string $t): string
{
    return $t ? substr($t, 0, 5) : '';
}

/** Libellé d'une équipe : nom affiché, sinon « École Classe ». */
function nom_equipe(array $eq, string $ecole): string
{
    if (!empty($eq['nom_affiche'])) {
        return $eq['nom_affiche'];
    }
    return trim($ecole . ' ' . ($eq['classe'] ?? ''));
}

/**
 * Charge tout le tournoi, applique le moteur de calcul et renvoie la structure
 * utilisée par les pages publiques, l'admin et live.json.
 */
function calculer_tout(PDO $db): array
{
    $r = charger_reglages($db);

    $categories = [];
    foreach ($db->query('SELECT * FROM categories ORDER BY id') as $c) {
        $categories[(int) $c['id']] = ['id' => (int) $c['id'], 'code' => $c['code'], 'nom' => $c['nom']];
    }
    $ecoles = [];
    foreach ($db->query('SELECT * FROM ecoles ORDER BY nom') as $e) {
        $ecoles[(int) $e['id']] = ['id' => (int) $e['id'], 'nom' => $e['nom']];
    }
    uasort($ecoles, static fn($a, $b) => cmp_alpha($a['nom'], $b['nom']));

    $niveaux = [];
    foreach ($db->query('SELECT * FROM niveaux ORDER BY ordre') as $n) {
        $n = entiers($n, ['id', 'categorie_id', 'terrain', 'ordre']);
        $n['categorie'] = $categories[$n['categorie_id']]['code'] ?? '';
        $niveaux[$n['id']] = $n;
    }

    $equipes = [];
    foreach ($db->query('SELECT * FROM equipes ORDER BY niveau_id, poule, ordre') as $q) {
        $q = entiers($q, ['id', 'ecole_id', 'niveau_id', 'ordre']);
        $niv = $niveaux[$q['niveau_id']];
        $q['ecole'] = $ecoles[$q['ecole_id']]['nom'] ?? '';
        $q['nom'] = nom_equipe($q, $q['ecole']);
        $q['niveau'] = $niv['code'];
        $q['niveau_libelle'] = $niv['libelle'];
        $q['categorie'] = $niv['categorie'];
        $q['terrain'] = $niv['terrain'];
        $equipes[$q['id']] = $q;
    }

    $matchs = [];
    foreach ($db->query('SELECT * FROM matchs ORDER BY niveau_id, ordre') as $m) {
        $matchs[] = entiers($m, ['id', 'niveau_id', 'ordre', 'place', 'equipe_a_id', 'equipe_b_id',
            'score_a', 'score_b', 'version', 'modifie_par']);
    }

    // Classements de poule
    $classements = [];
    foreach ($niveaux as $nid => $n) {
        $poules = [];
        foreach ($equipes as $q) {
            if ($q['niveau_id'] === $nid) {
                $poules[$q['poule']][] = $q;
            }
        }
        ksort($poules);
        foreach ($poules as $p => $eqs) {
            $ms = array_filter($matchs, static fn($m) => $m['niveau_id'] === $nid && $m['phase'] === 'poule' && $m['poule'] === $p);
            $classements[$nid][$p] = classement_poule($eqs, $ms, $r);
        }
    }

    // Matchs de classement
    $resolution = resoudre_matchs_classement($matchs, $classements);
    $matchs = $resolution['matchs'];

    // Classements finaux
    foreach ($niveaux as $nid => &$n) {
        $mc = array_values(array_filter($matchs, static fn($m) => $m['niveau_id'] === $nid && $m['phase'] === 'classement'));
        $n['poules'] = $classements[$nid] ?? [];
        $n['final'] = classement_final_niveau($n['poules'], $mc, $r);
        $n['nb_matchs'] = count(array_filter($matchs, static fn($m) => $m['niveau_id'] === $nid));
        $n['nb_termines'] = count(array_filter($matchs, static fn($m) => $m['niveau_id'] === $nid && $m['statut'] === 'termine'));
    }
    unset($n);

    // Scores des équipes et des écoles
    $scores = score_equipes($equipes, $matchs, $r);
    foreach ($equipes as $id => &$q) {
        $q['stats'] = $scores[$id];
    }
    unset($q);
    $classEcoles = [];
    foreach ($categories as $c) {
        $classEcoles[$c['code']] = classement_ecoles($ecoles, $equipes, $scores, $c['code'], $r);
    }
    $classEcoles['general'] = classement_ecoles($ecoles, $equipes, $scores, 'general', $r);

    // Enrichissement des matchs pour l'affichage
    foreach ($matchs as &$m) {
        $niv = $niveaux[$m['niveau_id']];
        $m['heure'] = hm($m['heure_forcee'] ?: $m['heure_prevue']);
        $m['terrain'] = $niv['terrain'];
        $m['niveau'] = $niv['code'];
        $m['niveau_libelle'] = $niv['libelle'];
        $m['categorie'] = $niv['categorie'];
        $m['libelle'] = $m['phase'] === 'classement'
            ? libelle_place($m['place'])
            : ($m['poule'] === 'U' ? 'Poule unique' : 'Poule ' . $m['poule']);
        foreach (['a', 'b'] as $c) {
            $eid = $m['equipe_' . $c . '_id'];
            $m['nom_' . $c] = $eid ? ($equipes[$eid]['nom'] ?? '?') : libelle_ref($m['ref_' . $c]);
            $m['ecole_' . $c] = $eid ? ($equipes[$eid]['ecole_id'] ?? null) : null;
        }
        $res = resultat_match($m, $r);
        $m['vainqueur'] = $res['vainqueur'] ?? null;
        if ($res !== null) {
            $m['score_a'] = $res['score_a'];
            $m['score_b'] = $res['score_b'];
        }
    }
    unset($m);
    usort($matchs, static fn($x, $y) => [$x['heure'], $x['terrain'], $x['ordre']] <=> [$y['heure'], $y['terrain'], $y['ordre']]);

    $parCode = [];
    foreach ($niveaux as $n) {
        $parCode[$n['code']] = $n;
    }
    $catParCode = [];
    foreach ($categories as $c) {
        $catParCode[$c['code']] = $c;
    }

    return [
        'format' => FORMAT_DONNEES,
        'maj' => maintenant(),
        'tournoi' => $r,
        'categories' => $catParCode,
        'ecoles' => $ecoles,
        'niveaux' => $parCode,
        'equipes' => $equipes,
        'matchs' => $matchs,
        'ecoles_classement' => $classEcoles,
        '_modifs' => $resolution['modifs'],
        '_avertissements' => $resolution['avertissements'],
    ];
}

/**
 * À appeler après chaque écriture côté admin :
 * persiste les équipes des matchs de classement, puis régénère le cache public.
 * Renvoie la structure calculée à jour.
 */
function apres_ecriture(PDO $db): array
{
    $calc = calculer_tout($db);
    $persistes = $calc['_modifs'];
    if ($persistes) {
        $st = $db->prepare("UPDATE matchs SET equipe_a_id = ?, equipe_b_id = ?, version = version + 1
                            WHERE id = ? AND statut = 'a_venir'");
        foreach ($calc['_modifs'] as $id => [$a, $b]) {
            $st->execute([$a, $b, $id]);
        }
        $calc = calculer_tout($db);
    }
    regen_live_cache($calc);
    $calc['_persistes'] = $persistes;
    return $calc;
}

/** Recalcule heure_prevue de tous les matchs à partir des réglages. */
function recalculer_horaires(PDO $db): int
{
    $r = charger_reglages($db);
    $st = $db->prepare('UPDATE matchs SET heure_prevue = ? WHERE id = ?');
    $n = 0;
    $db->beginTransaction();
    foreach ($db->query('SELECT id, ordre FROM matchs')->fetchAll() as $m) {
        $st->execute([heure_prevue((string) $r['debut'], (int) $m['ordre'], $r['duree'], $r['pause']), (int) $m['id']]);
        $n++;
    }
    $db->commit();
    return $n;
}

/** Un match brut (avec le libellé de terrain) ou null. */
function charger_match(PDO $db, int $id): ?array
{
    $st = $db->prepare('SELECT m.*, n.terrain FROM matchs m JOIN niveaux n ON n.id = m.niveau_id WHERE m.id = ?');
    $st->execute([$id]);
    $m = $st->fetch();
    return $m ? entiers($m, ['id', 'niveau_id', 'ordre', 'place', 'equipe_a_id', 'equipe_b_id',
        'score_a', 'score_b', 'version', 'modifie_par', 'terrain']) : null;
}

/** Noms des administrateurs indexés par id (pour afficher « modifié par »). */
function noms_admins(PDO $db): array
{
    $noms = [];
    foreach ($db->query('SELECT id, nom FROM admins') as $a) {
        $noms[(int) $a['id']] = $a['nom'];
    }
    return $noms;
}

/** Tables du tournoi exportées / importées, dans l'ordre d'insertion. */
const TABLES_TOURNOI = [
    'reglages' => ['id', 'nom_tournoi', 'date_tournoi', 'lieu', 'annonce', 'debut', 'duree', 'pause',
        'pts_victoire', 'pts_nul', 'pts_defaite', 'pts_forfait', 'ecart_max', 'mode_general', 'url_site'],
    'categories' => ['id', 'code', 'nom'],
    'ecoles' => ['id', 'nom'],
    'niveaux' => ['id', 'code', 'libelle', 'categorie_id', 'terrain', 'ordre'],
    'equipes' => ['id', 'ecole_id', 'niveau_id', 'poule', 'ordre', 'classe', 'nom_affiche', 'responsable', 'joueurs', 'notes'],
    'matchs' => ['id', 'niveau_id', 'ordre', 'phase', 'poule', 'place', 'equipe_a_id', 'equipe_b_id', 'ref_a', 'ref_b',
        'heure_prevue', 'heure_forcee', 'statut', 'score_a', 'score_b', 'forfait', 'version', 'modifie_par', 'modifie_le'],
];

/** Export complet du tournoi en tableau (pour JSON). */
function exporter_tournoi(PDO $db): array
{
    $export = ['application' => 'tournoi-rugby', 'format' => 1, 'exporte_le' => maintenant()];
    foreach (TABLES_TOURNOI as $table => $cols) {
        $export[$table] = $db->query('SELECT ' . implode(', ', $cols) . " FROM $table ORDER BY id")->fetchAll();
    }
    return $export;
}

/** Dump SQL (MariaDB) des tables du tournoi. */
function exporter_sql(PDO $db): string
{
    $out = "-- Export du tournoi de rugby — " . maintenant() . "\n"
        . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSTART TRANSACTION;\n";
    foreach (array_reverse(array_keys(TABLES_TOURNOI)) as $table) {
        $out .= "DELETE FROM `$table`;\n";
    }
    foreach (TABLES_TOURNOI as $table => $cols) {
        $lignes = $db->query('SELECT ' . implode(', ', $cols) . " FROM $table ORDER BY id")->fetchAll();
        foreach ($lignes as $l) {
            $vals = array_map(static fn($v) => $v === null ? 'NULL' : (is_int($v) ? (string) $v : $db->quote((string) $v)), array_values($l));
            $out .= "INSERT INTO `$table` (`" . implode('`, `', $cols) . '`) VALUES (' . implode(', ', $vals) . ");\n";
        }
    }
    return $out . "COMMIT;\nSET FOREIGN_KEY_CHECKS = 1;\n";
}

/**
 * Importe un export JSON (remplace tout le tournoi, garde comptes et journal).
 * Lève une exception (et ne modifie rien) si le contenu est invalide.
 */
function importer_tournoi(PDO $db, array $data): array
{
    if (($data['application'] ?? '') !== 'tournoi-rugby') {
        throw new InvalidArgumentException("Ce fichier n'est pas un export du tournoi.");
    }
    foreach (TABLES_TOURNOI as $table => $cols) {
        if (!isset($data[$table]) || !is_array($data[$table])) {
            throw new InvalidArgumentException("Table « $table » absente du fichier.");
        }
    }
    $admins = array_map('intval', $db->query('SELECT id FROM admins')->fetchAll(PDO::FETCH_COLUMN));
    $compte = [];
    $db->beginTransaction();
    try {
        vider_tables_tournoi($db);
        $db->exec('DELETE FROM reglages');
        foreach (TABLES_TOURNOI as $table => $cols) {
            $st = $db->prepare("INSERT INTO $table (" . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')');
            foreach ($data[$table] as $ligne) {
                if (!is_array($ligne)) {
                    throw new InvalidArgumentException("Ligne invalide dans « $table ».");
                }
                $vals = [];
                foreach ($cols as $c) {
                    $v = $ligne[$c] ?? null;
                    if (is_array($v)) {
                        throw new InvalidArgumentException("Valeur invalide pour $table.$c.");
                    }
                    if ($table === 'matchs' && $c === 'modifie_par' && $v !== null && !in_array((int) $v, $admins, true)) {
                        $v = null; // compte inexistant sur ce serveur
                    }
                    $vals[] = $v;
                }
                $st->execute($vals);
            }
            $compte[$table] = count($data[$table]);
        }
        $db->commit();
    } catch (Throwable $ex) {
        $db->rollBack();
        throw $ex;
    }
    return $compte;
}

/** Sauvegarde automatique (avant reset / import) dans sauvegardes/. Renvoie le nom du fichier. */
function sauvegarde_auto(PDO $db, string $motif): string
{
    $dir = RACINE . '/sauvegardes';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $nom = 'sauvegarde-' . date('Ymd-His') . '-' . preg_replace('/[^a-z0-9]/', '', strtolower($motif)) . '.json';
    file_put_contents($dir . '/' . $nom, json_encode(exporter_tournoi($db), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    return $nom;
}

function liste_sauvegardes(): array
{
    $fichiers = glob(RACINE . '/sauvegardes/sauvegarde-*.json') ?: [];
    rsort($fichiers);
    return array_map('basename', $fichiers);
}
