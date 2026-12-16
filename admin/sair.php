<?php
declare(strict_types=1);
require __DIR__ . '/_inc.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    admin_verificar_csrf();
    admin_log('logout');
    admin_sair();
}
header('Location: index.php');
