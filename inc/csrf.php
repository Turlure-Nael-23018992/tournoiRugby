<?php
/*
 * Protection CSRF : jeton en session, champ caché dans chaque formulaire POST,
 * en-tête X-CSRF-Token pour les requêtes fetch.
 */
declare(strict_types=1);

function csrf_token(): string
{
    demarrer_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Vérifie la méthode POST et le jeton ; arrête la requête sinon. */
function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        refuser('Méthode non autorisée.', 405);
    }
    $recu = (string) ($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($recu === '' || !hash_equals(csrf_token(), $recu)) {
        refuser('Formulaire expiré ou invalide : recharge la page et recommence.', 400);
    }
}
