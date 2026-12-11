<?php
/*
 * Classements par niveau : tableaux de poule + classement final.
 * Paramètre GET : niveau (A, B, C, D, A2, B2, C2, D2).
 */
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';
require_once RACINE . '/inc/cache.php';
require_once RACINE . '/inc/layout.php';

$data = donnees_publiques();
$code = (string) ($_GET['niveau'] ?? '');
if (!isset($data['niveaux'][$code])) {
    $code = (string) array_key_first($data['niveaux']);
}
$niv = $data['niveaux'][$code] ?? null;

page_debut($data, 'Classements', 'classements');
?>
<div class="chips chips-niveaux" aria-label="Niveau">
  <?php foreach ($data['niveaux'] as $n): ?>
    <?= chip($n['libelle'], ['niveau' => $n['code']], $n['code'] === $code) ?>
  <?php endforeach; ?>
</div>

<?php if ($niv): ?>
<h2>Niveau <?= e($niv['libelle']) ?> <small>Terrain <?= (int) $niv['terrain'] ?> · <?= e($data['categories'][$niv['categorie']]['nom'] ?? '') ?></small></h2>
<p class="progression"><?= (int) $niv['nb_termines'] ?> / <?= (int) $niv['nb_matchs'] ?> matchs joués sur le niveau</p>

<section class="final">
  <h3>Classement final</h3>
  <?php if ($niv['final']['lignes']): ?>
    <ol class="podium">
    <?php foreach ($niv['final']['lignes'] as $l): ?>
      <li class="<?= $l['rang'] <= 3 ? 'med med' . (int) $l['rang'] : '' ?>"><span class="rang"><?= (int) $l['rang'] ?></span>
        <a href="equipe.php?id=<?= (int) $l['equipe_id'] ?>"><?= e($data['equipes'][$l['equipe_id']]['nom'] ?? $l['nom']) ?></a></li>
    <?php endforeach; ?>
    </ol>
    <?php if (!$niv['final']['complet']): ?><p class="note">Classement final partiel : il reste des matchs de classement à jouer.</p><?php endif; ?>
  <?php else: ?>
    <p class="note">Disponible à la fin <?= isset($niv['poules']['U']) ? 'de la poule' : 'des matchs de classement' ?>.</p>
  <?php endif; ?>
</section>

<?php foreach ($niv['poules'] as $p => $cl): ?>
  <?= table_poule($cl, $p === 'U' ? 'Poule unique' : 'Poule ' . $p) ?>
<?php endforeach; ?>

<p class="note">Victoire <?= (int) $data['tournoi']['pts_victoire'] ?> pts · nul <?= (int) $data['tournoi']['pts_nul'] ?> · défaite <?= (int) $data['tournoi']['pts_defaite'] ?> · forfait <?= (int) $data['tournoi']['pts_forfait'] ?>.
Départage : points, différence d'essais<?= $data['tournoi']['ecart_max'] > 0 ? ' (plafonnée à ±' . (int) $data['tournoi']['ecart_max'] . ' par match)' : '' ?>, essais marqués, confrontation directe.</p>

<h3>Matchs du niveau</h3>
<div class="liste-matchs">
<?php foreach ($data['matchs'] as $m): ?>
  <?php if ($m['niveau'] === $code): ?><?= carte_match($m, false) ?><?php endif; ?>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_fin();
