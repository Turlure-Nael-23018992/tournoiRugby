<?php
/*
 * Journal des actions des organisateurs (qui, quand, quoi, avant → après).
 */
declare(strict_types=1);

/**
 * @param string $action score, statut, forfait, reset_match, equipe, reglages, compte, import, init…
 * @param string|null $cible ex. "match:12", "equipe:4", "admin:2"
 */
function log_action(?int $adminId, string $action, ?string $cible, ?array $avant, ?array $apres): void
{
    $enc = static fn(?array $a) => $a === null ? null : json_encode($a, JSON_UNESCAPED_UNICODE);
    $st = db()->prepare('INSERT INTO journal (admin_id, action, cible, avant, apres, le) VALUES (?, ?, ?, ?, ?, ?)');
    $st->execute([$adminId, $action, $cible, $enc($avant), $enc($apres), maintenant()]);
}
