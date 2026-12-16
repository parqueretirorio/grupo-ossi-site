<?php
declare(strict_types=1);
require __DIR__ . '/_inc.php';

$erro = '';
if (!admin_logado() && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    admin_verificar_csrf();
    $ip = ossi_ip_hash();
    $max = (int)ossi_cfg('limites.login_tentativas', 5);
    if (RateLimit::excedido('login', $ip, $max, 900)) {
        $erro = 'Muitas tentativas. Aguarde 15 minutos e tente novamente.';
    } else {
        $u = (string)($_POST['usuario'] ?? '');
        $s = (string)($_POST['senha'] ?? '');
        $cfgU = (string)ossi_cfg('admin.usuario', '');
        $cfgH = (string)ossi_cfg('admin.senha_hash', '');
        if ($cfgU !== '' && $cfgH !== '' && hash_equals($cfgU, $u) && password_verify($s, $cfgH)) {
            session_regenerate_id(true);
            $_SESSION['admin'] = $cfgU;
            $_SESSION['ultimo'] = time();
            RateLimit::limpar('login', $ip);
            admin_log('login');
            header('Location: index.php');
            exit;
        }
        RateLimit::registrar('login', $ip, 900);
        ossi_storage()->log('acessos-admin.log', 'login_falhou ip=' . $ip);
        $erro = 'Usuário ou senha incorretos.';
    }
}

if (!admin_logado()) {
    admin_topo('Entrar');
    echo '<section class="cartao estreito"><h1>Entrar no painel</h1>';
    if ($erro) echo '<p class="alerta">' . h($erro) . '</p>';
    if (ossi_cfg('admin.usuario', '') === '') echo '<p class="alerta">O acesso administrativo ainda não foi configurado em api/config.php.</p>';
    echo '<form method="post" autocomplete="on">' . admin_csrf_campo()
        . '<label>Usuário<input name="usuario" required autocomplete="username"></label>'
        . '<label>Senha<input name="senha" type="password" required autocomplete="current-password"></label>'
        . '<button type="submit" class="btn">Entrar</button></form></section>';
    admin_rodape();
    exit;
}

// Lista de solicitações
$busca = mb_strtolower(trim((string)($_GET['q'] ?? '')));
$filtroStatus = (string)($_GET['status'] ?? '');
$schema = new Schema();
$itens = array_filter(ossi_storage()->listar(), function ($r) use ($busca, $filtroStatus) {
    if ($filtroStatus !== '' && ($r['status'] ?? '') !== $filtroStatus) return false;
    if ($busca === '') return true;
    $alvo = mb_strtolower($r['id'] . ' ' . $r['solicitante']['nome'] . ' ' . $r['solicitante']['email'] . ' ' . ($r['respostas']['projeto_nome'] ?? ''));
    return mb_strpos($alvo, $busca) !== false;
});
admin_topo('Solicitações');
echo '<h1>Solicitações de orçamento</h1>';
echo '<form method="get" class="filtros"><input name="q" placeholder="Buscar por nome, e-mail, projeto ou número" value="' . h($busca) . '">'
    . '<select name="status"><option value="">Todos os status</option>';
foreach (OSSI_STATUS as $k => $v) echo '<option value="' . h($k) . '"' . ($filtroStatus === $k ? ' selected' : '') . '>' . h($v) . '</option>';
echo '</select><button type="submit" class="btn">Filtrar</button></form>';
if (!$itens) {
    echo '<p class="cartao">Nenhuma solicitação encontrada.</p>';
} else {
    echo '<div class="tabela-rolagem"><table><thead><tr><th>Número</th><th>Recebida em</th><th>Solicitante</th><th>Projeto</th><th>Tipo</th><th>Anexos</th><th>Status</th></tr></thead><tbody>';
    foreach ($itens as $r) {
        $tipos = array_map(function ($v) use ($schema) { return $schema->rotuloOpcao('tipos', $v); }, $r['respostas']['tipos'] ?? []);
        echo '<tr><td><a href="ver.php?id=' . h($r['id']) . '">' . h($r['id']) . '</a></td>'
            . '<td>' . h(date('d/m/Y H:i', strtotime($r['criado_em']))) . '</td>'
            . '<td>' . h($r['solicitante']['nome']) . '</td>'
            . '<td>' . h($r['respostas']['projeto_nome'] ?? '—') . '</td>'
            . '<td>' . h($tipos ? implode(', ', $tipos) : '—') . '</td>'
            . '<td>' . count($r['anexos'] ?? []) . '</td>'
            . '<td><span class="status status-' . h($r['status'] ?? 'novo') . '">' . h(OSSI_STATUS[$r['status'] ?? 'novo'] ?? $r['status']) . '</span></td></tr>';
    }
    echo '</tbody></table></div>';
}
admin_rodape();
