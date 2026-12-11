<?php
/*
 * Écran principal du jour J : saisie des scores.
 * Chaque bouton envoie un POST classique ; admin.js l'intercepte en fetch quand c'est possible.
 * Verrouillage optimiste : chaque formulaire envoie la version du match.
 */
declare(strict_types=1);

require __DIR__ . '/../inc/admin.php';

$u = require_role('saisie');
$db = db();

const ACTIONS = ['set', 'plus_a', 'plus_b', 'moins_a', 'moins_b', 'en_cours', 'termine', 'forfait_a', 'forfait_b', 'effacer'];

/** Paramètres de filtre conservés après une action (sans JS). */
function retour_valide(string $q): string
{
    return preg_match('/^[a-z0-9_=&]*$/i', $q) ? $q : '';
}

/** Carte de saisie d'un match. $m vient de calculer_tout(). */
function carte_admin(array $m, array $noms, string $retour): string
{
    $saisissable = $m['equipe_a_id'] && $m['equipe_b_id'];
    $statut = $m['statut'];
    $classe = 'carte-admin st-' . $statut . ($saisissable ? '' : ' inactif');
    $val = static fn(string $c) => $m['score_' . $c] === null ? '' : (string) (int) $m['score_' . $c];
    ob_start(); ?>
<article class="<?= e($classe) ?>" id="m<?= (int) $m['id'] ?>">
  <div class="match-tete">
    <span class="heure"><?= e($m['heure']) ?></span>
    <span>T<?= (int) $m['terrain'] ?> · Niv. <?= e($m['niveau_libelle']) ?> · <?= e($m['libelle']) ?></span>
    <?= $m['forfait'] ? '<span class="badge forfait">Forfait ' . e($m['forfait']) . '</span>'
        : ($statut === 'en_cours' ? '<span class="badge direct"><span class="point"></span>En cours</span>'
        : '<span class="badge ' . e($statut) . '">' . e(libelle_statut($statut)) . '</span>') ?>
  </div>
  <?php if (!empty($m['avertissement'])): ?><p class="ca-alerte"><?= e($m['avertissement']) ?></p><?php endif; ?>
  <?php if (!$saisissable): ?>
    <p><strong><?= e($m['nom_a']) ?></strong> vs <strong><?= e($m['nom_b']) ?></strong></p>
    <p class="ca-info">Équipes connues quand les poules seront terminées.</p>
  <?php else: ?>
  <form method="post" action="scores.php" class="form-match">
    <?= csrf_field() ?>
    <input type="hidden" name="match_id" value="<?= (int) $m['id'] ?>">
    <input type="hidden" name="version" value="<?= (int) $m['version'] ?>">
    <input type="hidden" name="retour" value="<?= e($retour) ?>">
    <button type="submit" name="action" value="set" class="visuellement-cache" tabindex="-1">Enregistrer</button>
    <?php foreach (['a' => 'A', 'b' => 'B'] as $c => $L): ?>
    <div class="ca-eq">
      <span class="nom<?= $m['vainqueur'] === $m['equipe_' . $c . '_id'] ? ' gagnant' : '' ?>"><small><?= $L ?></small><?= e($m['nom_' . $c]) ?></span>
      <button type="submit" name="action" value="moins_<?= $c ?>" class="moins" aria-label="Retirer un essai à <?= e($m['nom_' . $c]) ?>">−1</button>
      <input type="number" name="score_<?= $c ?>" value="<?= $val($c) ?>" min="0" max="99" inputmode="numeric" aria-label="Score <?= e($m['nom_' . $c]) ?>">
      <button type="submit" name="action" value="plus_<?= $c ?>" class="plus" aria-label="Ajouter un essai à <?= e($m['nom_' . $c]) ?>">+1</button>
    </div>
    <?php endforeach; ?>
    <div class="ca-actions">
      <button type="submit" name="action" value="set" class="enreg">Enregistrer le score</button>
      <?php if ($statut !== 'en_cours' || $m['forfait']): ?><button type="submit" name="action" value="en_cours" class="encours">▶ En cours</button><?php endif; ?>
      <?php if ($statut !== 'termine'): ?><button type="submit" name="action" value="termine" class="termine">✔ Terminé</button><?php endif; ?>
      <button type="submit" name="action" value="forfait_a" class="forfait">Forfait A</button>
      <button type="submit" name="action" value="forfait_b" class="forfait">Forfait B</button>
      <button type="submit" name="action" value="effacer" class="effacer">↺ Effacer</button>
    </div>
  </form>
  <?php endif; ?>
  <?php if ($m['modifie_le']): ?>
    <p class="ca-info">Modifié par <?= e($noms[$m['modifie_par']] ?? '?') ?> à <?= e(substr($m['modifie_le'], 11, 5)) ?></p>
  <?php endif; ?>
</article>
<?php
    return (string) ob_get_clean();
}

/** Recherche un match calculé par id. */
function match_calcule(array $calc, int $id): ?array
{
    foreach ($calc['matchs'] as $m) {
        if ($m['id'] === $id) {
            return $m;
        }
    }
    return null;
}

/* ------------------------------------------------------------------------
 * Traitement d'une action (POST)
 * --------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['match_id'] ?? 0);
    $version = (int) ($_POST['version'] ?? -1);
    $action = (string) ($_POST['action'] ?? '');
    $retour = retour_valide((string) ($_POST['retour'] ?? ''));
    $urlRetour = 'scores.php' . ($retour ? '?' . $retour : '') . '#m' . $id;

    $repondre = function (bool $ok, string $message, ?array $calc = null, bool $recharger = false) use ($db, $id, $urlRetour, $retour) {
        if (veut_json()) {
            $calc ??= calculer_tout($db);
            $m = match_calcule($calc, $id);
            repondre_json(['ok' => $ok, 'message' => $message, 'recharger' => $recharger,
                'html' => $m ? carte_admin($m, noms_admins($db), $retour) : '']);
        }
        flash($ok ? 'ok' : 'erreur', $message);
        rediriger($urlRetour);
    };

    if (!in_array($action, ACTIONS, true)) {
        $repondre(false, 'Action inconnue.');
    }
    $m = charger_match($db, $id);
    if (!$m) {
        $repondre(false, 'Match introuvable.');
    }
    if (!peut_saisir_terrain($u, $m['terrain'])) {
        refuser("Tu n'as pas le droit de saisir sur le terrain {$m['terrain']}.");
    }
    if (!$m['equipe_a_id'] || !$m['equipe_b_id']) {
        $repondre(false, 'Ce match de classement attend encore ses équipes.');
    }
    if ($m['version'] !== $version) {
        $par = noms_admins($db)[$m['modifie_par']] ?? 'un autre organisateur';
        $repondre(false, "Match modifié par $par entre-temps : vérifie le score affiché et recommence.", null, !veut_json());
    }

    // Confirmation de l'effacement sans JavaScript
    if ($action === 'effacer' && empty($_POST['confirme']) && !veut_json()) {
        $calc = calculer_tout($db);
        $mc = match_calcule($calc, $id);
        admin_debut('Effacer un match', 'scores', $u);
        ?>
        <div class="carte">
          <h2>Effacer ce match ?</h2>
          <p><?= e($mc['nom_a']) ?> – <?= e($mc['nom_b']) ?> (<?= e($mc['heure']) ?>, terrain <?= (int) $mc['terrain'] ?>) repassera « À venir » et son score sera supprimé.</p>
          <form method="post" action="scores.php" class="ligne-form">
            <?= csrf_field() ?>
            <input type="hidden" name="match_id" value="<?= $id ?>">
            <input type="hidden" name="version" value="<?= $version ?>">
            <input type="hidden" name="retour" value="<?= e($retour) ?>">
            <input type="hidden" name="confirme" value="1">
            <button type="submit" name="action" value="effacer" class="danger">Oui, effacer</button>
            <a class="btn secondaire" href="<?= e($urlRetour) ?>">Annuler</a>
          </form>
        </div>
        <?php
        admin_fin();
        exit;
    }

    $avant = ['statut' => $m['statut'], 'score_a' => $m['score_a'], 'score_b' => $m['score_b'], 'forfait' => $m['forfait']];
    $n = $avant;
    $lireScore = static function (string $champ): ?int {
        $v = trim((string) ($_POST[$champ] ?? ''));
        if ($v === '') {
            return null;
        }
        if (!ctype_digit($v) || (int) $v > 99) {
            return -1;
        }
        return (int) $v;
    };

    if ($m['forfait'] && in_array($action, ['set', 'plus_a', 'plus_b', 'moins_a', 'moins_b'], true)) {
        $repondre(false, 'Match déclaré forfait : « Effacer » ou « En cours » d\'abord pour saisir un score.');
    }

    switch ($action) {
        case 'plus_a':
        case 'plus_b':
        case 'moins_a':
        case 'moins_b':
            $c = substr($action, -1);
            $delta = str_starts_with($action, 'plus') ? 1 : -1;
            $n['score_' . $c] = max(0, min(99, (int) $n['score_' . $c] + $delta));
            $autre = $c === 'a' ? 'b' : 'a';
            $n['score_' . $autre] ??= 0;
            if ($n['statut'] === 'a_venir') {
                $n['statut'] = 'en_cours';
            }
            $type = 'score';
            break;
        case 'set':
            $sa = $lireScore('score_a');
            $sb = $lireScore('score_b');
            if ($sa === -1 || $sb === -1) {
                $repondre(false, 'Score invalide : nombre entier entre 0 et 99.');
            }
            $n['score_a'] = $sa ?? 0;
            $n['score_b'] = $sb ?? 0;
            if ($n['statut'] === 'a_venir') {
                $n['statut'] = 'en_cours';
            }
            $type = 'score';
            break;
        case 'en_cours':
            $n['statut'] = 'en_cours';
            $n['forfait'] = null;
            if ($avant['forfait']) {
                $n['score_a'] = $n['score_b'] = 0;
            }
            $n['score_a'] ??= 0;
            $n['score_b'] ??= 0;
            $type = 'statut';
            break;
        case 'termine':
            $n['statut'] = 'termine';
            $n['score_a'] ??= 0;
            $n['score_b'] ??= 0;
            $type = 'statut';
            break;
        case 'forfait_a':
        case 'forfait_b':
            $f = strtoupper(substr($action, -1));
            $r = charger_reglages($db);
            $n['forfait'] = $f;
            $n['statut'] = 'termine';
            $n['score_a'] = $f === 'A' ? 0 : score_forfait($r);
            $n['score_b'] = $f === 'B' ? 0 : score_forfait($r);
            $type = 'forfait';
            break;
        case 'effacer':
            $n = ['statut' => 'a_venir', 'score_a' => null, 'score_b' => null, 'forfait' => null];
            $type = 'reset_match';
            break;
    }

    $st = $db->prepare('UPDATE matchs SET statut = ?, score_a = ?, score_b = ?, forfait = ?, version = version + 1,
                        modifie_par = ?, modifie_le = ? WHERE id = ? AND version = ?');
    $st->execute([$n['statut'], $n['score_a'], $n['score_b'], $n['forfait'], $u['id'], maintenant(), $id, $version]);
    if ($st->rowCount() !== 1) {
        $repondre(false, 'Match modifié par quelqu\'un d\'autre au même instant : vérifie le score affiché et recommence.');
    }
    log_action($u['id'], $type, 'match:' . $id, $avant, $n);
    $calc = apres_ecriture($db);

    $messages = [
        'score' => 'Score enregistré', 'statut' => $n['statut'] === 'termine' ? 'Match terminé' : 'Match en cours',
        'forfait' => 'Forfait enregistré', 'reset_match' => 'Match effacé',
    ];
    $msg = $messages[$type];
    if ($calc['_persistes']) {
        $msg .= ' — matchs de classement mis à jour';
    }
    if ($calc['_avertissements']) {
        $msg .= ' — ATTENTION : un match de classement déjà commencé ne correspond plus au classement de poule';
    }
    $repondre(true, $msg, $calc, (bool) $calc['_persistes']);
}

/* ------------------------------------------------------------------------
 * Affichage (GET)
 * --------------------------------------------------------------------- */
$calc = calculer_tout($db);
$noms = noms_admins($db);
$autorises = terrains_autorises($u) ?? range(1, NB_TERRAINS);
$terrain = filter_input(INPUT_GET, 'terrain', FILTER_VALIDATE_INT) ?: null;
if ($terrain && !in_array($terrain, $autorises, true)) {
    $terrain = null;
}
$statuts = ['actifs' => 'À jouer', 'en_cours' => 'En cours', 'a_venir' => 'À venir', 'termine' => 'Terminés', 'tous' => 'Tous'];
$statut = isset($statuts[$_GET['statut'] ?? '']) ? (string) $_GET['statut'] : 'actifs';
$retour = retour_valide(http_build_query(array_filter(['terrain' => $terrain, 'statut' => $statut])));

$matchs = array_filter($calc['matchs'], static function ($m) use ($terrain, $autorises, $statut) {
    if (!in_array($m['terrain'], $autorises, true) || ($terrain && $m['terrain'] !== $terrain)) {
        return false;
    }
    return match ($statut) {
        'actifs' => $m['statut'] !== 'termine',
        'tous' => true,
        default => $m['statut'] === $statut,
    };
});
$niveauDuTerrain = [];
foreach ($calc['niveaux'] as $n) {
    $niveauDuTerrain[$n['terrain']] = $n['libelle'];
}

admin_debut('Scores', 'scores', $u);
?>
<h2>Saisie des scores</h2>
<div class="chips">
  <?php if (count($autorises) > 1): ?><?= chip('Mes terrains', ['terrain' => null], !$terrain) ?><?php endif; ?>
  <?php foreach ($autorises as $t): ?>
    <?= chip('T' . $t . ' · ' . ($niveauDuTerrain[$t] ?? ''), ['terrain' => $t], $terrain === $t) ?>
  <?php endforeach; ?>
</div>
<div class="chips">
  <?php foreach ($statuts as $code => $lib): ?>
    <?= chip($lib, ['statut' => $code === 'actifs' ? null : $code], $statut === $code) ?>
  <?php endforeach; ?>
  <a class="chip" href="<?= e(url_avec([])) ?>">Recharger</a>
</div>
<?php if ($calc['_avertissements']): ?>
  <div class="message alerte">Des matchs de classement déjà commencés ne correspondent plus au classement des poules : voir les cartes signalées.</div>
<?php endif; ?>
<?php if (!$matchs): ?>
  <p class="vide">Aucun match pour ce filtre.</p>
<?php endif; ?>
<div class="grille-admin">
<?php foreach ($matchs as $m): ?>
  <?= carte_admin($m, $noms, $retour) ?>
<?php endforeach; ?>
</div>
<?php admin_fin();
