<?php
/*
 * Fiche d'une équipe : infos, joueurs, matchs et score.
 */
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';
require_once RACINE . '/inc/cache.php';
require_once RACINE . '/inc/layout.php';

$data = donnees_publiques();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$q = $data['equipes'][$id] ?? null;
if (!$q) {
    http_response_code(404);
    page_debut($data, 'Équipe introuvable', 'equipes');
    echo '<p class="vide">Équipe introuvable. <a href="equipes.php">Voir toutes les équipes</a></p>';
    page_fin();
    exit;
}
$s = $q['stats'];
$matchs = array_filter($data['matchs'], static fn($m) => $m['equipe_a_id'] === $id || $m['equipe_b_id'] === $id);

// Matchs de classement pas encore attribués du niveau (l'équipe y jouera peut-être)
$aVenir = array_filter($data['matchs'], static fn($m) => $m['niveau'] === $q['niveau'] && $m['phase'] === 'classement'
    && (!$m['equipe_a_id'] || !$m['equipe_b_id']) && $m['equipe_a_id'] !== $id && $m['equipe_b_id'] !== $id);

page_debut($data, $q['nom'], 'equipes');
?>
<p class="retour"><a href="equipes.php">← Toutes les équipes</a></p>
<h2><?= e($q['nom']) ?></h2>
<dl class="fiche">
  <dt>École</dt><dd><a href="ecoles.php?ecole=<?= (int) $q['ecole_id'] ?>#e<?= (int) $q['ecole_id'] ?>"><?= e($q['ecole']) ?></a></dd>
  <?php if ($q['classe']): ?><dt>Classe</dt><dd><?= e($q['classe']) ?></dd><?php endif; ?>
  <dt>Niveau</dt><dd><a href="classements.php?niveau=<?= e(urlencode($q['niveau'])) ?>"><?= e($q['niveau_libelle']) ?></a> · <?= e($data['categories'][$q['categorie']]['nom'] ?? '') ?></dd>
  <dt>Poule</dt><dd><?= $q['poule'] === 'U' ? 'Poule unique' : 'Poule ' . e($q['poule']) ?></dd>
  <dt>Terrain</dt><dd><a href="index.php?terrain=<?= (int) $q['terrain'] ?>"><?= (int) $q['terrain'] ?></a></dd>
  <?php if ($q['responsable']): ?><dt>Responsable</dt><dd><?= e($q['responsable']) ?></dd><?php endif; ?>
  <?php if ($q['joueurs']): ?><dt>Joueurs</dt><dd class="joueurs"><?= nl2br(e($q['joueurs'])) ?></dd><?php endif; ?>
</dl>

<div class="stats">
  <div><span class="gros"><?= e(pct($s['pct'])) ?></span>score</div>
  <div><span class="gros"><?= (int) $s['pts'] ?></span>points</div>
  <div><span class="gros"><?= (int) $s['J'] ?></span>joués</div>
  <div><span class="gros"><?= (int) $s['V'] ?>-<?= (int) $s['N'] ?>-<?= (int) $s['D'] ?></span>V-N-D</div>
  <div><span class="gros"><?= (int) $s['pour'] ?>/<?= (int) $s['contre'] ?></span>essais</div>
</div>

<h3>Matchs</h3>
<div class="liste-matchs">
<?php foreach ($matchs as $m): ?>
  <?= carte_match($m, false) ?>
<?php endforeach; ?>
</div>
<?php if ($aVenir): ?>
  <h3>Matchs de classement (selon le résultat de la poule)</h3>
  <div class="liste-matchs">
  <?php foreach ($aVenir as $m): ?>
    <?= carte_match($m, false) ?>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php page_fin();
