<?php
/*
 * Gestion des comptes (super-admin) : créer, modifier, désactiver, réinitialiser le mot de passe, supprimer.
 * Garde-fous : impossible de se désactiver/supprimer soi-même, toujours au moins un super-admin actif.
 */
declare(strict_types=1);

require __DIR__ . '/../inc/admin.php';

$u = require_role('super');
$db = db();

function nb_supers_actifs(PDO $db): int
{
    return (int) $db->query("SELECT COUNT(*) FROM admins WHERE role = 'super' AND actif = 1")->fetchColumn();
}

function compte(PDO $db, int $id): ?array
{
    $st = $db->prepare('SELECT id, nom, email, role, terrains, actif FROM admins WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $op = (string) ($_POST['op'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $nom = trim((string) ($_POST['nom'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $role = (string) ($_POST['role'] ?? '');
    $terrains = normaliser_terrains((array) ($_POST['terrains'] ?? []));
    $mdp = (string) ($_POST['mot_de_passe'] ?? '');
    $erreur = null;

    $cible = $id ? compte($db, $id) : null;
    if ($op !== 'creer' && !$cible) {
        refuser('Compte introuvable.', 404);
    }
    // Ce compte est-il le dernier super-admin actif ?
    $dernierSuper = $cible && $cible['role'] === 'super' && (int) $cible['actif'] === 1 && nb_supers_actifs($db) <= 1;

    switch ($op) {
        case 'creer':
            if ($nom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset(ROLES[$role])) {
                $erreur = 'Nom, email et rôle sont obligatoires.';
            } elseif (mb_strlen($mdp) < 10) {
                $erreur = 'Mot de passe initial : 10 caractères minimum.';
            } else {
                $st = $db->prepare('SELECT COUNT(*) FROM admins WHERE email = ?');
                $st->execute([$email]);
                if ($st->fetchColumn()) {
                    $erreur = 'Cet email est déjà utilisé.';
                }
            }
            if (!$erreur) {
                $db->prepare('INSERT INTO admins (nom, email, mot_de_passe_hash, role, terrains, actif, cree_le) VALUES (?, ?, ?, ?, ?, 1, ?)')
                    ->execute([mb_substr($nom, 0, 80), $email, password_hash($mdp, PASSWORD_DEFAULT), $role, $role === 'saisie' ? $terrains : null, maintenant()]);
                $nouvelId = (int) $db->lastInsertId();
                log_action($u['id'], 'compte', 'admin:' . $nouvelId, null, ['nom' => $nom, 'email' => $email, 'role' => $role, 'terrains' => $terrains]);
                flash('ok', "Compte créé pour $nom.");
            }
            break;

        case 'modifier':
            if ($nom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !isset(ROLES[$role])) {
                $erreur = 'Nom, email et rôle sont obligatoires.';
            } elseif ($dernierSuper && $role !== 'super') {
                $erreur = 'Impossible : c\'est le dernier super-admin actif.';
            } else {
                $st = $db->prepare('SELECT COUNT(*) FROM admins WHERE email = ? AND id <> ?');
                $st->execute([$email, $id]);
                if ($st->fetchColumn()) {
                    $erreur = 'Cet email est déjà utilisé.';
                }
            }
            if (!$erreur) {
                $apres = ['nom' => mb_substr($nom, 0, 80), 'email' => $email, 'role' => $role, 'terrains' => $role === 'saisie' ? $terrains : null];
                $db->prepare('UPDATE admins SET nom = ?, email = ?, role = ?, terrains = ? WHERE id = ?')->execute([...array_values($apres), $id]);
                log_action($u['id'], 'compte', 'admin:' . $id, array_intersect_key($cible, $apres), $apres);
                flash('ok', 'Compte modifié.');
            }
            break;

        case 'activer':
        case 'desactiver':
            $actif = $op === 'activer' ? 1 : 0;
            if (!$actif && $id === $u['id']) {
                $erreur = 'Tu ne peux pas désactiver ton propre compte.';
            } elseif (!$actif && $dernierSuper) {
                $erreur = 'Impossible : c\'est le dernier super-admin actif.';
            } else {
                $db->prepare('UPDATE admins SET actif = ? WHERE id = ?')->execute([$actif, $id]);
                log_action($u['id'], 'compte', 'admin:' . $id, ['actif' => (int) $cible['actif']], ['actif' => $actif]);
                flash('ok', $actif ? 'Compte réactivé.' : 'Compte désactivé.');
            }
            break;

        case 'mdp':
            if (mb_strlen($mdp) < 10) {
                $erreur = 'Nouveau mot de passe : 10 caractères minimum.';
            } else {
                $db->prepare('UPDATE admins SET mot_de_passe_hash = ? WHERE id = ?')->execute([password_hash($mdp, PASSWORD_DEFAULT), $id]);
                log_action($u['id'], 'compte', 'admin:' . $id, null, ['mot_de_passe' => 'réinitialisé']);
                flash('ok', 'Mot de passe réinitialisé pour ' . $cible['nom'] . '.');
            }
            break;

        case 'supprimer':
            if ($id === $u['id']) {
                $erreur = 'Tu ne peux pas supprimer ton propre compte.';
            } elseif ($dernierSuper) {
                $erreur = 'Impossible de supprimer le dernier super-admin.';
            } else {
                $db->prepare('DELETE FROM admins WHERE id = ?')->execute([$id]);
                log_action($u['id'], 'compte', 'admin:' . $id, array_intersect_key($cible, ['nom' => 1, 'email' => 1, 'role' => 1]), null);
                flash('ok', 'Compte supprimé.');
            }
            break;

        default:
            refuser('Opération inconnue.', 400);
    }
    if ($erreur) {
        flash('erreur', $erreur);
    }
    rediriger('comptes.php');
}

$comptes = $db->query('SELECT id, nom, email, role, terrains, actif, derniere_connexion FROM admins ORDER BY actif DESC, role, nom')->fetchAll();

/** Champs communs création / modification. */
function champs_compte(array $c, string $suffixe): void
{
    $terr = array_map('intval', array_filter(explode(',', (string) ($c['terrains'] ?? ''))));
    ?>
  <div class="ligne-form">
    <div><label for="nom<?= $suffixe ?>">Nom</label><input type="text" id="nom<?= $suffixe ?>" name="nom" value="<?= e($c['nom'] ?? '') ?>" maxlength="80" required></div>
    <div><label for="email<?= $suffixe ?>">Email</label><input type="email" id="email<?= $suffixe ?>" name="email" value="<?= e($c['email'] ?? '') ?>" required></div>
    <div><label for="role<?= $suffixe ?>">Rôle</label>
      <select id="role<?= $suffixe ?>" name="role">
        <?php foreach (ROLE_LIBELLES as $r => $lib): ?>
          <option value="<?= $r ?>"<?= ($c['role'] ?? 'saisie') === $r ? ' selected' : '' ?>><?= $lib ?></option>
        <?php endforeach; ?>
      </select></div>
  </div>
  <fieldset><legend>Terrains autorisés <small>(rôle Saisie ; aucun coché = tous)</small></legend>
    <div class="cases">
    <?php for ($t = 1; $t <= NB_TERRAINS; $t++): ?>
      <label><input type="checkbox" name="terrains[]" value="<?= $t ?>"<?= in_array($t, $terr, true) ? ' checked' : '' ?>> T<?= $t ?></label>
    <?php endfor; ?>
    </div>
  </fieldset>
<?php
}

admin_debut('Comptes', 'comptes', $u);
?>
<h2>Comptes organisateurs</h2>
<?php foreach ($comptes as $c): $cid = (int) $c['id']; ?>
  <details class="carte">
    <summary><strong><?= e($c['nom']) ?></strong> — <?= e($c['email']) ?> · <?= e(ROLE_LIBELLES[$c['role']]) ?>
      <?= $c['role'] === 'saisie' ? ' · ' . ($c['terrains'] ? 'T' . e(str_replace(',', ', T', $c['terrains'])) : 'tous terrains') : '' ?>
      <?= (int) $c['actif'] ? '' : ' · <strong>désactivé</strong>' ?>
      <?= $cid === $u['id'] ? ' (toi)' : '' ?></summary>
    <p class="note">Dernière connexion : <?= e($c['derniere_connexion'] ? substr($c['derniere_connexion'], 0, 16) : 'jamais') ?></p>
    <form method="post" action="comptes.php">
      <?= csrf_field() ?><input type="hidden" name="op" value="modifier"><input type="hidden" name="id" value="<?= $cid ?>">
      <?php champs_compte($c, (string) $cid); ?>
      <p><button type="submit">Enregistrer</button></p>
    </form>
    <form method="post" action="comptes.php" class="ligne-form">
      <?= csrf_field() ?><input type="hidden" name="op" value="mdp"><input type="hidden" name="id" value="<?= $cid ?>">
      <div><label for="mdp<?= $cid ?>">Nouveau mot de passe</label><input type="password" id="mdp<?= $cid ?>" name="mot_de_passe" minlength="10" autocomplete="new-password" required></div>
      <button type="submit" class="secondaire">Réinitialiser le mot de passe</button>
    </form>
    <?php if ($cid !== $u['id']): ?>
    <div class="ligne-form">
      <form method="post" action="comptes.php">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>">
        <input type="hidden" name="op" value="<?= (int) $c['actif'] ? 'desactiver' : 'activer' ?>">
        <button type="submit" class="secondaire"><?= (int) $c['actif'] ? 'Désactiver' : 'Réactiver' ?></button>
      </form>
      <form method="post" action="comptes.php" data-confirm="Supprimer définitivement ce compte ?">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $cid ?>"><input type="hidden" name="op" value="supprimer">
        <button type="submit" class="danger">Supprimer</button>
      </form>
    </div>
    <?php endif; ?>
  </details>
<?php endforeach; ?>

<form method="post" action="comptes.php" class="carte">
  <?= csrf_field() ?><input type="hidden" name="op" value="creer">
  <h3>Nouveau compte</h3>
  <?php champs_compte([], 'n'); ?>
  <label for="mdpn">Mot de passe initial <small>(10 caractères min., à transmettre à la personne)</small></label>
  <input type="password" id="mdpn" name="mot_de_passe" minlength="10" autocomplete="new-password" required>
  <p><button type="submit">Créer le compte</button></p>
</form>
<?php admin_fin();
