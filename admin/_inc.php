<?php
/** GRUPO OSSI — funções comuns do painel administrativo */
declare(strict_types=1);
require dirname(__DIR__) . '/api/bootstrap.php';

ossi_headers_seguranca(false);
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
header('X-Robots-Tag: noindex, nofollow');

if (ossi_cfg('exigir_https', true) && !ossi_https()) {
    http_response_code(403);
    exit('O painel só pode ser acessado por conexão segura (HTTPS).');
}
ossi_sessao('ossi_admin');

const OSSI_STATUS = [
    'novo' => 'Novo',
    'em_analise' => 'Em análise',
    'aguardando_cliente' => 'Aguardando cliente',
    'proposta_enviada' => 'Proposta enviada',
    'contratado' => 'Contratado',
    'arquivado' => 'Arquivado / não seguiu',
];

function admin_logado(): bool
{
    if (empty($_SESSION['admin'])) return false;
    $limite = (int)ossi_cfg('admin.sessao_minutos', 30) * 60;
    if (time() - (int)($_SESSION['ultimo'] ?? 0) > $limite) { admin_sair(); return false; }
    $_SESSION['ultimo'] = time();
    return true;
}

function admin_exigir_login(): void
{
    if (!admin_logado()) { header('Location: index.php'); exit; }
}

function admin_sair(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
    }
    session_destroy();
}

function admin_csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function admin_csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . h(admin_csrf()) . '">';
}

function admin_verificar_csrf(): void
{
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? '')) || !ossi_mesma_origem()) {
        http_response_code(400);
        exit('Requisição inválida. Volte e tente novamente.');
    }
}

function admin_log(string $acao, string $id = ''): void
{
    ossi_storage()->log('acessos-admin.log', sprintf('usuario=%s acao=%s id=%s ip=%s', $_SESSION['admin'] ?? '-', $acao, $id, ossi_ip_hash()));
}

function admin_topo(string $titulo): void
{
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . h($titulo) . ' — Painel Grupo OSSI</title>'
        . '<link rel="icon" href="../assets/img/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="admin.css"></head><body>'
        . '<header class="topo"><div class="caixa"><a class="marca" href="index.php"><img src="../assets/img/logo.svg" alt="" width="32" height="32"> Painel Grupo OSSI</a>';
    if (!empty($_SESSION['admin'])) {
        echo '<form method="post" action="sair.php" class="sair">' . admin_csrf_campo() . '<span>' . h($_SESSION['admin']) . '</span> <button type="submit">Sair</button></form>';
    }
    echo '</div></header><main class="caixa">';
}

function admin_rodape(): void
{
    echo '</main><script src="admin.js"></script></body></html>';
}
