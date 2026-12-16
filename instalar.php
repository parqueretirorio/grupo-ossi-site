<?php
/**
 * GRUPO OSSI — Instalador
 * Use UMA vez, logo após enviar os arquivos ao servidor:
 *   https://SEU-DOMINIO/instalar.php
 * Ele verifica o servidor, gera a chave de criptografia e a senha do painel
 * e cria o arquivo api/config.php. Depois de concluir, APAGUE este arquivo.
 * Se api/config.php já existir, o instalador fica bloqueado.
 */
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'");

$cfgArq = __DIR__ . '/api/config.php';
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function pagina(string $corpo): void
{
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Instalação — Grupo OSSI</title><link rel="stylesheet" href="admin/admin.css"></head><body><header class="topo"><div class="caixa"><span class="marca">Instalação — Grupo OSSI</span></div></header><main class="caixa">' . $corpo . '</main></body></html>';
    exit;
}

if (is_file($cfgArq)) {
    http_response_code(403);
    pagina('<section class="cartao estreito"><h1>Instalação já concluída</h1><p>O arquivo <code>api/config.php</code> já existe. Por segurança, <strong>apague o arquivo instalar.php</strong> do servidor.</p><p><a href="admin/">Ir para o painel</a></p></section>');
}

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$storagePadrao = __DIR__ . '/storage';
$checks = [
    ['PHP 7.4 ou superior (atual: ' . PHP_VERSION . ')', PHP_VERSION_ID >= 70400, true],
    ['Extensão fileinfo (conferência de arquivos)', class_exists('finfo'), true],
    ['Extensão mbstring', function_exists('mb_substr'), true],
    ['Criptografia (sodium ou openssl)', function_exists('sodium_crypto_secretbox') || function_exists('openssl_encrypt'), true],
    ['Extensão zip (conferência de DOCX/XLSX/PPTX)', class_exists('ZipArchive'), false],
    ['Pasta api/ com permissão de escrita (para criar o config.php)', is_writable(__DIR__ . '/api'), false],
    ['Conexão segura (HTTPS) ativa', $https, false],
    ['Limite de upload do PHP (upload_max_filesize = ' . ini_get('upload_max_filesize') . ', post_max_size = ' . ini_get('post_max_size') . ')', true, false],
];
$okObrig = array_reduce($checks, function ($c, $x) { return $c && (!$x[2] || $x[1]); }, true);

$erros = [];
$v = ['usuario' => '', 'email' => '', 'remetente' => '', 'url' => ($https ? 'https://' : 'http://') . preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST'] ?? '') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/'), 'storage' => $storagePadrao];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $okObrig) {
    foreach ($v as $k => $_) $v[$k] = trim((string)($_POST[$k] ?? ''));
    $senha = (string)($_POST['senha'] ?? '');
    if (!preg_match('/^[A-Za-z0-9._@-]{3,40}$/', $v['usuario'])) $erros[] = 'Usuário: use de 3 a 40 letras, números ou . _ @ -';
    if (strlen($senha) < 12) $erros[] = 'A senha precisa ter pelo menos 12 caracteres.';
    if ($senha !== (string)($_POST['senha2'] ?? '')) $erros[] = 'As senhas não conferem.';
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $erros[] = 'E-mail de notificação inválido.';
    if ($v['remetente'] !== '' && !filter_var($v['remetente'], FILTER_VALIDATE_EMAIL)) $erros[] = 'E-mail remetente inválido.';
    if (!filter_var($v['url'], FILTER_VALIDATE_URL)) $erros[] = 'Endereço do site inválido.';
    if ($v['storage'] === '') $v['storage'] = $storagePadrao;
    if (!is_dir($v['storage']) && !@mkdir($v['storage'], 0750, true)) $erros[] = 'Não foi possível criar a pasta de dados: ' . $v['storage'];
    elseif (!is_writable($v['storage'])) $erros[] = 'A pasta de dados não tem permissão de escrita: ' . $v['storage'];

    if (!$erros) {
        $modelo = require __DIR__ . '/api/config.sample.php';
        $modelo['url_base'] = rtrim($v['url'], '/');
        $modelo['exigir_https'] = $https;
        $modelo['storage_dir'] = $v['storage'];
        $modelo['chave_criptografia'] = base64_encode(random_bytes(32));
        $modelo['admin']['usuario'] = $v['usuario'];
        $modelo['admin']['senha_hash'] = password_hash($senha, PASSWORD_DEFAULT);
        $modelo['notificacao']['ativa'] = $v['email'] !== '' && $v['remetente'] !== '';
        $modelo['notificacao']['para'] = $v['email'];
        $modelo['notificacao']['remetente'] = $v['remetente'];
        $conteudo = "<?php\n/** GRUPO OSSI — configuração gerada pelo instalador em " . date('d/m/Y H:i') . ".\n * Veja os comentários em api/config.sample.php. NÃO compartilhe este arquivo. */\nreturn " . var_export($modelo, true) . ";\n";
        $gravou = @file_put_contents($cfgArq, $conteudo, LOCK_EX) !== false;
        if ($gravou) {
            @chmod($cfgArq, 0640);
            $aviso = $https ? '' : '<p class="alerta">Atenção: o site está sem HTTPS. A configuração foi criada com <code>exigir_https = false</code> para permitir testes. Ative o certificado SSL na hospedagem e depois altere para <code>true</code> em api/config.php.</p>';
            pagina('<section class="cartao"><h1>Instalação concluída</h1>' . $aviso . '<ol><li><strong>Apague agora o arquivo instalar.php do servidor.</strong></li><li>Guarde a senha do painel em local seguro.</li><li>Faça uma cópia de segurança do arquivo <code>api/config.php</code>: sem a chave que está nele, os CPFs gravados não podem ser lidos.</li><li>Preencha os dados da empresa em <code>assets/js/site-config.js</code>.</li><li>Faça um envio de teste em <a href="briefing.html">briefing.html</a> e confira no <a href="admin/">painel</a>.</li></ol></section>');
        }
        pagina('<section class="cartao"><h1>Quase lá</h1><p>O servidor não permitiu criar o arquivo automaticamente. Crie o arquivo <code>api/config.php</code> com o conteúdo abaixo (pelo gerenciador de arquivos da hospedagem) e depois <strong>apague o instalar.php</strong>.</p><textarea rows="24" readonly>' . e($conteudo) . '</textarea></section>');
    }
}

$lista = '';
foreach ($checks as [$rot, $ok, $obrig]) $lista .= '<li>' . ($ok ? '✅' : ($obrig ? '❌' : '⚠️')) . ' ' . e($rot) . ($obrig ? '' : ' <small>(recomendado)</small>') . '</li>';
$err = $erros ? '<p class="alerta">' . implode('<br>', array_map('e', $erros)) . '</p>' : '';
$form = $okObrig ? '<form method="post" autocomplete="off">' . $err
    . '<label>Endereço do site<input name="url" value="' . e($v['url']) . '" required></label>'
    . '<label>Usuário do painel<input name="usuario" value="' . e($v['usuario']) . '" required></label>'
    . '<label>Senha do painel (mínimo 12 caracteres)<input name="senha" type="password" required minlength="12" autocomplete="new-password"></label>'
    . '<label>Repita a senha<input name="senha2" type="password" required minlength="12" autocomplete="new-password"></label>'
    . '<label>E-mail que recebe os avisos de novas solicitações <small>(opcional)</small><input name="email" type="email" value="' . e($v['email']) . '"></label>'
    . '<label>E-mail remetente do próprio domínio, ex.: nao-responda@seudominio.com.br <small>(opcional)</small><input name="remetente" type="email" value="' . e($v['remetente']) . '"></label>'
    . '<label>Pasta onde os dados serão guardados <small>(recomendado: fora da pasta pública, ex.: /home/usuario/ossi-dados)</small><input name="storage" value="' . e($v['storage']) . '"></label>'
    . '<button class="btn" type="submit">Instalar</button></form>'
    : '<p class="alerta">Corrija os itens marcados com ❌ antes de continuar (peça ajuda ao suporte da hospedagem).</p>';
pagina('<section class="cartao"><h1>Instalação do recebimento de briefings</h1><h2>Verificação do servidor</h2><ul>' . $lista . '</ul></section><section class="cartao"><h2>Configuração</h2>' . $form . '</section>');
