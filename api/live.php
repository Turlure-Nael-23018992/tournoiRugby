<?php
/*
 * API publique (GET) : toutes les données des pages publiques en JSON.
 * Sert le fichier cache/live.json (régénéré à chaque écriture admin) :
 * aucune requête SQL tant que le cache existe. ETag / Last-Modified → 304.
 */
declare(strict_types=1);

require __DIR__ . '/../inc/bootstrap.php';
require_once RACINE . '/inc/cache.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

$fichier = chemin_cache();
if (!is_file($fichier)) {
    regen_live_cache(); // seul cas où la base est interrogée
}
clearstatcache();

$gz = is_file($fichier . '.gz') && str_contains($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip');
$servi = $gz ? $fichier . '.gz' : $fichier;
$mtime = (int) filemtime($fichier);
$etag = '"' . dechex($mtime) . '-' . dechex((int) filesize($fichier)) . ($gz ? '-gz' : '') . '"';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=10');
header('Vary: Accept-Encoding');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('Access-Control-Allow-Origin: *');

$inm = $_SERVER['HTTP_IF_NONE_MATCH'] ?? null;
$ims = $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? null;
if (($inm !== null && trim($inm) === $etag) || ($inm === null && $ims !== null && strtotime($ims) >= $mtime)) {
    http_response_code(304);
    exit;
}
if ($gz) {
    header('Content-Encoding: gzip');
}
header('Content-Length: ' . filesize($servi));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    readfile($servi);
}
