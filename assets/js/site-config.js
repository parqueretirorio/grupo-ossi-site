/* =========================================================
   GRUPO OSSI — Configuração pública do site
   PREENCHA os dados abaixo antes de publicar.
   Campos vazios simplesmente não aparecem no site
   (na Política de Privacidade aparecem marcados como pendentes).
   Não coloque aqui senhas nem chaves: este arquivo é público.
   ========================================================= */
window.OSSI_CONFIG = {
  empresa: {
    nome: "Grupo OSSI",
    slogan: "Soluções Digitais",
    razaoSocial: "",        // [PREENCHER] Razão social, ex.: "Nome Empresarial Ltda."
    cnpj: "",               // [PREENCHER] ex.: "00.000.000/0000-00"
    endereco: "",           // [PREENCHER] Endereço completo (opcional no site, recomendado na política)
    email: "",              // [PREENCHER] E-mail comercial público
    whatsapp: "",           // [PREENCHER] Somente números com DDI e DDD, ex.: "5521999999999"
    telefoneExibicao: "",   // [PREENCHER] Como o telefone deve aparecer, ex.: "(21) 99999-9999"
    encarregadoNome: "",    // [PREENCHER] Encarregado de dados (DPO) — LGPD art. 41
    encarregadoEmail: ""    // [PREENCHER] E-mail para solicitações de titulares (LGPD)
  },
  api: {
    token: "api/token.php",   // endereço que entrega o token de segurança do formulário
    enviar: "api/enviar.php"  // endereço que recebe o briefing
  },
  schema: "data/briefing-schema.json",
  politicaAtualizadaEm: ""     // [PREENCHER] data da última revisão da política, ex.: "09/12/2026"
};
