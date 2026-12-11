<?php
/*
 * Journal des actions (super-admin) : paginé, filtrable par admin, match et date.
 */
declare(strict_types=1);

require __DIR__ . '/../inc/admin.php';

$u = require_role('super');
$db = db();
const PAR_PAGE = 50;

$admin = filter_input(INPUT_GET, 'admin', FILTER_VALIDATE_INT) ?: null;
$match = filter_input(INPUT_GET, 'match', FILTER_VALIDATE_INT) ?: null;
$date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['date'] ?? '')) ? (string) $_GET['date'] : null;
$action = preg_match('/^[a-z_]{1,40}$/', (string) ($_GET['action'] ?? '')) ? (string) $_GET['action'] : null;
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = [];
$params = [];
if ($admin) {
    $where[] = 'j.admin_id = ?';
    $params[] = $admin;
}
if ($match) {
    $where[] = 'j.cible = ?';
    $params[] = 'match:' . $match;
}
if ($date) {
    $where[] = 'j.le >= ? AND j.le < ?';
    $params[] = $date . ' 00:00:00';
    $params[] = date('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00';
}
if ($action) {
    $where[] = 'j.action = ?';
    $params[] = $action;
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int) q("SELECT COUNT(*) FROM journal j $sqlWhere", $params)->fetchColumn();
$pages = max(1, (int) ceil($total / PAR_PAGE));
$page = min($page, $pages);
$lignes = q("SELECT j.*, a.nom AS admin_nom FROM journal j LEFT JOIN admins a ON a.id = j.admin_id $sqlWhere
             ORDER BY j.id DESC LIMIT ? OFFSET ?", [...$params, PAR_PAGE, ($page - 1) * PAR_PAGE])->fetchAll();
$admins = $db->query('SELECT id, nom FROM admins ORDER BY nom')->fetchAll();
$actions = $db->query('SELECT DISTINCT action FROM journal ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

/** Affiche « clé : avant → après » pour les clés modifiées. */
function diff_journal(?string $avant, ?string $apres): string
{
    $a = $avant ? (json_decode($avant, true) ?: []) : [];
    $b = $apres ? (json_decode($apres, true) ?: []) : [];
    $fmt = static fn($v) => $v === null ? '∅' : (is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v);
    $out = [];
    foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
        $va = $a[$k] ?? null;
        $vb = $b[$k] ?? null;
        if ($va === $vb && $avant && $apres) {
            continue;
        }
        $out[] = $k . ' : ' . ($avant ? $fmt($va) . ' → ' : '') . ($apres ? $fmt($vb) : 'supprimé');
    }
    return implode("\n", $out);
}

admin_debut('Journal', 'journal', $u);
?>
<h2>Journal <small><?= $total ?> entrée(s)</small></h2>
<form method="get" action="journal.php" class="carte ligne-form">
  <div><label for="fa">Organisateur</label>
    <select id="fa" name="admin"><option value="">Tous</option>
      <?php foreach ($admins as $a): ?><option value="<?= (int) $a['id'] ?>"<?= $admin === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['nom']) ?></option><?php endforeach; ?>
    </select></div>
  <div><label for="fact">Action</label>
    <select id="fact" name="action"><option value="">Toutes</option>
      <?php foreach ($actions as $ac): ?><option<?= $action === $ac ? ' selected' : '' ?>><?= e($ac) ?></option><?php endforeach; ?>
    </select></div>
  <div><label for="fm">N° de match</label><input type="number" id="fm" name="match" value="<?= e($match) ?>" min="1"></div>
  <div><label for="fd">Date</label><input type="date" id="fd" name="date" value="<?= e($date) ?>"></div>
  <button type="submit">Filtrer</button>
  <a class="btn secondaire" href="journal.php">Effacer</a>
</form>
<div class="defile">
<table class="admin">
  <tr><th>Quand</th><th>Qui</th><th>Action</th><th>Cible</th><th>Avant → après</th></tr>
  <?php foreach ($lignes as $l): ?>
    <tr><td><?= e(substr($l['le'], 0, 16)) ?></td><td><?= e($l['admin_nom'] ?? ($l['admin_id'] ? '#' . $l['admin_id'] : 'système')) ?></td>
      <td><?= e($l['action']) ?></td>
      <td><?php if (str_starts_with((string) $l['cible'], 'match:')): ?><a href="journal.php?match=<?= (int) substr($l['cible'], 6) ?>"><?= e($l['cible']) ?></a><?php else: ?><?= e($l['cible']) ?><?php endif; ?></td>
      <td class="diff-json"><?= e(diff_journal($l['avant'], $l['apres'])) ?></td></tr>
  <?php endforeach; ?>
</table>
</div>
<div class="pagination">
  <?php if ($page > 1): ?><a class="btn secondaire" href="<?= e(url_avec(['page' => $page - 1])) ?>">← Plus récent</a><?php endif; ?>
  <span>Page <?= $page ?> / <?= $pages ?></span>
  <?php if ($page < $pages): ?><a class="btn secondaire" href="<?= e(url_avec(['page' => $page + 1])) ?>">Plus ancien →</a><?php endif; ?>
</div>
<?php admin_fin();
