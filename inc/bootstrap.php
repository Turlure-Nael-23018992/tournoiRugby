<?php
/*
 * Chargé en premier par toutes les pages et scripts.
 * Ne se connecte PAS à la base : la connexion est ouverte à la demande par db().
 */
declare(strict_types=1);

define('RACINE', dirname(__DIR__));

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $fichier = RACINE . '/inc/config.php';
        if (!is_file($fichier)) {
            http_response_code(500);
            exit("Configuration absente : copier inc/config.example.php en inc/config.php.\n");
        }
        $config = require $fichier;
    }
    return $config;
}

date_default_timezone_set(app_config()['timezone'] ?? 'Europe/Paris');
mb_internal_encoding('UTF-8');

if (!empty(app_config()['debug'])) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

require_once RACINE . '/inc/db.php';

/** Échappement HTML de toute sortie. */
function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Date-heure courante au format SQL (heure locale du tournoi). */
function maintenant(): string
{
    return date('Y-m-d H:i:s');
}

function est_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** En-têtes de sécurité communs à toutes les réponses HTML / JSON. */
function entetes_securite(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    header('X-Frame-Options: DENY');
}

/** Compression gzip des pages (allège fortement le trafic mobile). */
function demarrer_compression(): void
{
    if (PHP_SAPI !== 'cli' && extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
        ob_start('ob_gzhandler');
    }
}

entetes_securite();
