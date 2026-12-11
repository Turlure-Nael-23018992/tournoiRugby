<?php
/*
 * Cache public cache/live.json : régénéré à chaque écriture côté admin,
 * lu par les pages publiques et api/live.php (aucun calcul ni SQL à chaque visite).
 */
declare(strict_types=1);

function chemin_cache(): string
{
    return RACINE . '/cache/live.json';
}

/** Retire les données internes (notes, auteurs des modifications…) avant publication. */
function filtrer_public(array $calc): array
{
    unset($calc['_modifs'], $calc['_avertissements']);
    foreach ($calc['equipes'] as &$q) {
        unset($q['notes']);
    }
    unset($q);
    foreach ($calc['matchs'] as &$m) {
        unset($m['modifie_par'], $m['avertissement']);
    }
    unset($m);
    return $calc;
}

/** Recalcule (si besoin) et écrit live.json + live.json.gz de façon atomique. */
function regen_live_cache(?array $calc = null): array
{
    require_once __DIR__ . '/repo.php';
    $calc ??= calculer_tout(db());
    $public = filtrer_public($calc);
    $json = json_encode($public, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $fichier = chemin_cache();
    $dir = dirname($fichier);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $tmp = $dir . '/.live-' . bin2hex(random_bytes(4));
    file_put_contents($tmp, $json);
    rename($tmp, $fichier);
    if (function_exists('gzencode')) {
        file_put_contents($tmp, gzencode($json, 6));
        rename($tmp, $fichier . '.gz');
    }
    return $public;
}

/** Données publiques : lues depuis le cache, régénérées s'il manque ou est d'un ancien format. */
function donnees_publiques(): array
{
    $fichier = chemin_cache();
    if (is_file($fichier)) {
        $data = json_decode((string) file_get_contents($fichier), true);
        require_once __DIR__ . '/repo.php';
        if (is_array($data) && ($data['format'] ?? 0) === FORMAT_DONNEES) {
            return $data;
        }
    }
    return regen_live_cache();
}
