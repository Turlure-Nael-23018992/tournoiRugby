<?php
/*
 * Liste des équipes groupées par école.
 */
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';
require_once RACINE . '/inc/cache.php';
require_once RACINE . '/inc/layout.php';

$data = donnees_publiques();
$parEcole = [];
foreach ($data['equipes'] as $q) {
    $parEcole[$q['ecole_id']][] = $q;
}
$ordreNiv = array_flip(array_keys($data['niveaux']));

page_debut($data, 'Équipes', 'equipes');
?>
<?php foreach ($data['ecoles'] as $ec): ?>
  <?php $eqs = $parEcole[$ec['id']] ?? [];
  usort($eqs, static fn($a, $b) => $ordreNiv[$a['niveau']] <=> $ordreNiv[$b['niveau']]); ?>
  <section class="groupe-ecole">
    <h2><?= e($ec['nom']) ?> <small><?= count($eqs) ?> équipes</small></h2>
    <ul class="liste-equipes">
    <?php foreach ($eqs as $q): ?>
      <li><a href="equipe.php?id=<?= (int) $q['id'] ?>">
        <span class="niv">Niv. <?= e($q['niveau_libelle']) ?></span>
        <span class="nom"><?= e($q['nom']) ?>
          <small>Terrain <?= (int) $q['terrain'] ?> · <?= $q['poule'] === 'U' ? 'poule unique' : 'poule ' . e($q['poule']) ?></small></span>
        <span class="pct"><?= e(pct($q['stats']['pct'])) ?></span>
      </a></li>
    <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
<?php page_fin();
