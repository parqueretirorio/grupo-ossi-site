# GRUPO OSSI — Site institucional e briefing inteligente

Primeira versão funcional do site do **Grupo OSSI — Soluções Digitais**, com briefing completo para solicitação de orçamento, recebimento real no servidor, síntese automática para análise e painel administrativo protegido.

## O que está incluído

| Item | Arquivo(s) |
|---|---|
| Página inicial institucional | `index.html` |
| Briefing em 15 etapas + revisão (105 perguntas, todas com ajuda própria) | `briefing.html`, `assets/js/briefing.js` |
| Perguntas, opções e textos de ajuda (fonte única para o site e o servidor) | `data/briefing-schema.json` |
| Ajuda contextual: ícone (?), 5 s com o cursor parado, toque no ícone, toque prolongado de 5 s | `assets/js/help.js` |
| Máscaras e validações (CPF, celular, e-mail, links) | `assets/js/validators.js` e `api/lib/Validator.php` |
| Política de privacidade (LGPD) | `politica-de-privacidade.html` |
| Recebimento do briefing (PHP) | `api/token.php`, `api/enviar.php`, `api/lib/*` |
| Painel administrativo (lista, síntese, anexos, status, anotações, exclusão) | `admin/` |
| Instalador (gera a configuração com chave e senha) | `instalar.php` |
| Dados da empresa exibidos no site | `assets/js/site-config.js` |
| Segurança Apache e limites de upload | `.htaccess`, `.user.ini`, `api/.htaccess`, `storage/.htaccess` |

## Requisitos da hospedagem

- Hospedagem com **PHP 7.4 ou superior** (recomendado 8.1+), como a maioria dos planos compartilhados no Brasil (cPanel, Plesk, hPanel etc.).
- Extensões: `fileinfo`, `mbstring`, `json` e `sodium` **ou** `openssl` (normalmente já vêm ativas). `zip` é recomendada.
- **Certificado SSL (HTTPS) ativo** no domínio. Quase todas as hospedagens oferecem gratuitamente (Let's Encrypt/AutoSSL).
- Banco de dados **não** é necessário nesta versão: as solicitações são gravadas em arquivos protegidos. A troca por MySQL/PostgreSQL está prevista (veja “Evolução”).

> Escolhemos PHP porque roda em praticamente qualquer hospedagem compartilhada, sem instalar nada. Se a hospedagem escolhida for apenas estática (sem PHP), o formulário não terá onde ser recebido.

## Instalação passo a passo

1. **Envie os arquivos.** Pelo gerenciador de arquivos da hospedagem (ou FTP), envie todo o conteúdo desta pasta para a pasta pública do domínio (geralmente `public_html`). Inclua os arquivos ocultos `.htaccess` e `.user.ini`.
2. **Ative o HTTPS** no painel da hospedagem, se ainda não estiver ativo.
3. **Rode o instalador.** Acesse `https://SEU-DOMINIO/instalar.php`.
   - Ele verifica o servidor e pede: usuário e senha do painel (mínimo 12 caracteres), e-mail que recebe os avisos e e-mail remetente do próprio domínio.
   - **Pasta de dados:** se possível, informe uma pasta **fora** de `public_html` (ex.: `/home/SEU_USUARIO/ossi-dados`). Se deixar a padrão (`storage/`), o acesso pela web fica bloqueado pelo `.htaccess`.
   - O instalador gera a chave de criptografia do CPF e cria `api/config.php`.
4. **Apague o arquivo `instalar.php`** do servidor.
5. **Guarde uma cópia de `api/config.php`** em local seguro. Sem a chave que está nele, os CPFs gravados não podem ser lidos.
6. **Preencha os dados da empresa** em `assets/js/site-config.js` (razão social, CNPJ, e-mail, WhatsApp, encarregado de dados). Campos vazios não aparecem no site; na política de privacidade aparecem marcados como pendentes.
7. **Revise a Política de Privacidade** (`politica-de-privacidade.html`), complete o prazo de retenção marcado como `[PREENCHER]` e, de preferência, peça a revisão de um profissional jurídico.
8. **Teste:** preencha um briefing em `https://SEU-DOMINIO/briefing.html`, envie com um arquivo anexo e confira em `https://SEU-DOMINIO/admin/`.

### Configuração manual (sem instalador)

Copie `api/config.sample.php` para `api/config.php` e preencha os itens `[PREENCHER]`. Os comandos para gerar a chave e o hash da senha estão comentados no próprio arquivo.

### E-mail de aviso

- Por padrão usa a função `mail()` do PHP. O remetente precisa ser um e-mail **do próprio domínio**, senão os avisos podem cair no spam ou nem sair.
- Se os avisos não chegarem, configure SMTP em `api/config.php` (`'metodo' => 'smtp'` e o bloco `smtp`) com os dados da conta de e-mail da hospedagem.
- Falhas de envio são registradas em `{pasta de dados}/logs/erros.log`. A solicitação é gravada mesmo se o e-mail falhar.
- O aviso **não contém CPF nem respostas do briefing**: apenas número, nome, nome do projeto, tipo de solução e link para o painel.

### Limites de upload

Padrão: até 10 arquivos, 10 MB cada e 40 MB no total (em `data/briefing-schema.json`, bloco `uploads`). O PHP do servidor precisa aceitar esse volume: `.user.ini` e `.htaccess` já pedem `upload_max_filesize = 12M` e `post_max_size = 45M`. Se a hospedagem ignorar esses arquivos, ajuste em “Configurações do PHP” no painel. O instalador mostra os valores atuais.

### Servidor Nginx (VPS)

O `.htaccess` não é lido pelo Nginx. Inclua no bloco `server` equivalentes como:

```nginx
location ~ ^/(storage|api/lib)/ { deny all; }
location ~ ^/api/(config|config\.sample|bootstrap)\.php$ { deny all; }
location ~ /\. { deny all; }
add_header X-Content-Type-Options nosniff always;
add_header X-Frame-Options DENY always;
add_header Content-Security-Policy "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'" always;
client_max_body_size 45m;
```

## Como funciona

**Para o cliente:** apresentação inicial → dados obrigatórios (nome, CPF, celular, e-mail) → 14 etapas opcionais → revisão com botão “Editar” em cada etapa → ciência da política → confirmação → envio → mensagem de agradecimento com o número da solicitação (`OSSI-AAAAMMDD-XXXXXX`).

- Progresso salvo automaticamente no navegador; ao voltar, o site oferece “Continuar de onde parei”. **O CPF e os anexos não são salvos no rascunho** (LGPD).
- Perguntas condicionais: loja virtual, aplicativo, sistema de gestão, agendamento, conteúdo e “ainda não sei” abrem perguntas específicas; a etapa “Estrutura e conteúdo” só aparece para sites, portais e plataformas (ou quando nenhum tipo foi marcado).
- Nada além dos 4 campos de identificação bloqueia o avanço. Links e datas com problema geram apenas um aviso.

**Para a equipe (painel `/admin`):**
- Lista com busca e filtro de status; síntese organizada por tema; **pontos que exigem esclarecimento**, **pontos que precisam de avaliação técnica** e **informações não preenchidas** gerados automaticamente. A síntese traz o aviso de que não representa avaliação de viabilidade nem aprovação de escopo.
- CPF exibido mascarado; o botão “Mostrar CPF completo” registra quem visualizou e quando.
- Download dos anexos, exportação da síntese (.txt) e dos dados (.json, sem CPF), impressão/PDF, anotações internas, histórico e exclusão definitiva (pedidos de eliminação — LGPD).

## Segurança e LGPD implementadas

HTTPS obrigatório (redirecionamento + recusa de envio sem HTTPS) · validação completa no servidor (somente perguntas e opções conhecidas são aceitas) · token de uso único contra CSRF · verificação de origem · armadilha para robôs · limite de envios por conexão e de tentativas de login · IP guardado apenas como código não reversível · CPF criptografado (libsodium ou AES-256-GCM) · anexos conferidos pelo conteúdo real, gravados com nome aleatório `.bin` em pasta bloqueada e entregues somente como download · Content-Security-Policy e demais cabeçalhos · painel com senha forte em hash, sessão com expiração, cookies `Secure/HttpOnly/SameSite` · registros de acesso administrativo · política de privacidade e ciência registrada com data e versão.

Rotina recomendada: fazer backup periódico da pasta de dados e de `api/config.php`; excluir solicitações após o prazo de retenção definido na política.

## Personalização

- **Cores e marca:** variáveis no início de `assets/css/style.css`. Substitua `assets/img/logo.svg` e `favicon.svg` pelo logotipo oficial (a marca atual é provisória).
- **Perguntas e ajudas:** edite `data/briefing-schema.json`. Cada pergunta tem `help` com `meaning` (o que significa), `why` (por que é importante), `how` (como responder) e `example`. O servidor lê o mesmo arquivo, então mudanças valem para os dois lados. Ao criar perguntas novas, use `id` únicos; elas aparecem automaticamente na síntese em “Outras respostas”.
- **Faixas de investimento:** opções da pergunta `faixa_investimento` no mesmo arquivo.

## Evolução prevista

- **Banco de dados:** `api/lib/Storage.php` concentra toda a gravação. Basta criar uma classe com os mesmos métodos públicos usando PDO (MySQL/PostgreSQL) e trocá-la em `ossi_storage()` (`api/bootstrap.php`).
- **Integrações:** o ponto de entrada após gravar a solicitação está em `api/enviar.php` (trecho “Avisos por e-mail”), onde podem ser adicionados CRM, WhatsApp ou webhook.

## Estrutura de pastas

```
index.html  briefing.html  politica-de-privacidade.html  instalar.php  robots.txt  .htaccess  .user.ini
assets/css/style.css
assets/js/site-config.js  main.js  validators.js  help.js  briefing.js
assets/img/logo.svg  favicon.svg
data/briefing-schema.json
api/config.sample.php  bootstrap.php  token.php  enviar.php  .htaccess
api/lib/Validator.php  Crypto.php  Schema.php  Storage.php  RateLimit.php  Uploads.php  Mailer.php  Report.php
admin/index.php  ver.php  arquivo.php  exportar.php  sair.php  _inc.php  admin.css  admin.js
storage/  (pasta de dados padrão, bloqueada para a web)
```

## Testes realizados nesta versão

Em servidor PHP 8.3 e Chrome (celular 375 px e computador 1366 px): instalação, envio completo com anexo, CPF inválido recusado, arquivo PDF falso com código PHP recusado, token reutilizado recusado, origem externa recusada, perguntas condicionais ocultas descartadas no servidor, link `javascript:` descartado, máscaras, ajuda por toque, toque prolongado de 5 s (sem marcar a opção), cursor parado 5 s, rascunho sem CPF, retomada do rascunho, revisão, confirmação, mensagem final com protocolo, ausência de rolagem horizontal em todas as etapas, login do painel, CPF mascarado/revelado com registro, download e exportações.
