<?php
/*
 * Édition des équipes d'un niveau : classe, nom affiché, responsable, joueurs, notes.
 */
declare(strict_types=1);

require __DIR__ . '/../inc/admin.php';

$u = require_role('admin');
$db = db();
$niveaux = $db->query('SELECT id, code, libelle, terrain FROM niveaux ORDER BY ordre')->fetchAll();
$codes = array_column($niveaux, null, 'code');
$code = (string) ($_GET['niveau'] ?? $_POST['niveau'] ?? '');
if (!isset($codes[$code])) {
    $code = (string) ($niveaux[0]['code'] ?? '');
}
$niv = $codes[$code] ?? null;

const CHAMPS_EQUIPE = ['classe' => 20, 'nom_affiche' => 100, 'responsable' => 100, 'joueurs' => 2000, 'notes' => 2000];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $niv) {
    csrf_check();
    $st = $db->prepare('SELECT * FROM equipes WHERE niveau_id = ?');
    $st->execute([$niv['id']]);
    $actuelles = array_column($st->fetchAll(), null, 'id');
    $maj = $db->prepare('UPDATE equipes SET classe = ?, nom_affiche = ?, responsable = ?, joueurs = ?, notes = ? WHERE id = ?');
    $nb = 0;
    foreach ((array) ($_POST['eq'] ?? []) as $id => $champs) {
        $id = (int) $id;
        if (!isset($actuelles[$id]) || !is_array($champs)) {
            continue; // équipe d'un autre niveau ou inexistante : ignorée
        }
        $nouveau = [];
        foreach (CHAMPS_EQUIPE as $c => $max) {
            $v = trim(str_replace("\r\n", "\n", (string) ($champs[$c] ?? '')));
            $nouveau[$c] = $v === '' ? null : mb_substr($v, 0, $max);
        }
        $avant = array_intersect_key($actuelles[$id], CHAMPS_EQUIPE);
        if ($avant == $nouveau) {
            continue;
        }
        $maj->execute([...array_values($nouveau), $id]);
        log_action($u['id'], 'equipe', 'equipe:' . $id, $avant, $nouveau);
        $nb++;
    }
    if ($nb) {
        apres_ecriture($db);
    }
    flash('ok', $nb ? "$nb équipe(s) enregistrée(s)." : 'Aucune modification.');
    rediriger('equipes.php?niveau=' . urlencode($code));
}

$equipes = [];
if ($niv) {
    $st = $db->prepare('SELECT q.*, e.nom AS ecole FROM equipes q JOIN ecoles e ON e.id = q.ecole_id WHERE q.niveau_id = ? ORDER BY q.poule, q.ordre');
    $st->execute([$niv['id']]);
    $equipes = $st->fetchAll();
}

admin_debut('Équipes', 'equipes', $u);
?>
<h2>Équipes</h2>
<div class="chips chips-niveaux">
  <?php foreach ($niveaux as $n): ?>
    <?= chip($n['libelle'], ['niveau' => $n['code']], $n['code'] === $code) ?>
  <?php endforeach; ?>
</div>
<?php if ($niv): ?>
<p class="message alerte">Joueurs : <strong>prénoms uniquement</strong> (aucun nom de famille d'enfant). Ces informations sont visibles sur le site public, sauf les notes.</p>
<form method="post" action="equipes.php">
  <?= csrf_field() ?>
  <input type="hidden" name="niveau" value="<?= e($code) ?>">
  <div class="grille-admin">
  <?php foreach ($equipes as $q): $id = (int) $q['id']; ?>
    <fieldset class="carte">
      <legend><strong><?= e(nom_equipe($q, $q['ecole'])) ?></strong> — <?= $q['poule'] === 'U' ? 'poule unique' : 'poule ' . e($q['poule']) ?></legend>
      <div class="ligne-form">
        <div><label for="c<?= $id ?>">Classe</label><input type="text" id="c<?= $id ?>" name="eq[<?= $id ?>][classe]" value="<?= e($q['classe']) ?>" maxlength="20"></div>
        <div><label for="n<?= $id ?>">Nom affiché <small>(vide = « <?= e($q['ecole']) ?> classe »)</small></label><input type="text" id="n<?= $id ?>" name="eq[<?= $id ?>][nom_affiche]" value="<?= e($q['nom_affiche']) ?>" maxlength="100"></div>
      </div>
      <label for="r<?= $id ?>">Responsable</label><input type="text" id="r<?= $id ?>" name="eq[<?= $id ?>][responsable]" value="<?= e($q['responsable']) ?>" maxlength="100">
      <label for="j<?= $id ?>">Joueurs <small>(prénoms uniquement)</small></label><textarea id="j<?= $id ?>" name="eq[<?= $id ?>][joueurs]" maxlength="2000"><?= e($q['joueurs']) ?></textarea>
      <label for="o<?= $id ?>">Notes internes <small>(non publiées)</small></label><textarea id="o<?= $id ?>" name="eq[<?= $id ?>][notes]" maxlength="2000"><?= e($q['notes']) ?></textarea>
    </fieldset>
  <?php endforeach; ?>
  </div>
  <p><button type="submit">Enregistrer le niveau <?= e($niv['libelle']) ?></button></p>
</form>
<?php endif; ?>
<?php admin_fin();
