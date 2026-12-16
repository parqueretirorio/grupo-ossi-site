<?php
/**
 * Síntese para análise do Grupo OSSI.
 * Organiza as respostas por tema, aponta lacunas, pontos que exigem esclarecimento
 * e pontos que precisam de avaliação técnica. NÃO avalia viabilidade nem aprova escopo.
 */
final class Report
{
    private const SECOES = [
        'objetivo' => ['Objetivo do projeto', ['projeto_nome', 'projeto_para', 'ramo', 'objetivo', 'motivacao', 'situacao', 'referencia_existe', 'resultado_ideal']],
        'problema' => ['Problema a resolver', ['problema', 'como_hoje', 'processo_manual']],
        'solucao' => ['Tipo de solução desejada', ['tipos', 'tipos_explicacao', 'solucao_sugestao', 'app_ou_responsivo',
            'loja_qtd_produtos', 'loja_tipo_produto', 'loja_pagamentos', 'loja_entrega', 'loja_marketplaces',
            'app_plataformas', 'app_publicacao', 'app_recursos', 'erp_setores', 'erp_sistema_atual', 'erp_nota_fiscal',
            'agenda_o_que', 'agenda_quem', 'agenda_lembretes', 'conteudo_frequencia', 'conteudo_quem']],
        'funcionalidades' => ['Funcionalidades solicitadas', ['permitir', 'atividades', 'funcionalidades', 'funcionalidades_outras', 'funcionalidades_prioridade']],
        'publico' => ['Público e usuários', ['quem_utiliza', 'publico', 'perfis_usuarios', 'qtd_usuarios']],
        'acesso' => ['Requisitos de acesso e dispositivos', ['login', 'tipos_usuario', 'visao_diferente', 'administrador', 'permissoes', 'acesso_celular', 'acesso_tipo',
            'disp_computador', 'disp_celular', 'disp_tablet', 'offline', 'multiplas_unidades']],
        'integracoes' => ['Dados, integrações, automações e IA', ['armazenar', 'quais_dados', 'planilhas_existentes', 'importar', 'integrar', 'sistemas_integrar', 'backup', 'seguranca',
            'tarefas_repetitivas', 'mensagens_auto', 'documentos_auto', 'usar_ia', 'assistente_virtual', 'relatorios_auto', 'processo_descricao']],
        'design' => ['Design, estrutura e conteúdo', ['logotipo', 'identidade', 'cores', 'visual_referencia', 'estilo', 'materiais', 'ajuda_identidade',
            'paginas', 'pg_inicial', 'pg_institucional', 'pg_servicos', 'pg_noticias', 'pg_clientes', 'pg_admin', 'formularios', 'documentos_download', 'conteudo_usuarios', 'outras_areas']],
        'infra' => ['Infraestrutura', ['dominio', 'hospedagem', 'servidor', 'sistema_funcionando', 'migracao', 'equipe_tecnica']],
        'prazo' => ['Prazo e investimento', ['data_desejada', 'data_limite', 'previsao_investimento', 'faixa_investimento', 'forma_desenvolvimento']],
        'arquivos' => ['Arquivos e referências', ['referencia_links', 'links_referencia', 'anexos_descricao']],
        'observacoes' => ['Observações finais', ['observacoes']],
    ];

    public static function montar(array $r, Schema $s): array
    {
        $resp = $r['respostas'] ?? [];
        $usados = ['nome' => 1, 'cpf' => 1, 'celular' => 1, 'email' => 1, 'anexos' => 1];
        $secoes = [];
        foreach (self::SECOES as $chave => [$titulo, $ids]) {
            $itens = [];
            foreach ($ids as $id) {
                $usados[$id] = 1;
                $v = self::valor($s, $id, $resp);
                if ($v !== null) $itens[] = ['rotulo' => $s->pergunta($id)['label'] ?? $id, 'valor' => $v];
            }
            $secoes[$chave] = ['titulo' => $titulo, 'itens' => $itens];
        }
        // Perguntas novas adicionadas ao schema e ainda não mapeadas aqui
        $outras = [];
        foreach ($s->perguntas() as $id => $q) {
            if (isset($usados[$id])) continue;
            $v = self::valor($s, $id, $resp);
            if ($v !== null) $outras[] = ['rotulo' => $q['label'], 'valor' => $v];
        }
        if ($outras) $secoes['outras'] = ['titulo' => 'Outras respostas', 'itens' => $outras];

        // Não preenchidas (somente perguntas que foram exibidas ao cliente)
        $naoPreenchidas = [];
        foreach ($s->etapas() as $etapa) {
            if (!$s->etapaVisivel($etapa, $resp)) continue;
            foreach ($etapa['questions'] as $q) {
                if (in_array($q['id'], ['nome', 'cpf', 'celular', 'email'], true) || !$s->visivel($q['id'], $resp)) continue;
                if ($q['type'] === 'files') { if (empty($r['anexos'])) $naoPreenchidas[$etapa['title']][] = $q['label']; continue; }
                if (!isset($resp[$q['id']]) && !isset($resp[$q['id'] . '__detalhe'])) $naoPreenchidas[$etapa['title']][] = $q['label'];
            }
        }

        return [
            'secoes' => $secoes,
            'nao_preenchidas' => $naoPreenchidas,
            'esclarecer' => self::esclarecer($s, $resp, $r),
            'avaliacao' => self::avaliacao($s, $resp, $r),
            'contagem' => ['respondidas' => count(array_filter(array_keys($resp), function ($k) { return strpos($k, '__detalhe') === false; })),
                           'nao_preenchidas' => array_sum(array_map('count', $naoPreenchidas))],
        ];
    }

    /** Valor legível de uma resposta (ou null se vazia) */
    public static function valor(Schema $s, string $id, array $resp): ?string
    {
        $q = $s->pergunta($id);
        if (!$q) return null;
        $v = $resp[$id] ?? null;
        $det = $resp[$id . '__detalhe'] ?? null;
        $txt = '';
        if ($v !== null) {
            switch ($q['type']) {
                case 'choice': $txt = $s->rotuloOpcao($id, (string)$v); break;
                case 'multi': $txt = implode('; ', array_map(function ($x) use ($s, $id) { return $s->rotuloOpcao($id, (string)$x); }, (array)$v)); break;
                case 'links': $txt = implode("\n", (array)$v); break;
                case 'date': $txt = date('d/m/Y', strtotime((string)$v)); break;
                default: $txt = (string)$v;
            }
        }
        if ($det) $txt .= ($txt !== '' ? "\n" : '') . 'Detalhes: ' . $det;
        return $txt === '' ? null : $txt;
    }

    private static function tem(array $resp, string $id, string $valor): bool
    {
        $v = $resp[$id] ?? null;
        return is_array($v) ? in_array($valor, $v, true) : $v === $valor;
    }

    private static function esclarecer(Schema $s, array $resp, array $r): array
    {
        $p = [];
        // Respostas “Não sei”
        $naoSei = [];
        foreach ($resp as $id => $v) {
            if (strpos($id, '__detalhe') !== false) continue;
            if ($v === 'nao_sei' || (is_array($v) && in_array('nao_sei', $v, true))) $naoSei[] = $s->pergunta($id)['label'] ?? $id;
        }
        if ($naoSei) $p[] = 'O cliente respondeu “Não sei” em ' . count($naoSei) . ' pergunta(s): ' . implode(' | ', $naoSei) . '.';
        if (self::tem($resp, 'tipos', 'nao_sei_solucao')) $p[] = 'O cliente ainda não sabe qual tipo de solução é o mais adequado' . (self::tem($resp, 'solucao_sugestao', 'sim') ? ' e pediu uma sugestão da equipe.' : '.');
        if (empty($resp['tipos'])) $p[] = 'Nenhum tipo de solução foi selecionado.';
        if (empty($resp['objetivo']) && empty($resp['problema'])) $p[] = 'Objetivo e problema não foram descritos: confirmar a necessidade principal na primeira conversa.';
        if (self::tem($resp, 'tipos', 'outro') && empty($resp['tipos_explicacao'])) $p[] = 'Foi marcado “Outro” tipo de solução sem explicação.';
        if (self::tem($resp, 'funcionalidades', 'outros') && empty($resp['funcionalidades_outras'])) $p[] = 'Foi marcada a funcionalidade “Outros” sem descrição.';
        if (count($resp['funcionalidades'] ?? []) >= 10 && empty($resp['funcionalidades_prioridade'])) $p[] = 'Muitas funcionalidades marcadas (' . count($resp['funcionalidades']) . ') sem indicação de prioridade: definir o que é essencial para uma primeira versão.';
        if (self::tem($resp, 'integrar', 'sim') && empty($resp['sistemas_integrar'])) $p[] = 'Indicou necessidade de integração, mas não informou com quais sistemas.';
        if (self::tem($resp, 'armazenar', 'sim') && empty($resp['quais_dados'])) $p[] = 'Indicou que haverá armazenamento de dados, sem detalhar quais informações.';
        if (self::tem($resp, 'login', 'nao') && (self::tem($resp, 'permissoes', 'sim') || self::tem($resp, 'visao_diferente', 'sim') || self::tem($resp, 'tipos_usuario', 'sim')))
            $p[] = 'Possível contradição: informou que não haverá login, mas também permissões, tipos de usuário ou visões diferentes por usuário.';
        if (self::tem($resp, 'acesso_tipo', 'publico') && (self::tem($resp, 'pg_clientes', 'sim') || self::tem($resp, 'login', 'sim')))
            $p[] = 'Possível contradição: acesso marcado como público, mas há login ou área de clientes.';
        if (self::tem($resp, 'app_ou_responsivo', 'responsivo') && self::tem($resp, 'tipos', 'app'))
            $p[] = 'Marcou “Aplicativo para celular” como tipo de solução, mas indicou que um site responsivo é suficiente.';
        if (self::tem($resp, 'previsao_investimento', 'sim') && empty($resp['faixa_investimento'])) $p[] = 'Informou que existe previsão de investimento, mas não indicou a faixa.';
        $complexos = array_intersect($resp['tipos'] ?? [], ['erp', 'plataforma', 'app', 'ia', 'integracao', 'portal_servicos']);
        if (in_array($resp['faixa_investimento'] ?? '', ['ate_5k', '5k_15k'], true) && count($complexos) > 0)
            $p[] = 'Verificar compatibilidade entre o escopo pretendido e a faixa de investimento informada; considerar desenvolvimento por etapas.';
        if (!empty($resp['data_desejada'])) {
            $dias = (int)floor((strtotime($resp['data_desejada']) - strtotime(substr($r['criado_em'], 0, 10))) / 86400);
            if ($dias < 0) $p[] = 'A data desejada informada já havia passado no momento do envio.';
            elseif ($dias < 45) $p[] = "Prazo desejado curto ({$dias} dias a partir do envio): confirmar o que é indispensável até essa data.";
        }
        if (self::tem($resp, 'data_limite', 'sim') && empty($resp['data_limite__detalhe'])) $p[] = 'Informou que existe data limite, sem dizer qual.';
        if (in_array($resp['materiais'] ?? '', ['nao', 'parcial'], true)) $p[] = 'Conteúdo (textos/imagens) não está totalmente pronto: definir responsável pela produção.';
        if (!empty($r['anexos']) && empty($resp['anexos_descricao'])) $p[] = 'Há arquivos anexados sem explicação: conferir o que cada um representa.';
        return $p;
    }

    private static function avaliacao(Schema $s, array $resp, array $r): array
    {
        $a = [];
        $f = $resp['funcionalidades'] ?? [];
        $t = $resp['tipos'] ?? [];
        if (self::tem($resp, 'integrar', 'sim') || in_array('integracao', $t, true) || in_array('sistemas_externos', $f, true) || !empty($resp['sistemas_integrar']))
            $a[] = 'Integrações com sistemas externos: verificar disponibilidade de API, documentação, autenticação e custos de cada sistema citado.';
        if (self::tem($resp, 'usar_ia', 'sim') || in_array('ia', $t, true) || in_array('ia', $f, true) || self::tem($resp, 'assistente_virtual', 'sim'))
            $a[] = 'Inteligência artificial/assistente virtual: avaliar caso de uso, qualidade esperada, custos de uso, privacidade dos dados e supervisão humana.';
        if (self::tem($resp, 'offline', 'sim')) $a[] = 'Funcionamento sem internet: exige armazenamento local e sincronização; impacta arquitetura e prazo.';
        if (in_array('pagamentos', $f, true) || in_array('loja', $t, true)) $a[] = 'Pagamentos on-line: escolha de intermediador de pagamento, taxas, segurança e conciliação.';
        if (self::tem($resp, 'erp_nota_fiscal', 'sim') || self::tem($resp, 'erp_setores', 'fiscal')) $a[] = 'Emissão de notas fiscais: regras fiscais, certificado digital e serviço emissor homologado; alinhar com a contabilidade do cliente.';
        if (in_array('assinatura', $f, true)) $a[] = 'Assinatura eletrônica: definir fornecedor e nível de validade jurídica necessário.';
        if (in_array('whatsapp', $f, true) || self::tem($resp, 'agenda_lembretes', 'sim') || self::tem($resp, 'mensagens_auto', 'sim'))
            $a[] = 'Mensagens automáticas (WhatsApp/e-mail/SMS): uso de APIs oficiais, custos por mensagem e regras de consentimento.';
        if (self::tem($resp, 'importar', 'sim') || self::tem($resp, 'migracao', 'sim') || self::tem($resp, 'planilhas_existentes', 'sim'))
            $a[] = 'Migração/importação de dados: analisar formato, qualidade e volume dos dados existentes.';
        if (in_array($resp['qtd_usuarios'] ?? '', ['1001_10000', 'mais_10000'], true)) $a[] = 'Volume elevado de usuários: dimensionar infraestrutura, desempenho e custos de hospedagem.';
        if (self::tem($resp, 'seguranca', 'sim') || preg_match('/sa[uú]de|prontu[aá]rio|banc[aá]ri|cart[aã]o|crian[cç]a|biometri|religi|sindic/iu', (string)($resp['quais_dados'] ?? '') . ' ' . (string)($resp['seguranca__detalhe'] ?? '')))
            $a[] = 'Possível tratamento de dados sensíveis ou requisitos especiais de segurança: avaliar exigências da LGPD, criptografia, registros de acesso e controle de permissões.';
        if (in_array('app', $t, true) || self::tem($resp, 'app_ou_responsivo', 'app') || self::tem($resp, 'app_ou_responsivo', 'ambos'))
            $a[] = 'Aplicativo nativo: definir plataformas (Android/iOS), publicação nas lojas, contas de desenvolvedor e uso de recursos do aparelho.';
        if (self::tem($resp, 'multiplas_unidades', 'sim')) $a[] = 'Múltiplas unidades: separação de dados por unidade, relatórios consolidados e permissões.';
        if (self::tem($resp, 'loja_marketplaces', 'sim')) $a[] = 'Integração com marketplaces: sincronização de catálogo, estoque e pedidos.';
        if (self::tem($resp, 'conteudo_usuarios', 'sim')) $a[] = 'Conteúdo publicado por usuários: moderação, termos de uso e proteção contra abusos.';
        if (in_array('erp', $t, true) && count($resp['erp_setores'] ?? []) >= 4) $a[] = 'Sistema de gestão com vários módulos: recomenda-se levantamento detalhado de processos e entrega por etapas.';
        if (self::tem($resp, 'sistema_funcionando', 'sim') || in_array($resp['situacao'] ?? '', ['melhorar', 'substituir'], true))
            $a[] = 'Existe solução em funcionamento: avaliar o que pode ser aproveitado, riscos de transição e continuidade da operação.';
        if (self::tem($resp, 'dominio', 'sim') || self::tem($resp, 'hospedagem', 'sim') || self::tem($resp, 'servidor', 'sim'))
            $a[] = 'Infraestrutura existente: verificar compatibilidade técnica e acessos (sem solicitar senhas por canais inseguros).';
        return $a;
    }

    /** Texto simples (para copiar ou arquivar) — inclui CPF mascarado apenas */
    public static function texto(array $r, Schema $s): string
    {
        $m = self::montar($r, $s);
        $l = [];
        $l[] = 'GRUPO OSSI — SÍNTESE DO BRIEFING ' . $r['id'];
        $l[] = 'Recebido em ' . date('d/m/Y H:i', strtotime($r['criado_em']));
        $l[] = 'Atenção: síntese automática das respostas do cliente. Não representa avaliação de viabilidade técnica nem aprovação de escopo.';
        $l[] = '';
        $l[] = '== Identificação do solicitante ==';
        $l[] = 'Nome: ' . $r['solicitante']['nome'];
        $l[] = 'CPF: ' . $r['solicitante']['cpf_mascarado'];
        $l[] = 'Celular/WhatsApp: ' . $r['solicitante']['celular'];
        $l[] = 'E-mail: ' . $r['solicitante']['email'];
        foreach ($m['secoes'] as $sec) {
            $l[] = '';
            $l[] = '== ' . $sec['titulo'] . ' ==';
            if (!$sec['itens']) $l[] = '(não informado)';
            foreach ($sec['itens'] as $it) $l[] = '- ' . $it['rotulo'] . ': ' . str_replace("\n", "\n    ", $it['valor']);
        }
        $l[] = '';
        $l[] = '== Anexos ==';
        foreach ($r['anexos'] ?? [] as $a) $l[] = '- ' . $a['nome_original'] . ' (' . round($a['tamanho'] / 1024) . ' KB)';
        if (empty($r['anexos'])) $l[] = '(nenhum)';
        $l[] = '';
        $l[] = '== Informações não preenchidas ==';
        foreach ($m['nao_preenchidas'] as $et => $qs) { $l[] = $et . ':'; foreach ($qs as $q) $l[] = '  - ' . $q; }
        $l[] = '';
        $l[] = '== Pontos que exigem esclarecimento ==';
        foreach ($m['esclarecer'] ?: ['(nenhum identificado automaticamente)'] as $x) $l[] = '- ' . $x;
        $l[] = '';
        $l[] = '== Pontos que precisam de avaliação técnica ==';
        foreach ($m['avaliacao'] ?: ['(nenhum identificado automaticamente)'] as $x) $l[] = '- ' . $x;
        return implode("\n", $l) . "\n";
    }
}
