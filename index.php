<?php
/*
 * Page d'accueil = liste des matchs (cible du QR code).
 * Filtres GET : terrain (1–8), cat (cat1|cat2), ecole (id), masquer=1 (masque les matchs terminés).
 */
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';
require_once RACINE . '/inc/cache.php';
require_once RACINE . '/inc/layout.php';

$data = donnees_publiques();

$terrain = filter_input(INPUT_GET, 'terrain', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 8]]) ?: null;
$cat = isset($_GET['cat'], $data['categories'][$_GET['cat']]) ? (string) $_GET['cat'] : null;
$ecole = filter_input(INPUT_GET, 'ecole', FILTER_VALIDATE_INT) ?: null;
if ($ecole && !isset($data['ecoles'][$ecole])) {
    $ecole = null;
}
$masquer = ($_GET['masquer'] ?? '') === '1';

$matchs = array_filter($data['matchs'], static function ($m) use ($terrain, $cat, $ecole, $masquer) {
    return (!$terrain || $m['terrain'] === $terrain)
        && (!$cat || $m['categorie'] === $cat)
        && (!$ecole || $m['ecole_a'] === $ecole || $m['ecole_b'] === $ecole)
        && (!$masquer || $m['statut'] !== 'termine');
});

$terrains = [];
foreach ($data['niveaux'] as $n) {
    $terrains[$n['terrain']] = $n['libelle'];
}
ksort($terrains);

page_debut($data, $terrain ? "Terrain $terrain" : 'Matchs', 'matchs');
?>
<div class="filtres">
  <div class="chips" aria-label="Terrain">
    <?= chip('Tous terrains', ['terrain' => null], !$terrain) ?>
    <?php foreach ($terrains as $t => $niv): ?>
      <?= chip("T$t · $niv", ['terrain' => $t], $terrain === $t) ?>
    <?php endforeach; ?>
  </div>
  <div class="chips" aria-label="Catégorie">
    <?= chip('Toutes catégories', ['cat' => null], !$cat) ?>
    <?php foreach ($data['categories'] as $c): ?>
      <?= chip($c['nom'], ['cat' => $c['code']], $cat === $c['code']) ?>
    <?php endforeach; ?>
  </div>
  <div class="chips" aria-label="École">
    <?= chip('Toutes écoles', ['ecole' => null], !$ecole) ?>
    <?php foreach ($data['ecoles'] as $ec): ?>
      <?= chip($ec['nom'], ['ecole' => $ec['id']], $ecole === $ec['id']) ?>
    <?php endforeach; ?>
  </div>
  <div class="chips">
    <?= chip($masquer ? 'Afficher les matchs terminés' : 'Masquer les matchs terminés', ['masquer' => $masquer ? null : '1'], $masquer) ?>
  </div>
</div>

<?php if (!$matchs): ?>
  <p class="vide">Aucun match pour ces filtres.</p>
<?php else: ?>
  <div class="liste-matchs">
  <?php foreach ($matchs as $m): ?>
    <?= carte_match($m) ?>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php page_fin();
