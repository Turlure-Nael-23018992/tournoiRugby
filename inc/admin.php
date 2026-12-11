<?php
/*
 * Chargé par toutes les pages de /admin/ : dépendances + gabarit de l'espace organisateurs.
 */
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RACINE . '/inc/auth.php';
require_once RACINE . '/inc/csrf.php';
require_once RACINE . '/inc/layout.php';
require_once RACINE . '/inc/repo.php';

if (PHP_SAPI !== 'cli') {
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
}

/** Redirection après un POST (motif PRG). */
function rediriger(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function admin_debut(string $titre, string $actif, array $u, string $classeBody = ''): void
{
    demarrer_compression();
    header('Content-Type: text/html; charset=utf-8');
    $liens = [
        'scores' => ['scores.php', 'Scores', 'saisie'],
        'feuilles' => ['feuilles.php', 'Feuilles', 'saisie'],
        'equipes' => ['equipes.php', 'Équipes', 'admin'],
        'reglages' => ['reglages.php', 'Réglages', 'admin'],
        'qr' => ['qr.php', 'QR code', 'admin'],
        'donnees' => ['donnees.php', 'Données', 'admin'],
        'comptes' => ['comptes.php', 'Comptes', 'super'],
        'journal' => ['journal.php', 'Journal', 'super'],
    ];
    ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($titre) ?> — Organisateurs</title>
<link rel="icon" href="data:,">
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/print.css" media="print">
<?php if ($actif === 'qr'): ?><script src="../assets/js/qrcode.min.js" defer></script><?php endif; ?>
<script src="../assets/js/admin.js" defer></script>
</head>
<body class="admin <?= e($classeBody) ?>" data-csrf="<?= e(csrf_token()) ?>">
<div class="admin-barre"><div class="interne">
  <span class="qui"><strong><?= e($u['nom']) ?></strong> · <?= e(ROLE_LIBELLES[$u['role']]) ?><?php
    $t = terrains_autorises($u);
    echo $t !== null ? ' · terrain' . (count($t) > 1 ? 's' : '') . ' ' . e(implode(', ', $t)) : ''; ?></span>
  <a href="../index.php">Voir le site public</a>
  <form method="post" action="logout.php"><?= csrf_field() ?><button type="submit">Déconnexion</button></form>
</div></div>
<nav class="admin-nav" aria-label="Administration">
  <?php foreach ($liens as $cle => [$href, $lib, $role]): ?>
    <?php if (a_role($u, $role)): ?>
      <a href="<?= $href ?>"<?= $cle === $actif ? ' aria-current="page"' : '' ?>><?= $lib ?></a>
    <?php endif; ?>
  <?php endforeach; ?>
</nav>
<main>
<?php foreach (flashes() as [$type, $msg]): ?>
  <div class="message <?= e($type) ?>"><?= e($msg) ?></div>
<?php endforeach; ?>
<?php
}

function admin_fin(): void
{
    ?>
</main>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
</body>
</html>
<?php
}
