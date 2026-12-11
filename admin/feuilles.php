<?php
/*
 * Feuilles de matchs imprimables par terrain (plan B papier) : une page A4 par terrain.
 */
declare(strict_types=1);

require __DIR__ . '/../inc/admin.php';

$u = require_role('saisie');
$calc = calculer_tout(db());
$autorises = terrains_autorises($u) ?? range(1, NB_TERRAINS);
$terrain = filter_input(INPUT_GET, 'terrain', FILTER_VALIDATE_INT) ?: null;

admin_debut('Feuilles de matchs', 'feuilles', $u);
?>
<h2>Feuilles de matchs</h2>
<div class="chips">
  <?= chip('Tous', ['terrain' => null], !$terrain) ?>
  <?php foreach ($autorises as $t): ?><?= chip('T' . $t, ['terrain' => $t], $terrain === $t) ?><?php endforeach; ?>
</div>
<p class="no-print"><button type="button" data-imprimer>Imprimer</button></p>
<div class="feuille">
<?php foreach ($calc['niveaux'] as $n):
    if (!in_array($n['terrain'], $autorises, true) || ($terrain && $n['terrain'] !== $terrain)) {
        continue;
    } ?>
  <section>
    <h2><?= e($calc['tournoi']['nom_tournoi']) ?> — Terrain <?= (int) $n['terrain'] ?> · niveau <?= e($n['libelle']) ?></h2>
    <table class="admin">
      <tr><th>N°</th><th>Heure</th><th>Phase</th><th>Équipe A</th><th>Score</th><th>Équipe B</th><th>Score</th></tr>
      <?php
      $ms = array_filter($calc['matchs'], static fn($m) => $m['niveau'] === $n['code']);
      usort($ms, static fn($a, $b) => $a['ordre'] <=> $b['ordre']);
      foreach ($ms as $m): ?>
        <tr><td><?= (int) $m['ordre'] ?></td><td><?= e($m['heure']) ?></td><td><?= e($m['libelle']) ?></td>
          <td><?= e($m['nom_a']) ?></td><td><?= $m['statut'] === 'termine' ? (int) $m['score_a'] : '<span class="case-score"></span>' ?></td>
          <td><?= e($m['nom_b']) ?></td><td><?= $m['statut'] === 'termine' ? (int) $m['score_b'] : '<span class="case-score"></span>' ?></td></tr>
      <?php endforeach; ?>
    </table>
    <p>Arbitre / signature : ______________________</p>
  </section>
<?php endforeach; ?>
</div>
<?php admin_fin();
