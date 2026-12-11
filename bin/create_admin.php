<?php
/*
 * Création d'un compte super-admin (CLI uniquement).
 *
 *   php bin/create_admin.php
 *   php bin/create_admin.php "Prénom Nom" email@exemple.fr
 *
 * Le mot de passe est demandé au clavier (masqué), 10 caractères minimum.
 * Si l'email existe déjà, le compte est réactivé, passé super-admin et son mot de passe remplacé.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require __DIR__ . '/../inc/bootstrap.php';

function demander(string $question, bool $masque = false): string
{
    echo $question;
    if ($masque && DIRECTORY_SEPARATOR === '/' && posix_isatty_safe()) {
        shell_exec('stty -echo');
        $v = fgets(STDIN);
        shell_exec('stty echo');
        echo "\n";
    } else {
        $v = fgets(STDIN);
    }
    return trim((string) $v);
}

function posix_isatty_safe(): bool
{
    return function_exists('posix_isatty') ? posix_isatty(STDIN) : stream_isatty(STDIN);
}

$nom = $argv[1] ?? demander('Nom affiché : ');
$email = strtolower($argv[2] ?? demander('Email : '));

if ($nom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Nom ou email invalide.\n");
    exit(1);
}

$mdp = demander('Mot de passe (10 caractères min.) : ', true);
if (mb_strlen($mdp) < 10) {
    fwrite(STDERR, "Mot de passe trop court (10 caractères minimum).\n");
    exit(1);
}
if (posix_isatty_safe() && demander('Confirmer le mot de passe : ', true) !== $mdp) {
    fwrite(STDERR, "Les mots de passe ne correspondent pas.\n");
    exit(1);
}

$hash = password_hash($mdp, PASSWORD_DEFAULT);
$st = db()->prepare('SELECT id FROM admins WHERE email = ?');
$st->execute([$email]);
$id = $st->fetchColumn();

if ($id) {
    db()->prepare("UPDATE admins SET nom = ?, mot_de_passe_hash = ?, role = 'super', actif = 1 WHERE id = ?")
        ->execute([$nom, $hash, $id]);
    echo "Compte existant mis à jour (super-admin, actif).\n";
} else {
    db()->prepare("INSERT INTO admins (nom, email, mot_de_passe_hash, role, terrains, actif, cree_le) VALUES (?, ?, ?, 'super', NULL, 1, ?)")
        ->execute([$nom, $email, $hash, maintenant()]);
    echo "Super-admin créé : $email\n";
}
