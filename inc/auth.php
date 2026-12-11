<?php
/*
 * Sessions, connexion, rôles et droits par terrain.
 * Tous les contrôles de droits se font ici, côté serveur.
 */
declare(strict_types=1);

const ROLES = ['saisie' => 1, 'admin' => 2, 'super' => 3];
const ROLE_LIBELLES = ['saisie' => 'Saisie', 'admin' => 'Admin', 'super' => 'Super-admin'];
const DUREE_INACTIVITE = 8 * 3600;      // 8 h
const MAX_ECHECS = 5;                   // par email et par IP…
const FENETRE_ECHECS = 15 * 60;         // …sur 15 minutes
const NB_TERRAINS = 8;

function demarrer_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) DUREE_INACTIVITE);
    session_name('tournoi_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => est_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** L'appel vient-il de admin.js (fetch) ? */
function veut_json(): bool
{
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
}

function repondre_json(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Utilisateur connecté (relu en base à chaque requête : désactivation immédiate), ou null. */
function utilisateur(): ?array
{
    static $u = false;
    if ($u !== false) {
        return $u;
    }
    demarrer_session();
    $u = null;
    $id = $_SESSION['admin_id'] ?? null;
    if (!$id) {
        return null;
    }
    if (time() - (int) ($_SESSION['derniere_activite'] ?? 0) > DUREE_INACTIVITE) {
        deconnecter();
        return null;
    }
    $st = db()->prepare('SELECT id, nom, email, role, terrains, actif FROM admins WHERE id = ?');
    $st->execute([$id]);
    $ligne = $st->fetch();
    if (!$ligne || !(int) $ligne['actif']) {
        deconnecter();
        return null;
    }
    $ligne['id'] = (int) $ligne['id'];
    $_SESSION['derniere_activite'] = time();
    $u = $ligne;
    return $u;
}

function deconnecter(): void
{
    demarrer_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'],
            'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    session_destroy();
}

function a_role(array $u, string $role): bool
{
    return (ROLES[$u['role']] ?? 0) >= ROLES[$role];
}

/** Exige une session valide ; sinon redirection vers la connexion (ou 401 JSON). */
function require_login(): array
{
    $u = utilisateur();
    if ($u === null) {
        if (veut_json()) {
            repondre_json(['ok' => false, 'message' => 'Session expirée : reconnecte-toi.'], 401);
        }
        $suite = $_SERVER['REQUEST_METHOD'] === 'GET' ? basename($_SERVER['SCRIPT_NAME']) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']) : '';
        header('Location: login.php' . ($suite ? '?suite=' . urlencode($suite) : ''));
        exit;
    }
    return $u;
}

/** Exige un rôle minimal (saisie < admin < super) ; sinon 403. */
function require_role(string $role): array
{
    $u = require_login();
    if (!a_role($u, $role)) {
        refuser('Accès réservé : rôle « ' . ROLE_LIBELLES[$role] . ' » minimum.');
    }
    return $u;
}

function refuser(string $message, int $code = 403): never
{
    if (veut_json()) {
        repondre_json(['ok' => false, 'message' => $message], $code);
    }
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>Accès refusé</title><link rel="stylesheet" href="../assets/css/style.css"></head>'
        . '<body><main class="connexion"><div class="message erreur">' . e($message) . '</div><p><a href="scores.php">Retour</a></p></main></body></html>';
    exit;
}

/** "1,2,3" → [1, 2, 3] ; null ou vide → null (= tous les terrains). */
function terrains_autorises(array $u): ?array
{
    if ($u['role'] !== 'saisie' || trim((string) $u['terrains']) === '') {
        return null;
    }
    return array_values(array_unique(array_map('intval', array_filter(explode(',', (string) $u['terrains']), 'is_numeric'))));
}

function peut_saisir_terrain(array $u, int $terrain): bool
{
    $t = terrains_autorises($u);
    return $t === null || in_array($terrain, $t, true);
}

/** Normalise une liste de terrains reçue d'un formulaire → "1,2,3" ou null. */
function normaliser_terrains(array $liste): ?string
{
    $t = array_unique(array_filter(array_map('intval', $liste), static fn($n) => $n >= 1 && $n <= NB_TERRAINS));
    sort($t);
    return $t ? implode(',', $t) : null;
}

/* --- Anti-bruteforce ---------------------------------------------------- */

function ip_client(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'inconnue'), 0, 45);
}

function connexion_bloquee(string $email, string $ip): bool
{
    $depuis = date('Y-m-d H:i:s', time() - FENETRE_ECHECS);
    $st = db()->prepare('SELECT
        (SELECT COUNT(*) FROM tentatives_connexion WHERE email = ? AND le >= ?) AS par_email,
        (SELECT COUNT(*) FROM tentatives_connexion WHERE ip = ? AND le >= ?) AS par_ip');
    $st->execute([$email, $depuis, $ip, $depuis]);
    $c = $st->fetch();
    return (int) $c['par_email'] >= MAX_ECHECS || (int) $c['par_ip'] >= MAX_ECHECS;
}

function noter_echec(string $email, string $ip): void
{
    db()->prepare('INSERT INTO tentatives_connexion (email, ip, le) VALUES (?, ?, ?)')->execute([$email, $ip, maintenant()]);
    // ménage : on ne garde qu'une journée
    db()->prepare('DELETE FROM tentatives_connexion WHERE le < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
}

/**
 * Tente une connexion. Renvoie l'utilisateur ou null (message générique côté page).
 */
function tenter_connexion(string $email, string $mdp): ?array
{
    $email = strtolower(trim($email));
    $ip = ip_client();
    if (connexion_bloquee($email, $ip)) {
        return null;
    }
    $st = db()->prepare('SELECT id, mot_de_passe_hash, actif FROM admins WHERE email = ?');
    $st->execute([$email]);
    $a = $st->fetch();
    // password_verify exécuté même si le compte n'existe pas (temps de réponse constant)
    $hash = $a['mot_de_passe_hash'] ?? '$2y$10$BsMRzrjkYBKjO.le3OsnUORvS10BOVJNL/.XH1FUnCF5KSw1gtU6q';
    $ok = password_verify($mdp, $hash) && $a && (int) $a['actif'] === 1;
    if (!$ok) {
        noter_echec($email, $ip);
        return null;
    }
    if (password_needs_rehash($a['mot_de_passe_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE admins SET mot_de_passe_hash = ? WHERE id = ?')->execute([password_hash($mdp, PASSWORD_DEFAULT), $a['id']]);
    }
    db()->prepare('DELETE FROM tentatives_connexion WHERE email = ?')->execute([$email]);
    db()->prepare('UPDATE admins SET derniere_connexion = ? WHERE id = ?')->execute([maintenant(), $a['id']]);

    demarrer_session();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $a['id'];
    $_SESSION['derniere_activite'] = time();
    unset($_SESSION['csrf']);
    return ['id' => (int) $a['id']];
}

/* --- Messages flash ------------------------------------------------------ */

function flash(string $type, string $message): void
{
    demarrer_session();
    $_SESSION['flash'][] = [$type, $message];
}

function flashes(): array
{
    demarrer_session();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}
