<?php
/*
 * Routeur pour le serveur de développement PHP (imite les .htaccess) :
 *   php -S localhost:8000 bin/router.php
 */
$chemin = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(inc|bin|sql|cache|sauvegardes)(/|$)|/\.#', $chemin)) {
    http_response_code(403);
    exit('Accès interdit');
}
return false;
