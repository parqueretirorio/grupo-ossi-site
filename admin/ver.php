<?php
declare(strict_types=1);
require __DIR__ . '/_inc.php';
admin_exigir_login();

$id = (string)($_GET['id'] ?? '');
$st = ossi_storage();
$r = Storage::idValido($id) ? $st->obter($id) : null;
if (!$r) { http_response_code(404); admin_topo('Não encontrada'); echo '<p class="cartao">Solicitação não encontrada. <a href="index.php">Voltar</a></p>'; admin_rodape(); exit; }

$cpfRevelado = null;
$aviso = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    admin_verificar_csrf();
    $acao = (string)($_POST['acao'] ?? '');
    $quem = (string)$_SESSION['admin'];
    if ($acao === 'status' && isset(OSSI_STATUS[$_POST['status'] ?? ''])) {
        $novo = (string)$_POST['status'];
        $r = $st->atualizar($id, function ($x) use ($novo, $quem) { $x['status'] = $novo; $x['historico'][] = ['em' => date('c'), 'acao' => 'status: ' . $novo, 'por' => $quem]; return $x; });
        admin_log('status:' . $novo, $id);
        $aviso = 'Status atualizado.';
    } elseif ($acao === 'nota') {
        $nota = Validator::texto($_POST['nota'] ?? '', 2000, true);
        if ($nota !== '') {
            $r = $st->atualizar($id, function ($x) use ($nota, $quem) { $x['notas'][] = ['em' => date('c'), 'por' => $quem, 'texto' => $nota]; return $x; });
            admin_log('nota', $id);
            $aviso = 'Anotação registrada.';
        }
    } elseif ($acao === 'revelar_cpf') {
        try { $cpfRevelado = Crypto::decifrar($r['solicitante']['cpf_cifrado']); } catch (Throwable $e) { $aviso = 'Não foi possível decifrar o CPF: ' . $e->getMessage(); }
        $r = $st->atualizar($id, function ($x) use ($quem) { $x['historico'][] = ['em' => date('c'), 'acao' => 'CPF visualizado', 'por' => $quem]; return $x; });
        admin_log('revelar_cpf', $id);
    } elseif ($acao === 'excluir' && ($_POST['confirmar'] ?? '') === $id) {
        $st->excluir($id);
        admin_log('excluir', $id);
        header('Location: index.php');
        exit;
    } elseif ($acao === 'excluir') {
        $aviso = 'Para excluir, digite o número exato da solicitação no campo de confirmação.';
    }
}

$schema = new Schema();
$m = Report::montar($r, $schema);
admin_topo($id);

function bloco(string $titulo, array $itens): void
{
    echo '<section class="cartao"><h2>' . h($titulo) . '</h2>';
    if (!$itens) { echo '<p class="vazio">Não informado.</p></section>'; return; }
    echo '<dl>';
    foreach ($itens as $it) echo '<dt>' . h($it['rotulo']) . '</dt><dd>' . nl2br(h($it['valor'])) . '</dd>';
    echo '</dl></section>';
}

echo '<p class="voltar"><a href="index.php">← Todas as solicitações</a></p>';
echo '<h1>Solicitação ' . h($id) . '</h1>';
if ($aviso) echo '<p class="ok">' . h($aviso) . '</p>';
echo '<p class="alerta">Síntese automática das respostas do cliente. <strong>Não representa avaliação de viabilidade técnica, escopo aprovado ou compromisso comercial.</strong></p>';

echo '<div class="acoes-topo nao-imprimir">'
    . '<form method="post" class="inline">' . admin_csrf_campo() . '<input type="hidden" name="acao" value="status"><label>Status <select name="status">';
foreach (OSSI_STATUS as $k => $v) echo '<option value="' . h($k) . '"' . (($r['status'] ?? '') === $k ? ' selected' : '') . '>' . h($v) . '</option>';
echo '</select></label> <button class="btn" type="submit">Salvar</button></form>'
    . '<a class="btn btn-sec" href="exportar.php?id=' . h($id) . '&amp;formato=txt">Baixar síntese (.txt)</a>'
    . '<a class="btn btn-sec" href="exportar.php?id=' . h($id) . '&amp;formato=json">Exportar dados (.json)</a>'
    . '<button class="btn btn-sec" type="button" data-imprimir>Imprimir / PDF</button></div>';

// Identificação
$sol = $r['solicitante'];
echo '<section class="cartao destaque"><h2>Identificação do solicitante</h2><dl>'
    . '<dt>Nome</dt><dd>' . h($sol['nome']) . '</dd>'
    . '<dt>CPF</dt><dd>' . ($cpfRevelado !== null ? '<strong>' . h(preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $cpfRevelado)) . '</strong> <small>(visualização registrada)</small>'
        : h($sol['cpf_mascarado']) . ' <form method="post" class="inline nao-imprimir">' . admin_csrf_campo() . '<input type="hidden" name="acao" value="revelar_cpf"><button class="btn-link" type="submit">Mostrar CPF completo</button></form>') . '</dd>'
    . '<dt>Celular / WhatsApp</dt><dd>' . h($sol['celular']) . '</dd>'
    . '<dt>E-mail</dt><dd><a href="mailto:' . h($sol['email']) . '">' . h($sol['email']) . '</a></dd>'
    . '<dt>Recebida em</dt><dd>' . h(date('d/m/Y H:i', strtotime($r['criado_em']))) . '</dd>'
    . '<dt>Status</dt><dd>' . h(OSSI_STATUS[$r['status'] ?? 'novo'] ?? '') . '</dd>'
    . '<dt>Respostas</dt><dd>' . (int)$m['contagem']['respondidas'] . ' respondidas · ' . (int)$m['contagem']['nao_preenchidas'] . ' em branco</dd>'
    . '</dl></section>';

echo '<div class="duas-colunas">';
echo '<section class="cartao atencao"><h2>Pontos que exigem esclarecimento</h2>';
echo $m['esclarecer'] ? '<ul><li>' . implode('</li><li>', array_map('h', $m['esclarecer'])) . '</li></ul>' : '<p class="vazio">Nenhum identificado automaticamente.</p>';
echo '</section><section class="cartao tecnico"><h2>Pontos que precisam de avaliação técnica</h2>';
echo $m['avaliacao'] ? '<ul><li>' . implode('</li><li>', array_map('h', $m['avaliacao'])) . '</li></ul>' : '<p class="vazio">Nenhum identificado automaticamente.</p>';
echo '</section></div>';

foreach ($m['secoes'] as $chave => $sec) {
    if ($chave === 'arquivos') continue;
    bloco($sec['titulo'], $sec['itens']);
}

// Arquivos e referências
echo '<section class="cartao"><h2>Arquivos e referências</h2>';
if (!empty($r['anexos'])) {
    echo '<ul class="anexos">';
    foreach ($r['anexos'] as $a) {
        echo '<li><a href="arquivo.php?id=' . h($id) . '&amp;f=' . h($a['arquivo']) . '">' . h($a['nome_original']) . '</a> <small>(' . h(strtoupper($a['extensao'])) . ', ' . h(number_format(max(1, (int)round($a['tamanho'] / 1024)), 0, ',', '.')) . ' KB)</small></li>';
    }
    echo '</ul><p class="vazio">Os arquivos são baixados (não abertos no navegador). Mantenha o antivírus atualizado.</p>';
} else echo '<p class="vazio">Nenhum arquivo anexado.</p>';
if ($m['secoes']['arquivos']['itens']) {
    echo '<dl>';
    foreach ($m['secoes']['arquivos']['itens'] as $it) echo '<dt>' . h($it['rotulo']) . '</dt><dd>' . nl2br(h($it['valor'])) . '</dd>';
    echo '</dl>';
}
echo '</section>';

// Não preenchidas
echo '<section class="cartao"><h2>Informações não preenchidas</h2>';
if (!$m['nao_preenchidas']) echo '<p class="vazio">Todas as perguntas exibidas foram respondidas.</p>';
foreach ($m['nao_preenchidas'] as $et => $qs) {
    echo '<h3>' . h($et) . '</h3><ul class="compacta"><li>' . implode('</li><li>', array_map('h', $qs)) . '</li></ul>';
}
echo '</section>';

// Anotações internas
echo '<section class="cartao nao-imprimir"><h2>Anotações internas</h2>';
foreach ($r['notas'] ?? [] as $n) echo '<p class="nota"><small>' . h(date('d/m/Y H:i', strtotime($n['em']))) . ' — ' . h($n['por']) . '</small><br>' . nl2br(h($n['texto'])) . '</p>';
echo '<form method="post">' . admin_csrf_campo() . '<input type="hidden" name="acao" value="nota"><label>Nova anotação<textarea name="nota" rows="3" maxlength="2000"></textarea></label><button class="btn" type="submit">Registrar</button></form></section>';

// Histórico
echo '<section class="cartao"><h2>Histórico</h2><ul class="compacta">';
foreach ($r['historico'] ?? [] as $hst) echo '<li>' . h(date('d/m/Y H:i', strtotime($hst['em']))) . ' — ' . h($hst['acao']) . ' (' . h($hst['por']) . ')</li>';
echo '</ul><p class="vazio">Consentimento registrado em ' . h(date('d/m/Y H:i', strtotime($r['meta']['consentimento']['em'] ?? $r['criado_em']))) . ' — política versão ' . h($r['meta']['consentimento']['versao_politica'] ?? '') . '.</p></section>';

// Exclusão (LGPD)
echo '<section class="cartao perigo nao-imprimir"><h2>Excluir solicitação</h2><p>Use para atender a um pedido de eliminação de dados (LGPD) ou descartar solicitações após o prazo de retenção. A exclusão apaga respostas e anexos definitivamente.</p>'
    . '<form method="post" data-confirmar="Excluir definitivamente esta solicitação e seus anexos?">' . admin_csrf_campo() . '<input type="hidden" name="acao" value="excluir">'
    . '<label>Digite <strong>' . h($id) . '</strong> para confirmar<input name="confirmar" autocomplete="off"></label><button class="btn btn-perigo" type="submit">Excluir definitivamente</button></form></section>';

admin_rodape();
