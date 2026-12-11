<?php
/*
 * Données : export JSON / SQL (admin), import JSON, effacement des scores et réinitialisation (super-admin).
 * Une sauvegarde automatique est faite avant tout import ou remise à zéro.
 */
declare(strict_types=1);

require __DIR__ . '/../inc/admin.php';
require_once RACINE . '/inc/seed.php';

$u = require_role('admin');
$db = db();

// --- Téléchargements (lecture seule : GET) --------------------------------
$export = (string) ($_GET['export'] ?? '');
if ($export === 'json' || $export === 'sql') {
    $nom = 'tournoi-' . date('Ymd-His') . '.' . $export;
    header('Content-Type: ' . ($export === 'json' ? 'application/json' : 'application/sql') . '; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nom . '"');
    echo $export === 'json'
        ? json_encode(exporter_tournoi($db), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        : exporter_sql($db);
    exit;
}
if (isset($_GET['sauvegarde'])) {
    $f = basename((string) $_GET['sauvegarde']);
    if (!in_array($f, liste_sauvegardes(), true)) {
        refuser('Sauvegarde introuvable.', 404);
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $f . '"');
    readfile(RACINE . '/sauvegardes/' . $f);
    exit;
}

// --- Opérations (super-admin, POST) -------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!a_role($u, 'super')) {
        refuser('Réservé au super-admin.');
    }
    $op = (string) ($_POST['op'] ?? '');
    try {
        if ($op === 'import') {
            $fichier = $_FILES['fichier'] ?? null;
            if (!$fichier || $fichier['error'] !== UPLOAD_ERR_OK || $fichier['size'] > 5_000_000) {
                throw new InvalidArgumentException('Fichier manquant ou trop gros (5 Mo max).');
            }
            $data = json_decode((string) file_get_contents($fichier['tmp_name']), true);
            if (!is_array($data)) {
                throw new InvalidArgumentException("Le fichier n'est pas un JSON valide.");
            }
            $sauv = sauvegarde_auto($db, 'avant-import');
            $c = importer_tournoi($db, $data);
            log_action($u['id'], 'import', 'tournoi', ['sauvegarde' => $sauv], $c);
            apres_ecriture($db);
            flash('ok', "Import réussi ({$c['equipes']} équipes, {$c['matchs']} matchs). Sauvegarde préalable : $sauv");
        } elseif ($op === 'scores' || $op === 'reset') {
            if (trim((string) ($_POST['confirmation'] ?? '')) !== 'RESET') {
                throw new InvalidArgumentException('Confirmation incorrecte : tape RESET en majuscules.');
            }
            $sauv = sauvegarde_auto($db, $op === 'reset' ? 'avant-reset' : 'avant-effacement');
            if ($op === 'scores') {
                $db->exec("UPDATE matchs SET statut = 'a_venir', score_a = NULL, score_b = NULL, forfait = NULL,
                           version = version + 1, modifie_par = NULL, modifie_le = NULL");
                log_action($u['id'], 'init', 'scores', ['sauvegarde' => $sauv], ['scores' => 'effacés']);
                $msg = 'Tous les scores ont été effacés.';
            } else {
                $r = seed_tournoi($db);
                log_action($u['id'], 'init', 'tournoi', ['sauvegarde' => $sauv], $r);
                $msg = "Tournoi réinitialisé : {$r['equipes']} équipes, {$r['matchs']} matchs.";
            }
            apres_ecriture($db);
            flash('ok', "$msg Sauvegarde préalable : $sauv");
        } else {
            throw new InvalidArgumentException('Opération inconnue.');
        }
    } catch (InvalidArgumentException $ex) {
        flash('erreur', $ex->getMessage());
    } catch (Throwable $ex) {
        error_log((string) $ex);
        flash('erreur', 'Échec : ' . $ex->getMessage() . ' (rien n\'a été modifié).');
    }
    rediriger('donnees.php');
}

admin_debut('Données', 'donnees', $u);
?>
<h2>Données</h2>
<div class="carte">
  <h3>Exporter</h3>
  <p class="note">À faire toutes les heures le jour J. Le JSON peut être réimporté ici ; le SQL s'importe dans phpMyAdmin.</p>
  <p class="ligne-form">
    <a class="btn" href="donnees.php?export=json">Exporter en JSON</a>
    <a class="btn secondaire" href="donnees.php?export=sql">Exporter en SQL</a>
  </p>
</div>

<?php if (a_role($u, 'super')): ?>
<form method="post" action="donnees.php" enctype="multipart/form-data" class="carte" data-confirm="L'import remplace tout le tournoi (équipes, matchs, réglages). Continuer ?">
  <?= csrf_field() ?><input type="hidden" name="op" value="import">
  <h3>Importer un export JSON</h3>
  <p class="note">Remplace équipes, matchs et réglages. Les comptes et le journal sont conservés. Sauvegarde automatique avant.</p>
  <input type="file" name="fichier" accept="application/json,.json" required>
  <p><button type="submit" class="danger">Importer</button></p>
</form>

<form method="post" action="donnees.php" class="carte">
  <?= csrf_field() ?><input type="hidden" name="op" value="scores">
  <h3>Effacer tous les scores</h3>
  <p class="note">Après la répétition de la veille : tous les matchs repassent « À venir ». Équipes, joueurs et réglages sont conservés.</p>
  <label for="c1">Tape <strong>RESET</strong> pour confirmer</label>
  <input type="text" id="c1" name="confirmation" autocomplete="off" required pattern="RESET">
  <p><button type="submit" class="danger">Effacer tous les scores</button></p>
</form>

<form method="post" action="donnees.php" class="carte">
  <?= csrf_field() ?><input type="hidden" name="op" value="reset">
  <h3>Réinitialiser le tournoi</h3>
  <p class="note">Recrée écoles, équipes et les 70 matchs depuis les données initiales : <strong>perd les modifications d'équipes</strong> (responsables, joueurs…). Réglages, comptes et journal conservés.</p>
  <label for="c2">Tape <strong>RESET</strong> pour confirmer</label>
  <input type="text" id="c2" name="confirmation" autocomplete="off" required pattern="RESET">
  <p><button type="submit" class="danger">Réinitialiser</button></p>
</form>
<?php endif; ?>

<?php $sauvegardes = liste_sauvegardes(); if ($sauvegardes): ?>
<div class="carte">
  <h3>Sauvegardes automatiques</h3>
  <ul>
    <?php foreach (array_slice($sauvegardes, 0, 20) as $f): ?>
      <li><a href="donnees.php?sauvegarde=<?= e(urlencode($f)) ?>"><?= e($f) ?></a></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>
<?php admin_fin();
