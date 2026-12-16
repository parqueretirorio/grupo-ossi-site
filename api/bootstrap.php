<?php
/**
 * GRUPO OSSI — Inicialização comum do backend
 */
declare(strict_types=1);

if (PHP_VERSION_ID < 70400) {
    http_response_code(500);
    exit('O Grupo OSSI exige PHP 7.4 ou superior.');
}

define('OSSI_ROOT', dirname(__DIR__));
define('OSSI_API', __DIR__);

$cfgFile = __DIR__ . '/config.php';
if (!is_file($cfgFile)) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'mensagem' => 'O sistema de recebimento ainda não foi configurado. Execute o instalador (instalar.php).'], JSON_UNESCAPED_UNICODE);
    exit;
}
$GLOBALS['OSSI_CONFIG'] = require $cfgFile;
date_default_timezone_set(ossi_cfg('fuso', 'America/Sao_Paulo'));

require_once __DIR__ . '/lib/Validator.php';
require_once __DIR__ . '/lib/Crypto.php';
require_once __DIR__ . '/lib/Schema.php';
require_once __DIR__ . '/lib/Storage.php';
require_once __DIR__ . '/lib/RateLimit.php';
require_once __DIR__ . '/lib/Uploads.php';
require_once __DIR__ . '/lib/Mailer.php';
require_once __DIR__ . '/lib/Report.php';

/** Lê uma configuração com notação de ponto: ossi_cfg('notificacao.para') */
function ossi_cfg(string $chave, $padrao = null)
{
    $v = $GLOBALS['OSSI_CONFIG'];
    foreach (explode('.', $chave) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $padrao;
        $v = $v[$k];
    }
    return $v;
}

function ossi_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') return true;
    if (($_SERVER['SERVER_PORT'] ?? '') == 443) return true;
    if (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') return true;
    if (strtolower($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '') === 'on') return true;
    return false;
}

function ossi_headers_seguranca(bool $json = true): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store, max-age=0');
    if ($json) header('Content-Type: application/json; charset=utf-8');
    if (ossi_https()) header('Strict-Transport-Security: max-age=31536000');
}

function ossi_json(array $dados, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ossi_sessao(string $nome): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name($nome);
    $params = [
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => ossi_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ];
    session_set_cookie_params($params);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

/** IP do visitante transformado em código não reversível (minimização de dados) */
function ossi_ip_hash(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return substr(hash_hmac('sha256', $ip, (string)ossi_cfg('chave_criptografia', 'ossi')), 0, 32);
}

/** Verifica se a requisição veio do próprio site */
function ossi_mesma_origem(): bool
{
    $sfs = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($sfs !== '' && !in_array($sfs, ['same-origin', 'none'], true)) return false;
    $origem = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origem === '' || $origem === 'null') return $origem === '';
    $hostOrigem = strtolower((string)parse_url($origem, PHP_URL_HOST));
    $hostAtual  = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    $hostBase   = strtolower((string)parse_url((string)ossi_cfg('url_base', ''), PHP_URL_HOST));
    return $hostOrigem !== '' && ($hostOrigem === $hostAtual || ($hostBase !== '' && $hostOrigem === $hostBase));
}

function ossi_storage(): Storage
{
    static $s = null;
    if ($s === null) $s = new Storage((string)ossi_cfg('storage_dir', OSSI_ROOT . '/storage'));
    return $s;
}

function h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
