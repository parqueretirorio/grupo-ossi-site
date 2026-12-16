<?php
/**
 * GRUPO OSSI — Configuração do servidor (MODELO)
 *
 * O jeito mais fácil de criar o arquivo real (api/config.php) é acessar
 * https://SEU-DOMINIO/instalar.php logo após enviar os arquivos ao servidor.
 * Se preferir fazer à mão: copie este arquivo para "config.php" e preencha
 * os itens marcados com [PREENCHER]. NUNCA publique o config.php em repositórios.
 */
return [
    // Endereço público do site, sem barra no final. Ex.: 'https://www.seudominio.com.br'
    'url_base' => '', // [PREENCHER]

    // Recusa envios por HTTP sem criptografia. Mantenha true em produção.
    'exigir_https' => true,

    // Pasta onde ficam solicitações, anexos e registros.
    // RECOMENDADO: uma pasta FORA da pasta pública (ex.: '/home/usuario/ossi-dados').
    // Se ficar dentro da pasta pública, o arquivo storage/.htaccess bloqueia o acesso (Apache).
    'storage_dir' => __DIR__ . '/../storage',

    // Chave para criptografar o CPF (32 bytes em base64). Gerada pelo instalador.
    // Gere com: php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
    // ATENÇÃO: se perder esta chave, os CPFs já gravados não poderão ser lidos.
    'chave_criptografia' => '', // [PREENCHER]

    // Acesso ao painel /admin. Gere o hash com:
    // php -r "echo password_hash('SUA-SENHA-FORTE', PASSWORD_DEFAULT), PHP_EOL;"
    'admin' => [
        'usuario'    => '', // [PREENCHER]
        'senha_hash' => '', // [PREENCHER]
        'sessao_minutos' => 30,
    ],

    // Aviso por e-mail a cada nova solicitação (sem CPF e sem dados do projeto).
    'notificacao' => [
        'ativa'          => true,
        'para'           => '', // [PREENCHER] e-mail(s) da equipe; separe vários por vírgula
        'remetente'      => '', // [PREENCHER] e-mail do próprio domínio, ex.: 'nao-responda@seudominio.com.br'
        'nome_remetente' => 'Site Grupo OSSI',
        // 'mail' usa a função mail() do PHP (padrão das hospedagens compartilhadas).
        // 'smtp' usa um servidor SMTP (mais confiável). Preencha o bloco smtp abaixo.
        'metodo'         => 'mail',
        'smtp' => [
            'host'       => '',     // [PREENCHER se usar SMTP] ex.: 'smtp.seuprovedor.com.br'
            'porta'      => 587,    // 587 (STARTTLS) ou 465 (SSL)
            'seguranca'  => 'tls',  // 'tls' (STARTTLS) ou 'ssl'
            'usuario'    => '',
            'senha'      => '',
            'timeout'    => 15,
        ],
    ],

    // Envia ao cliente um e-mail curto com o número da solicitação (sem dados pessoais).
    'recibo_cliente' => false,

    // Proteções contra abuso
    'limites' => [
        'envios_por_hora_por_ip' => 5,
        'payload_max_kb'         => 512,
        'login_tentativas'       => 5,    // tentativas de login erradas por 15 minutos
    ],

    // Versão da política de privacidade aceita no envio (registrada junto à solicitação)
    'versao_politica' => '1.0',

    'fuso' => 'America/Sao_Paulo',
];
