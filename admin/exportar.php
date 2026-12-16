<?php
declare(strict_types=1);
require __DIR__ . '/_inc.php';
admin_exigir_login();

$id = (string)($_GET['id'] ?? '');
$r = Storage::idValido($id) ? ossi_storage()->obter($id) : null;
if (!$r) { http_response_code(404); exit('Solicitação não encontrada.'); }
admin_log('exportar:' . ($_GET['formato'] ?? ''), $id);

if (($_GET['formato'] ?? '') === 'json') {
    // Exportação sem o CPF cifrado (somente mascarado)
    unset($r['solicitante']['cpf_cifrado'], $r['meta']['ip_hash']);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $id . '.json"');
    echo json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
header('Content-Type: text/plain; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $id . '-sintese.txt"');
echo Report::texto($r, new Schema());
