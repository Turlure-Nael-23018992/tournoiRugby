<?php
/*
 * QR codes : un pour le site + un par terrain (?terrain=N), impression en affiche A4, téléchargement PNG.
 * Génération dans le navigateur par assets/js/qrcode.min.js (servi en local).
 */
declare(strict_types=1);

require __DIR__ . '/../inc/admin.php';

$u = require_role('admin');
$db = db();
$r = charger_reglages($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $url = trim((string) ($_POST['url_site'] ?? ''));
    if (!preg_match('#^https?://[^\s]+$#', $url)) {
        flash('erreur', "Adresse invalide : elle doit commencer par https://");
    } else {
        $db->prepare('UPDATE reglages SET url_site = ? WHERE id = 1')->execute([mb_substr($url, 0, 255)]);
        log_action($u['id'], 'reglages', 'reglages:url', ['url_site' => $r['url_site']], ['url_site' => $url]);
        apres_ecriture($db);
        flash('ok', 'Adresse enregistrée.');
    }
    rediriger('qr.php');
}

// Adresse détectée : https://hote/chemin-du-site/
$base = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/qr.php')), '/\\');
$detectee = (est_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base . '/';
$url = $r['url_site'] ?: $detectee;

$terrains = $db->query('SELECT terrain, libelle FROM niveaux ORDER BY terrain')->fetchAll();

admin_debut('QR code', 'qr', $u, 'page-qr');
?>
<h2>QR codes</h2>
<form method="post" action="qr.php" class="carte ligne-form">
  <?= csrf_field() ?>
  <div><label for="url-qr">Adresse du site</label>
    <input type="url" id="url-qr" name="url_site" value="<?= e($url) ?>" required></div>
  <button type="submit">Enregistrer l'adresse</button>
</form>
<p class="note">Vérifie l'adresse (https, bon domaine) avant d'imprimer. Le QR se met à jour en tapant.
  <button type="button" data-imprimer>Imprimer toutes les affiches</button></p>
<noscript><p class="message erreur">JavaScript est nécessaire pour dessiner les QR codes.</p></noscript>

<div class="qr-grille">
  <div class="affiche">
    <p class="nom-tournoi"><?= e($r['nom_tournoi']) ?></p>
    <p class="titre-affiche">Matchs, scores et classements</p>
    <div class="qr"></div>
    <p class="consigne">Scannez pour suivre les résultats en direct</p>
    <p class="url"></p>
    <div class="affiche-actions">
      <button type="button" data-qr="imprimer">Imprimer l'affiche</button>
      <button type="button" class="secondaire" data-qr="png">PNG</button>
    </div>
  </div>
  <?php foreach ($terrains as $t): ?>
  <div class="affiche" data-terrain="<?= (int) $t['terrain'] ?>">
    <p class="nom-tournoi"><?= e($r['nom_tournoi']) ?></p>
    <p class="titre-affiche">Terrain <?= (int) $t['terrain'] ?> · niveau <?= e($t['libelle']) ?></p>
    <div class="qr"></div>
    <p class="consigne">Scannez pour suivre les résultats en direct</p>
    <p class="url"></p>
    <div class="affiche-actions">
      <button type="button" data-qr="imprimer">Imprimer l'affiche</button>
      <button type="button" class="secondaire" data-qr="png">PNG</button>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php admin_fin();
