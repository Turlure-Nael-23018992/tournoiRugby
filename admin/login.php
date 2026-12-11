<?php
declare(strict_types=1);

require __DIR__ . '/../inc/admin.php';

$erreur = null;
$email = '';
$suite = (string) ($_GET['suite'] ?? $_POST['suite'] ?? '');
// Redirection uniquement vers une page de /admin/ (pas d'URL externe)
if (!preg_match('/^[a-z_]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $suite)) {
    $suite = 'scores.php';
}

if (utilisateur()) {
    rediriger($suite);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim((string) ($_POST['email'] ?? ''));
    if (tenter_connexion($email, (string) ($_POST['mot_de_passe'] ?? ''))) {
        rediriger($suite);
    }
    $erreur = 'Identifiants incorrects, ou trop de tentatives (accès bloqué 15 minutes après 5 échecs).';
}

demarrer_compression();
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Connexion — Organisateurs</title>
<link rel="icon" href="data:,">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<header class="entete"><a class="entete-titre" href="../index.php"><?= svg_ballon() ?><span><strong>Espace organisateurs</strong></span></a></header>
<main class="connexion">
  <h2>Connexion</h2>
  <?php if ($erreur): ?><div class="message erreur" role="alert"><?= e($erreur) ?></div><?php endif; ?>
  <form method="post" action="login.php" class="carte">
    <?= csrf_field() ?>
    <input type="hidden" name="suite" value="<?= e($suite) ?>">
    <label for="email">Email</label>
    <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
    <label for="mdp">Mot de passe</label>
    <input type="password" id="mdp" name="mot_de_passe" autocomplete="current-password" required>
    <p><button type="submit">Se connecter</button></p>
  </form>
  <p><a href="../index.php">← Retour au site public</a></p>
</main>
</body>
</html>
