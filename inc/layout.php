<?php
/*
 * Gabarits communs : en-tête, navigation, pied de page, petites fonctions d'affichage.
 */
declare(strict_types=1);

const JOURS_FR = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
const MOIS_FR = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août',
    'septembre', 'octobre', 'novembre', 'décembre'];

/** "2026-06-13" → "samedi 13 juin 2026" */
function date_fr(?string $ymd): string
{
    if (!$ymd || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $ymd, $p)) {
        return '';
    }
    $ts = mktime(12, 0, 0, (int) $p[2], (int) $p[3], (int) $p[1]);
    return JOURS_FR[(int) date('w', $ts)] . ' ' . (int) $p[3] . ' ' . MOIS_FR[(int) $p[2]] . ' ' . $p[1];
}

/** 63.04 → "63,0 %" ; null → "—" */
function pct(?float $x): string
{
    return $x === null ? '—' : number_format($x, 1, ',', ' ') . "\u{00A0}%";
}

/** Différence signée : +3, −2, 0 */
function signe(int|float $x): string
{
    return $x > 0 ? '+' . $x : ($x < 0 ? '−' . abs($x) : '0');
}

/** URL de la page courante avec certains paramètres GET modifiés (null = supprimé). */
function url_avec(array $modifs, ?string $page = null): string
{
    $params = array_merge($_GET, $modifs);
    $params = array_filter($params, static fn($v) => $v !== null && $v !== '');
    $page ??= basename($_SERVER['SCRIPT_NAME']);
    return $page . ($params ? '?' . http_build_query($params) : '');
}

function libelle_statut(string $statut, ?string $forfait = null): string
{
    if ($forfait) {
        return 'Forfait';
    }
    return ['a_venir' => 'À venir', 'en_cours' => 'En direct', 'termine' => 'Terminé'][$statut] ?? $statut;
}

/** Petit ballon de rugby en SVG (seule « icône » de l'interface). */
function svg_ballon(): string
{
    return '<svg class="ballon" viewBox="0 0 40 26" aria-hidden="true"><ellipse cx="20" cy="13" rx="18" ry="11" fill="#f2b705"/>'
        . '<path d="M10 13h20M15 10v6M20 10v6M25 10v6" stroke="#0f3d2e" stroke-width="2" stroke-linecap="round"/></svg>';
}

/**
 * En-tête des pages publiques.
 * @param array  $data   données publiques (donnees_publiques())
 * @param string $onglet matchs | classements | ecoles | equipes
 */
function page_debut(array $data, string $titre, string $onglet): void
{
    demarrer_compression();
    header('Content-Type: text/html; charset=utf-8');
    $t = $data['tournoi'];
    $sous = array_filter([date_fr($t['date_tournoi'] ?? null), $t['lieu'] ?? '']);
    $onglets = ['matchs' => ['index.php', 'Matchs'], 'classements' => ['classements.php', 'Classements'],
        'ecoles' => ['ecoles.php', 'Écoles'], 'equipes' => ['equipes.php', 'Équipes']];
    ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titre) ?> — <?= e($t['nom_tournoi']) ?></title>
<link rel="icon" href="data:,">
<link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="assets/css/print.css" media="print">
<script src="assets/js/live.js" defer></script>
</head>
<body data-maj="<?= e($data['maj']) ?>" data-api="api/live.php">
<header class="entete">
  <a class="entete-titre" href="index.php"><?= svg_ballon() ?><span>
    <strong><?= e($t['nom_tournoi']) ?></strong>
    <?php if ($sous): ?><small><?= e(implode(' · ', $sous)) ?></small><?php endif; ?>
  </span></a>
</header>
<div id="bandeau">
  <?php if (!empty($t['annonce'])): ?><p class="annonce"><?= e($t['annonce']) ?></p><?php endif; ?>
  <p class="maj">Dernière mise à jour : <?= e(substr($data['maj'], 11, 5)) ?></p>
</div>
<nav class="onglets" aria-label="Sections">
  <?php foreach ($onglets as $cle => [$href, $lib]): ?>
  <a href="<?= $href ?>"<?= $cle === $onglet ? ' aria-current="page"' : '' ?>><?= $lib ?></a>
  <?php endforeach; ?>
</nav>
<main id="contenu">
<?php
}

function page_fin(): void
{
    ?>
</main>
<footer class="pied"><a href="admin/">Espace organisateurs</a></footer>
</body>
</html>
<?php
}

/** Puce de filtre (lien GET, fonctionne sans JavaScript). */
function chip(string $libelle, array $modifs, bool $actif): string
{
    return '<a class="chip' . ($actif ? ' actif' : '') . '" href="' . e(url_avec($modifs)) . '"'
        . ($actif ? ' aria-current="true"' : '') . '>' . e($libelle) . '</a>';
}

/** Carte d'un match (pages publiques). */
function carte_match(array $m, bool $avecNiveau = true): string
{
    $statut = $m['forfait'] ? 'forfait' : $m['statut'];
    $joue = $m['statut'] !== 'a_venir';
    $nom = static function (string $c) use ($m): string {
        $cls = 'eq';
        if (!$m['equipe_' . $c . '_id']) {
            $cls .= ' attente';
        } elseif ($m['vainqueur'] && $m['vainqueur'] === $m['equipe_' . $c . '_id']) {
            $cls .= ' gagnant';
        }
        $html = $m['equipe_' . $c . '_id']
            ? '<a href="equipe.php?id=' . (int) $m['equipe_' . $c . '_id'] . '">' . e($m['nom_' . $c]) . '</a>'
            : e($m['nom_' . $c]);
        return '<span class="' . $cls . '">' . $html . '</span>';
    };
    $score = static fn(string $c) => $joue && $m['score_' . $c] !== null ? (string) (int) $m['score_' . $c] : '';
    $badge = $m['statut'] === 'en_cours' && !$m['forfait']
        ? '<span class="badge direct"><span class="point"></span>En direct</span>'
        : '<span class="badge ' . e($statut) . '">' . e(libelle_statut($m['statut'], $m['forfait'])) . '</span>';

    ob_start(); ?>
<article class="match st-<?= e($statut) ?>" id="m<?= (int) $m['id'] ?>" data-id="<?= (int) $m['id'] ?>">
  <div class="match-tete">
    <span class="heure"><?= e($m['heure']) ?></span>
    <span>Terrain <?= (int) $m['terrain'] ?></span>
    <?php if ($avecNiveau): ?><span>Niveau <?= e($m['niveau_libelle']) ?></span><?php endif; ?>
    <span class="libelle<?= $m['phase'] === 'classement' ? ' fort' : '' ?>"><?= e($m['libelle']) ?></span>
    <?= $badge ?>
  </div>
  <div class="match-corps">
    <div class="ligne-eq"><?= $nom('a') ?><span class="score"><?= $score('a') ?></span></div>
    <div class="ligne-eq"><?= $nom('b') ?><span class="score"><?= $score('b') ?></span></div>
  </div>
</article>
<?php
    return (string) ob_get_clean();
}

/** Tableau de classement d'une poule (§ 4.2). */
function table_poule(array $cl, ?string $titre = null): string
{
    ob_start(); ?>
<div class="bloc-poule">
  <?php if ($titre): ?><h3><?= e($titre) ?> <small class="progression"><?= (int) $cl['joues'] ?> / <?= (int) $cl['total'] ?> matchs joués</small></h3><?php endif; ?>
  <div class="defile">
  <table class="classement">
    <thead><tr><th>#</th><th class="g">Équipe</th><th title="Joués">J</th><th title="Victoires">V</th><th title="Nuls">N</th><th title="Défaites">D</th><th title="Forfaits">F</th><th title="Essais marqués">E+</th><th title="Essais encaissés">E−</th><th title="Différence (plafonnée)">Diff</th><th>Pts</th></tr></thead>
    <tbody>
    <?php foreach ($cl['lignes'] as $l): ?>
      <tr><td><?= (int) $l['rang'] ?></td><td class="g"><a href="equipe.php?id=<?= (int) $l['equipe_id'] ?>"><?= e($l['nom']) ?></a></td>
        <td><?= $l['J'] ?></td><td><?= $l['V'] ?></td><td><?= $l['N'] ?></td><td><?= $l['D'] ?></td><td><?= $l['F'] ?></td>
        <td><?= $l['pour'] ?></td><td><?= $l['contre'] ?></td><td><?= e(signe($l['diff'])) ?></td><td class="pts"><?= $l['pts'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php
    return (string) ob_get_clean();
}
