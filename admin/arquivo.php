<?php
declare(strict_types=1);
require __DIR__ . '/_inc.php';
admin_exigir_login();

$id = (string)($_GET['id'] ?? '');
$f = (string)($_GET['f'] ?? '');
$r = Storage::idValido($id) ? ossi_storage()->obter($id) : null;
$meta = null;
foreach ($r['anexos'] ?? [] as $a) if ($a['arquivo'] === $f) $meta = $a;
$caminho = $meta ? ossi_storage()->caminhoAnexo($id, $f) : null;
if (!$caminho) { http_response_code(404); exit('Arquivo não encontrado.'); }
admin_log('download:' . $f, $id);

$nome = $meta['nome_original'];
$ascii = preg_replace('/[^A-Za-z0-9._() -]/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome) ?: 'arquivo');
header_remove('Content-Security-Policy');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($nome));
header('Content-Length: ' . filesize($caminho));
readfile($caminho);
