<?php
/*
 * Réglages : infos du tournoi, annonce, horaires (+ heures forcées), barème (super-admin).
 */
declare(strict_types=1);

require __DIR__ . '/../inc/admin.php';

$u = require_role('admin');
$db = db();
$r = charger_reglages($db);

function valider_heure(string $v): ?string
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $v) ? substr($v, 0, 5) . ':00' : null;
}

function entier_borne(mixed $v, int $min, int $max): ?int
{
    $n = filter_var($v, FILTER_VALIDATE_INT);
    return $n === false || $n < $min || $n > $max ? null : $n;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $section = (string) ($_POST['section'] ?? '');
    $erreurs = [];
    $maj = [];

    if ($section === 'infos') {
        $nom = trim((string) ($_POST['nom_tournoi'] ?? ''));
        $date = trim((string) ($_POST['date_tournoi'] ?? ''));
        $url = trim((string) ($_POST['url_site'] ?? ''));
        if ($nom === '') {
            $erreurs[] = 'Le nom du tournoi est obligatoire.';
        }
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $erreurs[] = 'Date invalide.';
        }
        if ($url !== '' && !preg_match('#^https?://#', $url)) {
            $erreurs[] = "L'URL du site doit commencer par https://";
        }
        $maj = [
            'nom_tournoi' => mb_substr($nom, 0, 120),
            'date_tournoi' => $date ?: null,
            'lieu' => mb_substr(trim((string) ($_POST['lieu'] ?? '')), 0, 120) ?: null,
            'annonce' => mb_substr(trim((string) ($_POST['annonce'] ?? '')), 0, 255) ?: null,
            'url_site' => mb_substr($url, 0, 255) ?: null,
        ];
    } elseif ($section === 'horaires') {
        $debut = valider_heure((string) ($_POST['debut'] ?? ''));
        $duree = entier_borne($_POST['duree'] ?? '', 1, 120);
        $pause = entier_borne($_POST['pause'] ?? '', 0, 120);
        if ($debut === null || $duree === null || $pause === null) {
            $erreurs[] = 'Horaires invalides (début hh:mm, durée 1–120 min, pause 0–120 min).';
        }
        $maj = ['debut' => $debut, 'duree' => $duree, 'pause' => $pause];
    } elseif ($section === 'bareme') {
        if (!a_role($u, 'super')) {
            refuser('Le barème est réservé au super-admin.');
        }
        foreach (['pts_victoire', 'pts_nul', 'pts_defaite', 'pts_forfait'] as $k) {
            $maj[$k] = entier_borne($_POST[$k] ?? '', 0, 20);
        }
        $maj['ecart_max'] = entier_borne($_POST['ecart_max'] ?? '', 0, 50);
        $maj['mode_general'] = in_array($_POST['mode_general'] ?? '', ['categories', 'equipes'], true) ? $_POST['mode_general'] : null;
        if (in_array(null, $maj, true) || $maj['pts_victoire'] < 1) {
            $erreurs[] = 'Barème invalide (points entre 0 et 20, victoire ≥ 1, écart entre 0 et 50).';
        }
    } elseif ($section === 'heures_forcees') {
        $st = $db->prepare('UPDATE matchs SET heure_forcee = ? WHERE id = ?');
        $avantForcees = array_column($db->query('SELECT id, heure_forcee FROM matchs')->fetchAll(), 'heure_forcee', 'id');
        $nb = 0;
        foreach ((array) ($_POST['forcee'] ?? []) as $id => $v) {
            $id = (int) $id;
            if (!array_key_exists($id, $avantForcees)) {
                continue;
            }
            $v = trim((string) $v);
            $h = $v === '' ? null : valider_heure($v);
            if ($v !== '' && $h === null) {
                $erreurs[] = "Heure invalide pour le match $id.";
                continue;
            }
            if ($h !== ($avantForcees[$id] ? substr($avantForcees[$id], 0, 5) . ':00' : null)) {
                $st->execute([$h, $id]);
                log_action($u['id'], 'reglages', 'match:' . $id, ['heure_forcee' => $avantForcees[$id]], ['heure_forcee' => $h]);
                $nb++;
            }
        }
        if ($nb) {
            apres_ecriture($db);
        }
        flash($erreurs ? 'erreur' : 'ok', $erreurs ? implode(' ', $erreurs) : "$nb heure(s) modifiée(s).");
        rediriger('reglages.php#forcees');
    } else {
        refuser('Section inconnue.', 400);
    }

    if ($erreurs) {
        flash('erreur', implode(' ', $erreurs));
        rediriger('reglages.php');
    }
    $avant = array_intersect_key($r, $maj);
    $sets = implode(', ', array_map(static fn($k) => "$k = ?", array_keys($maj)));
    $db->prepare("UPDATE reglages SET $sets WHERE id = 1")->execute(array_values($maj));
    log_action($u['id'], 'reglages', 'reglages:' . $section, $avant, $maj);
    $msg = 'Réglages enregistrés.';
    if ($section === 'horaires') {
        $n = recalculer_horaires($db);
        $msg = "Horaires recalculés pour $n matchs.";
    }
    apres_ecriture($db);
    flash('ok', $msg);
    rediriger('reglages.php');
}

$calc = calculer_tout($db);
admin_debut('Réglages', 'reglages', $u);
?>
<h2>Réglages</h2>

<form method="post" action="reglages.php" class="carte">
  <?= csrf_field() ?><input type="hidden" name="section" value="infos">
  <h3>Informations</h3>
  <label for="nom">Nom du tournoi</label>
  <input type="text" id="nom" name="nom_tournoi" value="<?= e($r['nom_tournoi']) ?>" maxlength="120" required>
  <div class="ligne-form">
    <div><label for="date">Date</label><input type="date" id="date" name="date_tournoi" value="<?= e($r['date_tournoi']) ?>"></div>
    <div><label for="lieu">Lieu</label><input type="text" id="lieu" name="lieu" value="<?= e($r['lieu']) ?>" maxlength="120"></div>
  </div>
  <label for="annonce">Annonce <small>(bandeau sur le site public, vide = aucune)</small></label>
  <input type="text" id="annonce" name="annonce" value="<?= e($r['annonce']) ?>" maxlength="255" placeholder="Ex. : remise des médailles à 16 h devant la buvette">
  <label for="url">Adresse du site <small>(pour les QR codes)</small></label>
  <input type="url" id="url" name="url_site" value="<?= e($r['url_site']) ?>" maxlength="255" placeholder="https://tournoi.alwaysdata.net/">
  <p><button type="submit">Enregistrer</button></p>
</form>

<form method="post" action="reglages.php" class="carte">
  <?= csrf_field() ?><input type="hidden" name="section" value="horaires">
  <h3>Horaires</h3>
  <p class="note">Heure d'un match = début + (n° du match sur le terrain − 1) × (durée + pause). Les heures forcées ci-dessous restent prioritaires.</p>
  <div class="ligne-form">
    <div><label for="debut">Premier match</label><input type="time" id="debut" name="debut" value="<?= e(hm($r['debut'])) ?>" required></div>
    <div><label for="duree">Durée d'un match (min)</label><input type="number" id="duree" name="duree" value="<?= (int) $r['duree'] ?>" min="1" max="120" required></div>
    <div><label for="pause">Pause entre matchs (min)</label><input type="number" id="pause" name="pause" value="<?= (int) $r['pause'] ?>" min="0" max="120" required></div>
  </div>
  <p><button type="submit">Enregistrer et recalculer les horaires</button></p>
</form>

<?php if (a_role($u, 'super')): ?>
<form method="post" action="reglages.php" class="carte" data-confirm="Modifier le barème recalcule tous les classements. Continuer ?">
  <?= csrf_field() ?><input type="hidden" name="section" value="bareme">
  <h3>Barème (super-admin)</h3>
  <div class="ligne-form">
    <div><label for="pv">Victoire</label><input type="number" id="pv" name="pts_victoire" value="<?= (int) $r['pts_victoire'] ?>" min="1" max="20"></div>
    <div><label for="pn">Nul</label><input type="number" id="pn" name="pts_nul" value="<?= (int) $r['pts_nul'] ?>" min="0" max="20"></div>
    <div><label for="pd">Défaite</label><input type="number" id="pd" name="pts_defaite" value="<?= (int) $r['pts_defaite'] ?>" min="0" max="20"></div>
    <div><label for="pf">Forfait</label><input type="number" id="pf" name="pts_forfait" value="<?= (int) $r['pts_forfait'] ?>" min="0" max="20"></div>
    <div><label for="em">Écart max <small>(0 = aucun)</small></label><input type="number" id="em" name="ecart_max" value="<?= (int) $r['ecart_max'] ?>" min="0" max="50"></div>
  </div>
  <label for="mg">Classement général des écoles</label>
  <select id="mg" name="mode_general">
    <option value="categories"<?= $r['mode_general'] === 'categories' ? ' selected' : '' ?>>Moyenne des 2 catégories (50 % chacune)</option>
    <option value="equipes"<?= $r['mode_general'] === 'equipes' ? ' selected' : '' ?>>Moyenne de toutes les équipes de l'école</option>
  </select>
  <p><button type="submit">Enregistrer le barème</button></p>
</form>
<?php endif; ?>

<form method="post" action="reglages.php" class="carte" id="forcees">
  <?= csrf_field() ?><input type="hidden" name="section" value="heures_forcees">
  <h3>Heures forcées</h3>
  <p class="note">Pour décaler un match précis (retard, terrain occupé…). Laisser vide pour utiliser l'heure calculée.</p>
  <?php foreach ($calc['niveaux'] as $n): ?>
    <details>
      <summary>Terrain <?= (int) $n['terrain'] ?> — niveau <?= e($n['libelle']) ?></summary>
      <table class="admin">
        <tr><th>N°</th><th>Match</th><th>Prévue</th><th>Forcée</th></tr>
        <?php foreach ($calc['matchs'] as $m): if ($m['niveau'] !== $n['code']) { continue; } ?>
          <tr><td><?= (int) $m['ordre'] ?></td><td><?= e($m['nom_a']) ?> – <?= e($m['nom_b']) ?></td>
            <td><?= e(hm($m['heure_prevue'])) ?></td>
            <td><input type="time" name="forcee[<?= (int) $m['id'] ?>]" value="<?= e(hm($m['heure_forcee'])) ?>" aria-label="Heure forcée du match <?= (int) $m['ordre'] ?>"></td></tr>
        <?php endforeach; ?>
      </table>
    </details>
  <?php endforeach; ?>
  <p><button type="submit">Enregistrer les heures forcées</button></p>
</form>
<?php admin_fin();
