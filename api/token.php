<?php
/** Entrega um token de uso único que precisa acompanhar o envio do briefing (proteção CSRF). */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
ossi_headers_seguranca();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') ossi_json(['ok' => false, 'mensagem' => 'Método não permitido.'], 405);
if (!ossi_mesma_origem()) ossi_json(['ok' => false, 'mensagem' => 'Origem não permitida.'], 403);

ossi_sessao('ossi_form');
$tokens = $_SESSION['tokens'] ?? [];
// mantém no máximo 10 tokens válidos por 2 horas
$tokens = array_filter($tokens, function ($t) { return $t > time() - 7200; });
if (count($tokens) >= 10) $tokens = array_slice($tokens, -9, null, true);
$token = bin2hex(random_bytes(32));
$tokens[$token] = time();
$_SESSION['tokens'] = $tokens;
ossi_json(['ok' => true, 'token' => $token]);
