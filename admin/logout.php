<?php
declare(strict_types=1);

require __DIR__ . '/../inc/admin.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    deconnecter();
}
rediriger('login.php');
