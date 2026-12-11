<?php
/*
 * Classement équitable des écoles (§ 4.5).
 * Paramètres GET : vue (cat1 | cat2 | general), ecole (id) pour déplier ses équipes.
 */
declare(strict_types=1);

require __DIR__ . '/inc/bootstrap.php';
require_once RACINE . '/inc/cache.php';
require_once RACINE . '/inc/layout.php';

$data = donnees_publiques();
$vues = [];
foreach ($data['categories'] as $c) {
    $vues[$c['code']] = 'Catégorie ' . substr($c['code'], 3) . ' · ' . $c['nom'];
}
$vues['general'] = 'Général';
$vue = isset($vues[$_GET['vue'] ?? '']) ? (string) $_GET['vue'] : 'general';
$ouverte = filter_input(INPUT_GET, 'ecole', FILTER_VALIDATE_INT) ?: null;
$lignes = $data['ecoles_classement'][$vue] ?? [];
$modeEquipes = ($data['tournoi']['mode_general'] ?? 'categories') === 'equipes';

page_debut($data, 'Écoles', 'ecoles');
?>
<div class="chips" aria-label="Vue">
  <?php foreach ($vues as $code => $lib): ?>
    <?= chip($lib, ['vue' => $code, 'ecole' => null], $code === $vue) ?>
  <?php endforeach; ?>
</div>

<aside class="explication">
  <strong>Un classement équitable.</strong>
  Chaque équipe pèse 100 % ÷ nombre d'équipes de son école : une école à 3 équipes a autant de chances qu'une école à 5.
  Le score d'une équipe = points obtenus ÷ points maximum possibles.
  <?php if ($vue === 'general'): ?>
    <?= $modeEquipes ? 'Le général est la moyenne de toutes les équipes de l\'école.'
        : 'Le général est la moyenne des deux catégories (50 % chacune).' ?>
  <?php endif; ?>
</aside>

<ol class="ecoles">
<?php foreach ($lignes as $l): ?>
  <?php $ouvert = $ouverte === $l['ecole_id']; ?>
  <li class="ecole<?= $l['rang'] !== null && $l['rang'] <= 3 ? ' med' . (int) $l['rang'] : '' ?><?= $ouvert ? ' ouverte' : '' ?>" id="e<?= (int) $l['ecole_id'] ?>">
    <a class="ecole-tete" href="<?= e(url_avec(['ecole' => $ouvert ? null : $l['ecole_id']])) ?>#e<?= (int) $l['ecole_id'] ?>">
      <span class="rang"><?= $l['rang'] ?? '—' ?></span>
      <span class="ecole-nom"><strong><?= e($l['nom']) ?></strong>
        <small>
          <?php if ($vue === 'general' && !$modeEquipes): ?>
            <?= e(implode(' · ', array_map(static fn($code, $pc) => 'cat. ' . substr($code, 3) . ' : ' . $pc['nb'] . ' × ' . str_replace('.', ',', (string) round(50 / $pc['nb'], 1)) . ' %',
                array_keys($l['par_categorie']), $l['par_categorie']))) ?>
          <?php else: ?>
            <?= (int) $l['nb_equipes'] ?> équipe<?= $l['nb_equipes'] > 1 ? 's' : '' ?><?= $l['poids'] ? ' · ' . str_replace('.', ',', (string) round($l['poids'], 1)) . ' % chacune' : '' ?>
          <?php endif; ?>
          · <?= (int) $l['J'] ?> match<?= $l['J'] > 1 ? 's' : '' ?> · <?= (int) $l['V'] ?>V <?= (int) $l['N'] ?>N <?= (int) $l['D'] ?>D<?= $l['F'] ? ' ' . (int) $l['F'] . 'F' : '' ?>
        </small>
      </span>
      <span class="pct"><?= e(pct($l['pct'])) ?></span>
    </a>
    <?php if ($ouvert): ?>
      <ul class="ecole-equipes">
      <?php foreach ($data['equipes'] as $q): ?>
        <?php if ($q['ecole_id'] === $l['ecole_id'] && ($vue === 'general' || $q['categorie'] === $vue)): ?>
          <li><a href="equipe.php?id=<?= (int) $q['id'] ?>"><?= e($q['nom']) ?> <small>niveau <?= e($q['niveau_libelle']) ?></small></a>
            <span class="pct"><?= e(pct($q['stats']['pct'])) ?></span></li>
        <?php endif; ?>
      <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </li>
<?php endforeach; ?>
</ol>
<?php page_fin();
