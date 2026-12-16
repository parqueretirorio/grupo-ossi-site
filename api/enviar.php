<?php
/**
 * GRUPO OSSI — Recebimento do briefing
 * POST multipart/form-data: token, website (armadilha), consentimento, payload (JSON), anexos[]
 * Resposta JSON: { ok: true, id: "OSSI-AAAAMMDD-XXXXXX" } ou { ok: false, mensagem, erros? }
 */
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
ossi_headers_seguranca();

function falhar(string $msg, int $codigo = 400, array $erros = []): void
{
    $r = ['ok' => false, 'mensagem' => $msg];
    if ($erros) $r['erros'] = $erros;
    ossi_json($r, $codigo);
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') falhar('Método não permitido.', 405);
    if (ossi_cfg('exigir_https', true) && !ossi_https()) falhar('Envio recusado: a conexão precisa ser segura (HTTPS).', 403);
    if (!ossi_mesma_origem()) falhar('Origem não permitida.', 403);

    // Requisição maior que o permitido pelo PHP chega sem dados
    $limitePost = ini_get('post_max_size');
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        falhar('O envio ultrapassou o tamanho máximo aceito pelo servidor (' . $limitePost . '). Remova ou reduza alguns arquivos e tente novamente.', 413);
    }

    $ipHash = ossi_ip_hash();
    $lim = ossi_cfg('limites', []);
    if (RateLimit::excedido('envio', $ipHash, (int)($lim['envios_por_hora_por_ip'] ?? 5), 3600)) {
        falhar('Recebemos muitos envios a partir desta conexão. Aguarde alguns minutos e tente novamente.', 429);
    }

    // Token de uso único (CSRF) + tempo mínimo de preenchimento
    ossi_sessao('ossi_form');
    $token = (string)($_POST['token'] ?? '');
    $emitido = $_SESSION['tokens'][$token] ?? null;
    if ($token === '' || $emitido === null) falhar('Sessão expirada. Recarregue a página e tente enviar novamente. Suas respostas continuam salvas.', 419);
    unset($_SESSION['tokens'][$token]);

    // Armadilha para robôs: o campo invisível deve vir vazio
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        ossi_storage()->log('seguranca.log', "honeypot ip={$ipHash}");
        falhar('Não foi possível processar o envio.', 400);
    }
    if (($_POST['consentimento'] ?? '') !== '1') falhar('É necessário confirmar a leitura da Política de Privacidade.', 422);

    $payloadBruto = (string)($_POST['payload'] ?? '');
    if (strlen($payloadBruto) > (int)($lim['payload_max_kb'] ?? 512) * 1024) falhar('Conteúdo grande demais.', 413);
    $payload = json_decode($payloadBruto, true);
    if (!is_array($payload) || !is_array($payload['respostas'] ?? null)) falhar('Dados do formulário inválidos.', 400);
    $bruto = $payload['respostas'];

    // Identificação (obrigatória)
    $erros = [];
    $nome = Validator::texto($bruto['nome'] ?? '', 120);
    $cpf = Validator::digitos((string)($bruto['cpf'] ?? ''));
    $cel = (string)($bruto['celular'] ?? '');
    $email = strtolower(Validator::texto($bruto['email'] ?? '', 160));
    if (!Validator::nome($nome)) $erros['nome'] = 'Informe nome e sobrenome, sem números ou símbolos.';
    if (!Validator::cpf($cpf)) $erros['cpf'] = 'CPF inválido. Confira os números digitados.';
    if (!Validator::telefone($cel)) $erros['celular'] = 'Celular inválido. Informe DDD + número.';
    if (!Validator::email($email)) $erros['email'] = 'E-mail inválido.';
    if ($erros) falhar('Confira os dados de identificação.', 422, $erros);

    $schema = new Schema();
    $respostas = $schema->higienizar($bruto);

    // Anexos
    [$aprovados, $errosArq] = Uploads::validar(Uploads::normalizar($_FILES['anexos'] ?? null), $schema->uploads());
    if ($errosArq) falhar('Alguns arquivos não puderam ser aceitos: ' . implode(' ', $errosArq), 422, ['anexos' => implode(' ', $errosArq)]);

    // Gravação
    $st = ossi_storage();
    $id = $st->novoId();
    $st->criarPasta($id);
    $anexos = Uploads::gravar($aprovados, $st->pastaAnexos($id));
    $registro = [
        'id' => $id,
        'criado_em' => date('c'),
        'versao_schema' => $schema->versao(),
        'status' => 'novo',
        'solicitante' => [
            'nome' => $nome,
            'cpf_cifrado' => Crypto::cifrar($cpf),
            'cpf_mascarado' => Crypto::mascararCpf($cpf),
            'celular' => Validator::formatarTelefone($cel),
            'email' => $email,
        ],
        'respostas' => $respostas,
        'anexos' => $anexos,
        'meta' => [
            'ip_hash' => $ipHash,
            'navegador' => mb_substr(Validator::texto($_SERVER['HTTP_USER_AGENT'] ?? '', 300), 0, 300),
            'consentimento' => ['em' => date('c'), 'versao_politica' => (string)ossi_cfg('versao_politica', '1.0')],
        ],
        'historico' => [['em' => date('c'), 'acao' => 'recebida', 'por' => 'site']],
    ];
    $st->salvar($registro);
    RateLimit::registrar('envio', $ipHash, 3600);
    $st->log('recebimentos.log', "{$id} ip={$ipHash} anexos=" . count($anexos));

    // Avisos por e-mail (sem CPF e sem conteúdo do briefing)
    if (ossi_cfg('notificacao.ativa', false)) {
        $base = rtrim((string)ossi_cfg('url_base', ''), '/');
        $tipos = array_map(function ($v) use ($schema) { return $schema->rotuloOpcao('tipos', $v); }, $respostas['tipos'] ?? []);
        $txt = "Nova solicitação de orçamento recebida pelo site.\n\n"
            . "Solicitação: {$id}\n"
            . 'Recebida em: ' . date('d/m/Y H:i') . "\n"
            . "Solicitante: {$nome}\n"
            . 'Projeto: ' . ($respostas['projeto_nome'] ?? '(sem nome)') . "\n"
            . 'Tipo de solução: ' . ($tipos ? implode(', ', $tipos) : '(não informado)') . "\n"
            . 'Anexos: ' . count($anexos) . "\n\n"
            . 'Acesse o painel para ver os detalhes: ' . ($base !== '' ? $base . '/admin/ver.php?id=' . $id : '/admin/') . "\n";
        if (!Mailer::enviar((string)ossi_cfg('notificacao.para', ''), "[Briefing] {$id} — " . ($respostas['projeto_nome'] ?? $nome), $txt)) {
            $st->log('erros.log', "aviso por e-mail não enviado para {$id} (verifique a configuração de e-mail)");
        }
    }
    if (ossi_cfg('recibo_cliente', false)) {
        Mailer::enviar($email, "Recebemos seu projeto — solicitação {$id}",
            "Olá!\n\nObrigado por apresentar seu projeto ao Grupo OSSI.\n\nRecebemos suas informações. Nossa equipe irá analisar sua solicitação e entrará em contato para dar continuidade ao entendimento do projeto e à elaboração de uma proposta.\n\nNúmero da solicitação: {$id}\n\nGrupo OSSI — Soluções Digitais\n");
    }

    ossi_json(['ok' => true, 'id' => $id]);
} catch (Throwable $e) {
    try { ossi_storage()->log('erros.log', 'enviar: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()); } catch (Throwable $e2) { error_log($e2->getMessage()); }
    error_log('OSSI enviar: ' . $e->getMessage());
    falhar('Ocorreu um erro ao gravar sua solicitação. Tente novamente em instantes. Se o problema continuar, fale com nossa equipe.', 500);
}
