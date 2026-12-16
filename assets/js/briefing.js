/* =========================================================
   GRUPO OSSI — Motor do briefing
   Lê as perguntas de data/briefing-schema.json, monta as etapas,
   salva o rascunho no navegador, mostra perguntas condicionais,
   faz a revisão e envia ao servidor (api/enviar.php).
   ========================================================= */
(function () {
  "use strict";

  var CFG = window.OSSI_CONFIG || {};
  var V = window.OSSIValid;
  var H = window.OSSIHelp;
  var CHAVE_RASCUNHO = "ossi_briefing_rascunho_v1";
  var NAO_PERSISTIR = ["cpf"];                 // LGPD: o CPF não fica salvo no aparelho
  var EXCLUSIVAS = ["nao_sei", "nenhum", "nao_se_aplica"];
  var OBRIGATORIAS = ["nome", "cpf", "celular", "email"];

  var app = document.getElementById("briefing-app");
  var schema = null;
  var perguntas = {};        // id -> pergunta
  var etapaDaPergunta = {};  // id -> etapa
  var ajudas = {};           // chave -> {title, meaning, why, how, example}
  var dependentes = {};      // id da pergunta -> true se outras dependem dela
  var estado = { respostas: {}, etapa: null, maxEtapa: 0, salvoEm: null, iniciado: false };
  var arquivos = [];
  var vindoDaRevisao = false;
  var tocados = {};
  var timerSalvar = null;
  var els = {};

  /* ---------------- utilidades ---------------- */
  function el(tag, attrs, filhos) {
    var e = document.createElement(tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      var v = attrs[k];
      if (v === null || v === undefined || v === false) return;
      if (k === "text") e.textContent = v;
      else if (k === "html") e.innerHTML = v;
      else if (k === "class") e.className = v;
      else e.setAttribute(k, v === true ? "" : v);
    });
    (filhos || []).forEach(function (f) { if (f) e.appendChild(typeof f === "string" ? document.createTextNode(f) : f); });
    return e;
  }
  function vazio(v) { return v === undefined || v === null || (Array.isArray(v) ? v.length === 0 : String(v).trim() === ""); }
  function fmtBytes(b) { return b < 1024 * 1024 ? Math.max(1, Math.round(b / 1024)) + " KB" : (b / 1024 / 1024).toFixed(1).replace(".", ",") + " MB"; }
  function fmtHora(ts) {
    var d = new Date(ts);
    return d.toLocaleDateString("pt-BR") + " às " + d.toLocaleTimeString("pt-BR", { hour: "2-digit", minute: "2-digit" });
  }
  function extensao(nome) { var m = /\.([^.]+)$/.exec(nome || ""); return m ? m[1].toLowerCase() : ""; }

  /* ---------------- etapas e condições ---------------- */
  function condicaoOk(cond) {
    if (!cond) return true;
    var v = estado.respostas[cond.q];
    var lista = Array.isArray(v) ? v : (vazio(v) ? [] : [v]);
    if (cond.orEmpty && lista.length === 0) return true;
    return (cond.any || []).some(function (x) { return lista.indexOf(x) !== -1; });
  }
  function perguntaVisivel(q) { return condicaoOk(q.showIf) && condicaoOk(etapaDaPergunta[q.id].showIf); }
  function etapasVisiveis() {
    var lista = schema.steps.filter(function (s) { return condicaoOk(s.showIf); });
    return lista.concat([{ id: "revisao", title: "Revisão e envio", short: "Revisão", questions: [] }]);
  }
  function indiceEtapa(id) {
    var l = etapasVisiveis();
    for (var i = 0; i < l.length; i++) if (l[i].id === id) return i;
    return -1;
  }

  /* ---------------- rascunho ---------------- */
  function salvarAgora() {
    try {
      var r = {};
      Object.keys(estado.respostas).forEach(function (k) { if (NAO_PERSISTIR.indexOf(k) === -1) r[k] = estado.respostas[k]; });
      estado.salvoEm = Date.now();
      localStorage.setItem(CHAVE_RASCUNHO, JSON.stringify({
        v: schema.version, respostas: r, etapa: estado.etapa, maxEtapa: estado.maxEtapa, salvoEm: estado.salvoEm
      }));
      if (els.salvo) els.salvo.textContent = "Rascunho salvo neste aparelho em " + fmtHora(estado.salvoEm) + ".";
    } catch (e) {
      if (els.salvo) els.salvo.textContent = "Não foi possível salvar o rascunho neste navegador (modo privado?).";
    }
  }
  function salvar() { clearTimeout(timerSalvar); timerSalvar = setTimeout(salvarAgora, 400); }
  function lerRascunho() {
    try { var r = JSON.parse(localStorage.getItem(CHAVE_RASCUNHO) || "null"); return r && r.respostas ? r : null; }
    catch (e) { return null; }
  }
  function apagarRascunho() { try { localStorage.removeItem(CHAVE_RASCUNHO); } catch (e) { /* ignora */ } }

  /* ---------------- carregamento ---------------- */
  function iniciar() {
    fetch(CFG.schema || "data/briefing-schema.json", { cache: "no-cache" })
      .then(function (r) { if (!r.ok) throw new Error("HTTP " + r.status); return r.json(); })
      .then(function (s) { schema = s; prepararSchema(); H.init({ lookup: function (k) { return ajudas[k] || null; } }); telaInicial(); })
      .catch(function () {
        app.innerHTML = "";
        app.appendChild(el("div", { class: "painel aviso aviso-erro", role: "alert" }, [
          "Não foi possível carregar o formulário. Verifique sua conexão e recarregue a página."]));
      });
  }

  function prepararSchema() {
    schema.steps.forEach(function (s) {
      if (s.showIf) dependentes[s.showIf.q] = true;
      s.questions.forEach(function (q) {
        perguntas[q.id] = q; etapaDaPergunta[q.id] = s;
        if (q.showIf) dependentes[q.showIf.q] = true;
        ajudas["q:" + q.id] = Object.assign({ title: q.label }, q.help);
        if (q.detail) ajudas["d:" + q.id] = Object.assign({ title: q.detail.label.replace(/\s*\(opcional\)\s*$/, "") }, q.detail.help);
        (q.options || []).forEach(function (o) {
          if (o.help) ajudas["o:" + q.id + ":" + o.value] = { title: o.label, meaning: o.help.meaning, example: o.help.example };
        });
      });
    });
  }

  /* ---------------- tela inicial ---------------- */
  function telaInicial() {
    var rasc = lerRascunho();
    app.innerHTML = "";
    var p = el("section", { class: "painel boas-vindas", "aria-labelledby": "t-boas-vindas" });
    p.appendChild(el("h1", { id: "t-boas-vindas", text: "Vamos conhecer seu projeto?" }));
    p.appendChild(el("p", { text: "Conte para nós o que você precisa. Não é necessário entender de tecnologia nem saber exatamente como a solução deverá funcionar." }));
    p.appendChild(el("p", { text: "Responda às perguntas que conseguir. Se não souber alguma resposta, pode deixar em branco." }));
    p.appendChild(el("p", { text: "Nossa equipe analisará as informações para compreender sua necessidade e preparar uma proposta." }));
    var dicas = el("ul", { class: "lista-dicas" });
    [
      "Somente nome, CPF, celular e e-mail são obrigatórios. Todo o resto é opcional.",
      "Toque no ícone (?) ao lado de cada pergunta para ver uma explicação com exemplo. No computador, basta deixar o cursor sobre a pergunta por 5 segundos.",
      "O preenchimento é salvo automaticamente neste aparelho. Você pode parar e continuar depois.",
      "Antes de enviar, você poderá revisar e alterar todas as respostas."
    ].forEach(function (t) { dicas.appendChild(el("li", { text: t })); });
    p.appendChild(dicas);
    var acoes = el("div", { class: "hero-acoes" });
    if (rasc) {
      p.appendChild(el("div", { class: "aviso aviso-amarelo" }, [
        "Encontramos um briefing em andamento neste aparelho, salvo em " + fmtHora(rasc.salvoEm) + ". Por segurança, o CPF e os arquivos anexados não ficam salvos e precisarão ser informados novamente."]));
      var cont = el("button", { type: "button", class: "btn btn-primario", text: "Continuar de onde parei" });
      cont.addEventListener("click", function () {
        estado.respostas = rasc.respostas || {}; estado.maxEtapa = rasc.maxEtapa || 0; estado.salvoEm = rasc.salvoEm;
        montarFormulario(); irPara(rasc.etapa && indiceEtapa(rasc.etapa) >= 0 ? rasc.etapa : etapasVisiveis()[0].id);
      });
      var novo = el("button", { type: "button", class: "btn btn-secundario", text: "Começar do zero" });
      novo.addEventListener("click", function () {
        confirmar("Começar do zero?", "As respostas salvas neste aparelho serão apagadas.", "Apagar e começar", function () {
          apagarRascunho(); estado.respostas = {}; estado.maxEtapa = 0; montarFormulario(); irPara(etapasVisiveis()[0].id);
        });
      });
      acoes.appendChild(cont); acoes.appendChild(novo);
    } else {
      var ini = el("button", { type: "button", class: "btn btn-primario", text: "Começar o briefing" });
      ini.addEventListener("click", function () { montarFormulario(); irPara(etapasVisiveis()[0].id); });
      acoes.appendChild(ini);
    }
    p.appendChild(acoes);
    p.appendChild(el("p", { class: "dica-campo" }, [
      "Seus dados são tratados conforme a LGPD. Saiba mais na ",
      el("a", { href: "politica-de-privacidade.html", text: "Política de Privacidade" }), "."]));
    app.appendChild(p);
    p.querySelector("h1").setAttribute("tabindex", "-1");
  }

  /* ---------------- formulário ---------------- */
  function montarFormulario() {
    app.innerHTML = "";
    estado.iniciado = true;

    // Progresso
    var prog = el("div", { class: "progresso" });
    els.progTexto = el("strong");
    els.progPct = el("span");
    prog.appendChild(el("div", { class: "progresso-topo" }, [els.progTexto, els.progPct]));
    els.barra = el("span");
    prog.appendChild(el("div", { class: "barra", role: "progressbar", "aria-label": "Progresso do briefing", "aria-valuemin": "0", "aria-valuemax": "100" }, [els.barra]));
    els.listaEtapas = el("ol", { class: "etapas-lista", "aria-label": "Etapas" });
    prog.appendChild(els.listaEtapas);
    els.salvo = el("div", { class: "salvo-status", "aria-live": "polite" });
    prog.appendChild(els.salvo);
    app.appendChild(prog);

    var form = el("form", { class: "painel", id: "form-briefing", novalidate: true, autocomplete: "on" });
    form.addEventListener("submit", function (e) { e.preventDefault(); });
    // armadilha para robôs (deve ficar vazia)
    form.appendChild(el("div", { class: "honeypot", "aria-hidden": "true" }, [
      el("label", { for: "f-website", text: "Não preencha este campo" }),
      el("input", { type: "text", id: "f-website", name: "website", tabindex: "-1", autocomplete: "off" })]));

    schema.steps.forEach(function (s) { form.appendChild(montarEtapa(s)); });
    form.appendChild(montarRevisao());

    var nav = el("div", { class: "nav-etapas" });
    els.btnVoltar = el("button", { type: "button", class: "btn btn-secundario", text: "Voltar" });
    els.btnAvancar = el("button", { type: "button", class: "btn btn-primario", text: "Avançar" });
    els.btnVoltar.addEventListener("click", voltar);
    els.btnAvancar.addEventListener("click", avancar);
    nav.appendChild(els.btnVoltar); nav.appendChild(els.btnAvancar);
    form.appendChild(nav);

    els.voltarRevisao = el("div", { class: "voltar-revisao", hidden: true }, [
      el("button", { type: "button", class: "btn-link", text: "Voltar para a revisão" })]);
    els.voltarRevisao.firstChild.addEventListener("click", function () { if (validarIdentificacao(true)) irPara("revisao"); });
    form.appendChild(els.voltarRevisao);

    var apagar = el("p", { class: "dica-campo" }, [
      el("button", { type: "button", class: "btn-link", text: "Apagar rascunho deste aparelho" })]);
    apagar.firstChild.addEventListener("click", function () {
      confirmar("Apagar rascunho?", "Todas as respostas preenchidas neste aparelho serão apagadas. Esta ação não pode ser desfeita.", "Apagar", function () {
        apagarRascunho(); estado = { respostas: {}, etapa: null, maxEtapa: 0, salvoEm: null }; arquivos = []; tocados = {}; telaInicial();
      });
    });
    form.appendChild(apagar);

    form.addEventListener("input", aoAlterar);
    form.addEventListener("change", aoAlterar);
    form.addEventListener("focusout", function (e) {
      var q = e.target.closest("[data-qid]");
      if (q && OBRIGATORIAS.indexOf(q.getAttribute("data-qid")) !== -1) { tocados[q.getAttribute("data-qid")] = true; validarCampo(q.getAttribute("data-qid")); }
    });

    app.appendChild(form);
    els.form = form;
    preencherCampos();
    atualizarVisibilidade();
    if (estado.salvoEm) els.salvo.textContent = "Rascunho salvo neste aparelho em " + fmtHora(estado.salvoEm) + ".";
  }

  function montarEtapa(s) {
    var sec = el("section", { class: "etapa", "data-etapa": s.id, hidden: true, "aria-labelledby": "t-" + s.id });
    var cab = el("div", { class: "etapa-cabecalho" });
    cab.appendChild(el("div", { class: "etapa-num", "data-num": "" }));
    cab.appendChild(el("h2", { id: "t-" + s.id, tabindex: "-1", text: s.title }));
    if (s.intro) cab.appendChild(el("p", { text: s.intro }));
    if (s.id === "solicitante") {
      cab.appendChild(el("p", { class: "aviso" }, [
        "Seu CPF é usado apenas para identificação e eventual formalização comercial. Ele é armazenado de forma protegida, não aparece publicamente e, por segurança, não fica salvo no rascunho deste aparelho. ",
        el("a", { href: "politica-de-privacidade.html", target: "_blank", rel: "noopener", text: "Política de Privacidade" })]));
    }
    sec.appendChild(cab);
    var grupoAtual = null;
    s.questions.forEach(function (q) {
      if (q.group) {
        grupoAtual = el("h3", { class: "grupo-titulo", "data-grupo-de": q.id, text: q.group });
        sec.appendChild(grupoAtual);
      }
      sec.appendChild(montarPergunta(q));
    });
    return sec;
  }

  function cabecalho(q, idCampo, ehGrupo) {
    var cab = el("div", { class: "q-cabeca", "data-longpress": "" });
    var rot = el(ehGrupo ? "span" : "label", { class: "q-rotulo", id: "lbl-" + q.id });
    if (!ehGrupo) rot.setAttribute("for", idCampo);
    rot.appendChild(document.createTextNode(q.label));
    if (q.required) {
      rot.appendChild(el("span", { class: "obrig", "aria-hidden": "true", text: "*" }));
      rot.appendChild(el("span", { class: "sr-only", text: " (obrigatório)" }));
    }
    cab.appendChild(rot);
    cab.appendChild(H.criarBotao("q:" + q.id, q.label));
    return cab;
  }

  function montarPergunta(q) {
    var idCampo = "f-" + q.id;
    var wrap = el("div", { class: "q", "data-qid": q.id, "data-help-area": "q:" + q.id, id: "q-" + q.id });
    var ehGrupo = q.type === "choice" || q.type === "multi" || q.type === "files";
    wrap.appendChild(cabecalho(q, idCampo, ehGrupo));
    var erroId = "erro-" + q.id;
    var campo;

    switch (q.type) {
      case "text": case "email": case "tel": case "cpf":
        campo = el("input", {
          class: "campo", id: idCampo, name: q.id,
          type: q.type === "email" ? "email" : (q.type === "text" ? "text" : "tel"),
          inputmode: q.inputmode || null, autocomplete: q.autocomplete || null,
          maxlength: q.type === "cpf" ? 14 : (q.type === "tel" ? 15 : (q.maxlength || 200)),
          placeholder: q.placeholder || null, required: q.required || null,
          "aria-required": q.required ? "true" : null, "aria-describedby": erroId
        });
        wrap.appendChild(campo);
        break;
      case "textarea": case "links":
        campo = el("textarea", {
          id: idCampo, name: q.id, rows: q.rows || (q.type === "links" ? 3 : 4),
          maxlength: q.type === "links" ? 2000 : 5000, placeholder: q.placeholder || null, "aria-describedby": erroId
        });
        wrap.appendChild(campo);
        if (q.type === "links") wrap.appendChild(el("div", { class: "dica-campo", text: "Cole um link por linha." }));
        break;
      case "date":
        var hoje = new Date(); hoje.setMinutes(hoje.getMinutes() - hoje.getTimezoneOffset());
        campo = el("input", { class: "campo", type: "date", id: idCampo, name: q.id, min: hoje.toISOString().slice(0, 10), "aria-describedby": erroId });
        wrap.appendChild(campo);
        break;
      case "choice": case "multi":
        var grupo = el("div", { class: "opcoes" + (q.type === "multi" ? " opcoes-multi" : ""), role: q.type === "choice" ? "radiogroup" : "group", "aria-labelledby": "lbl-" + q.id });
        q.options.forEach(function (o, i) {
          var oid = idCampo + "-" + i;
          var op = el("div", { class: "opcao" });
          if (o.help) op.setAttribute("data-help-area", "o:" + q.id + ":" + o.value);
          var lab = el("label", { for: oid, "data-longpress": o.help ? "" : null });
          lab.appendChild(el("input", { type: q.type === "choice" ? "radio" : "checkbox", id: oid, name: q.id, value: o.value }));
          lab.appendChild(el("span", { class: "marcador", "aria-hidden": "true" }));
          lab.appendChild(el("span", { text: o.label }));
          op.appendChild(lab);
          if (o.help) op.appendChild(H.criarBotao("o:" + q.id + ":" + o.value, o.label, true));
          grupo.appendChild(op);
        });
        wrap.appendChild(grupo);
        if (q.type === "choice") {
          var limpar = el("button", { type: "button", class: "btn-link limpar-escolha", text: "Limpar resposta", hidden: true });
          limpar.addEventListener("click", function () {
            wrap.querySelectorAll("input[type=radio]").forEach(function (r) { r.checked = false; });
            delete estado.respostas[q.id]; limpar.hidden = true; marcarOpcoes(wrap); aposMudanca(q.id);
          });
          wrap.appendChild(limpar);
        }
        break;
      case "files":
        wrap.appendChild(montarUpload(q, idCampo));
        break;
    }
    wrap.appendChild(el("div", { class: "erro-msg", id: erroId, role: "alert", hidden: true }));

    if (q.detail) {
      var did = idCampo + "__detalhe";
      var det = el("div", { class: "detalhe", "data-help-area": "d:" + q.id });
      var dcab = el("div", { class: "detalhe-cabeca", "data-longpress": "" }, [el("label", { for: did, text: q.detail.label })]);
      dcab.appendChild(H.criarBotao("d:" + q.id, q.detail.label, true));
      det.appendChild(dcab);
      det.appendChild(el("textarea", { id: did, name: q.id + "__detalhe", rows: 2, maxlength: 1000 }));
      wrap.appendChild(det);
    }
    return wrap;
  }

  /* ---------------- anexos ---------------- */
  function montarUpload(q, idCampo) {
    var cfgUp = schema.uploads;
    var box = el("div");
    var area = el("div", { class: "upload-area" });
    var input = el("input", { type: "file", id: idCampo, multiple: true, class: "sr-only",
      accept: cfgUp.extensions.map(function (e) { return "." + e; }).join(",") });
    var btn = el("label", { for: idCampo, class: "btn btn-secundario", text: "Escolher arquivos" });
    area.appendChild(input); area.appendChild(btn);
    area.appendChild(el("p", { text: "Formatos aceitos: " + cfgUp.extensions.join(", ").toUpperCase() + "." }));
    area.appendChild(el("p", { text: "Até " + cfgUp.maxFiles + " arquivos, " + cfgUp.maxFileMB + " MB cada e " + cfgUp.maxTotalMB + " MB no total." }));
    area.appendChild(el("p", { text: "Você também pode arrastar os arquivos para esta área." }));
    box.appendChild(area);
    els.listaArquivos = el("ul", { class: "arquivos-lista", "aria-live": "polite" });
    box.appendChild(els.listaArquivos);
    box.appendChild(el("p", { class: "dica-campo", text: "Os arquivos não ficam salvos no rascunho: se você sair da página antes de enviar, será necessário anexá-los novamente." }));
    input.addEventListener("change", function () { adicionarArquivos(input.files); input.value = ""; });
    ["dragenter", "dragover"].forEach(function (ev) { area.addEventListener(ev, function (e) { e.preventDefault(); area.classList.add("arrastando"); }); });
    ["dragleave", "drop"].forEach(function (ev) { area.addEventListener(ev, function (e) { e.preventDefault(); area.classList.remove("arrastando"); }); });
    area.addEventListener("drop", function (e) { if (e.dataTransfer && e.dataTransfer.files) adicionarArquivos(e.dataTransfer.files); });
    return box;
  }

  function adicionarArquivos(lista) {
    var u = schema.uploads, erros = [];
    Array.prototype.forEach.call(lista, function (f) {
      var ext = extensao(f.name);
      var total = arquivos.reduce(function (s, a) { return s + a.size; }, 0);
      if (u.extensions.indexOf(ext) === -1) erros.push("“" + f.name + "”: formato não aceito.");
      else if (f.size === 0) erros.push("“" + f.name + "”: arquivo vazio.");
      else if (f.size > u.maxFileMB * 1024 * 1024) erros.push("“" + f.name + "”: maior que " + u.maxFileMB + " MB.");
      else if (arquivos.length >= u.maxFiles) erros.push("“" + f.name + "”: limite de " + u.maxFiles + " arquivos atingido.");
      else if (total + f.size > u.maxTotalMB * 1024 * 1024) erros.push("“" + f.name + "”: ultrapassa o total de " + u.maxTotalMB + " MB.");
      else if (arquivos.some(function (a) { return a.name === f.name && a.size === f.size; })) erros.push("“" + f.name + "”: já foi adicionado.");
      else arquivos.push(f);
    });
    mostrarErro("anexos", erros.join(" "));
    renderArquivos();
  }

  function renderArquivos() {
    if (!els.listaArquivos) return;
    els.listaArquivos.innerHTML = "";
    arquivos.forEach(function (f, i) {
      var rm = el("button", { type: "button", "aria-label": "Remover " + f.name, title: "Remover", text: "✕" });
      rm.addEventListener("click", function () { arquivos.splice(i, 1); renderArquivos(); });
      els.listaArquivos.appendChild(el("li", {}, [el("span", { class: "nome", text: f.name }), el("span", { class: "tam", text: fmtBytes(f.size) }), rm]));
    });
  }

  /* ---------------- leitura e escrita de valores ---------------- */
  function preencherCampos() {
    Object.keys(perguntas).forEach(function (id) {
      var q = perguntas[id], v = estado.respostas[id], wrap = document.getElementById("q-" + id);
      if (!wrap) return;
      if (q.type === "choice" || q.type === "multi") {
        var lista = Array.isArray(v) ? v : (vazio(v) ? [] : [v]);
        wrap.querySelectorAll("input[name='" + id + "']").forEach(function (inp) { inp.checked = lista.indexOf(inp.value) !== -1; });
        var limpar = wrap.querySelector(".limpar-escolha"); if (limpar) limpar.hidden = lista.length === 0;
        marcarOpcoes(wrap);
      } else if (q.type !== "files") {
        var c = document.getElementById("f-" + id); if (c && !vazio(v)) c.value = v;
      }
      if (q.detail) { var d = document.getElementById("f-" + id + "__detalhe"); if (d && estado.respostas[id + "__detalhe"]) d.value = estado.respostas[id + "__detalhe"]; }
    });
    renderArquivos();
  }

  function marcarOpcoes(wrap) { // fallback para navegadores sem :has()
    wrap.querySelectorAll(".opcao").forEach(function (o) { var i = o.querySelector("input"); o.classList.toggle("marcada", !!(i && i.checked)); });
  }

  function aoAlterar(e) {
    var t = e.target;
    if (!t.name || t.name === "website" || t.type === "file") return;
    var detalhe = /__detalhe$/.test(t.name);
    var id = detalhe ? t.name.replace(/__detalhe$/, "") : t.name;
    var q = perguntas[id];
    if (!q) return;
    if (detalhe) { estado.respostas[t.name] = t.value; salvar(); return; }

    if (q.type === "cpf" && e.type === "input") t.value = V.mascaraCPF(t.value);
    if (q.type === "tel" && e.type === "input") t.value = V.mascaraTelefone(t.value);

    var wrap = document.getElementById("q-" + id);
    if (q.type === "multi") {
      if (t.checked && EXCLUSIVAS.indexOf(t.value) !== -1) {
        wrap.querySelectorAll("input[type=checkbox]").forEach(function (c) { if (c !== t) c.checked = false; });
      } else if (t.checked) {
        wrap.querySelectorAll("input[type=checkbox]").forEach(function (c) { if (EXCLUSIVAS.indexOf(c.value) !== -1) c.checked = false; });
      }
      estado.respostas[id] = Array.prototype.filter.call(wrap.querySelectorAll("input[type=checkbox]"), function (c) { return c.checked; }).map(function (c) { return c.value; });
      marcarOpcoes(wrap);
    } else if (q.type === "choice") {
      estado.respostas[id] = t.value;
      var limpar = wrap.querySelector(".limpar-escolha"); if (limpar) limpar.hidden = false;
      marcarOpcoes(wrap);
    } else {
      estado.respostas[id] = t.value;
    }
    if (tocados[id]) validarCampo(id);
    if (q.type === "links" && e.type === "change") {
      var an = V.analisarLinks(t.value);
      mostrarErro(id, an.invalidos.length ? "Confira estes links (eles serão enviados mesmo assim): " + an.invalidos.join(", ") : "", true);
    }
    if (q.type === "date" && e.type === "change" && t.value) {
      mostrarErro(id, t.value < t.min ? "A data informada já passou. Confira, por favor." : "", true);
    }
    aposMudanca(id);
  }

  function aposMudanca(id) {
    if (dependentes[id]) atualizarVisibilidade();
    salvar();
  }

  function atualizarVisibilidade() {
    Object.keys(perguntas).forEach(function (id) {
      var q = perguntas[id], w = document.getElementById("q-" + id);
      if (!w || !q.showIf) return;
      var vis = condicaoOk(q.showIf);
      w.hidden = !vis;
      var g = els.form.querySelector('[data-grupo-de="' + id + '"]'); if (g) g.hidden = !vis;
    });
    atualizarProgresso();
  }

  /* ---------------- validação ---------------- */
  function mostrarErro(id, msg, suave) {
    var box = document.getElementById("erro-" + id);
    var campo = document.getElementById("f-" + id);
    if (!box) return;
    box.textContent = msg || "";
    box.hidden = !msg;
    box.setAttribute("role", suave ? "status" : "alert");
    box.style.color = suave ? "#8a6d00" : "";
    if (campo && !suave) campo.setAttribute("aria-invalid", msg ? "true" : "false");
  }

  function erroDoCampo(id) {
    var v = String(estado.respostas[id] || "").trim();
    switch (id) {
      case "nome": return !v ? "Informe seu nome completo." : (!V.nomeValido(v) ? "Informe nome e sobrenome, sem números ou símbolos." : "");
      case "cpf": return !v ? "Informe seu CPF." : (!V.cpfValido(v) ? "CPF inválido. Confira os números digitados." : "");
      case "celular": return !v ? "Informe seu celular com DDD." : (!V.telefoneValido(v) ? "Número inválido. Informe DDD + número, ex.: (21) 98765-4321." : "");
      case "email": return !v ? "Informe seu e-mail." : (!V.emailValido(v) ? "E-mail inválido. Confira se está completo, ex.: nome@empresa.com.br." : "");
    }
    return "";
  }
  function validarCampo(id) { var m = erroDoCampo(id); mostrarErro(id, m); return !m; }
  function validarIdentificacao(focar) {
    var primeiro = null;
    OBRIGATORIAS.forEach(function (id) { tocados[id] = true; if (!validarCampo(id) && !primeiro) primeiro = id; });
    if (primeiro && focar) {
      if (estado.etapa !== "solicitante") irPara("solicitante");
      var c = document.getElementById("f-" + primeiro);
      setTimeout(function () { c.focus(); c.scrollIntoView({ block: "center" }); }, 50);
    }
    return !primeiro;
  }

  /* ---------------- navegação ---------------- */
  function irPara(idEtapa) {
    H.fechar();
    var lista = etapasVisiveis();
    var idx = indiceEtapa(idEtapa); if (idx < 0) { idx = 0; idEtapa = lista[0].id; }
    estado.etapa = idEtapa;
    estado.maxEtapa = Math.max(estado.maxEtapa || 0, idx);
    els.form.querySelectorAll("section.etapa").forEach(function (s) { s.hidden = s.getAttribute("data-etapa") !== idEtapa; });
    var atual = els.form.querySelector('section[data-etapa="' + idEtapa + '"]');
    var num = atual.querySelector("[data-num]");
    if (num) num.textContent = "Etapa " + (idx + 1) + " de " + lista.length;
    if (idEtapa === "revisao") renderRevisao();
    els.btnVoltar.hidden = idx === 0;
    els.btnAvancar.hidden = idEtapa === "revisao";
    els.btnAvancar.textContent = idx === lista.length - 2 ? "Revisar respostas" : "Avançar";
    els.voltarRevisao.hidden = !(vindoDaRevisao && idEtapa !== "revisao");
    if (idEtapa === "revisao") vindoDaRevisao = false;
    atualizarProgresso();
    salvar();
    var h = atual.querySelector("h2");
    window.scrollTo({ top: 0, behavior: "auto" });
    setTimeout(function () { h.focus({ preventScroll: true }); }, 30);
  }

  function avancar() {
    var lista = etapasVisiveis(), idx = indiceEtapa(estado.etapa);
    if (estado.etapa === "solicitante" && !validarIdentificacao(true)) return;
    if (vindoDaRevisao) { irPara("revisao"); return; }
    if (idx < lista.length - 1) irPara(lista[idx + 1].id);
  }
  function voltar() {
    var lista = etapasVisiveis(), idx = indiceEtapa(estado.etapa);
    if (idx > 0) irPara(lista[idx - 1].id);
  }

  function atualizarProgresso() {
    if (!els.barra || !estado.etapa) return;
    var lista = etapasVisiveis(), idx = Math.max(0, indiceEtapa(estado.etapa));
    var pct = Math.round((idx / (lista.length - 1)) * 100);
    els.barra.style.width = pct + "%";
    els.barra.parentNode.setAttribute("aria-valuenow", String(pct));
    els.progTexto.textContent = "Etapa " + (idx + 1) + " de " + lista.length + ": " + lista[idx].title;
    els.progPct.textContent = pct + "%";
    var identOk = OBRIGATORIAS.every(function (id) { return !erroDoCampo(id); });
    els.listaEtapas.innerHTML = "";
    lista.forEach(function (s, i) {
      var b = el("button", { type: "button", text: (i + 1) + ". " + (s.short || s.title) });
      if (i === idx) b.setAttribute("aria-current", "step");
      else if (i <= estado.maxEtapa) b.className = "feita";
      b.disabled = !(i === 0 || identOk) || i === idx;
      b.addEventListener("click", function () { irPara(s.id); });
      els.listaEtapas.appendChild(el("li", {}, [b]));
    });
  }

  /* ---------------- revisão ---------------- */
  function montarRevisao() {
    var sec = el("section", { class: "etapa", "data-etapa": "revisao", hidden: true, "aria-labelledby": "t-revisao" });
    var cab = el("div", { class: "etapa-cabecalho" }, [
      el("div", { class: "etapa-num", "data-num": "" }),
      el("h2", { id: "t-revisao", tabindex: "-1", text: "Revisão e envio" }),
      el("p", { text: "Confira suas respostas. Você pode editar qualquer etapa antes de enviar. Perguntas sem resposta não impedem o envio." })]);
    sec.appendChild(cab);
    els.revConteudo = el("div");
    sec.appendChild(els.revConteudo);
    var cons = el("label", { class: "consentimento", for: "f-consentimento" }, [
      el("input", { type: "checkbox", id: "f-consentimento", name: "consentimento_envio" }),
      el("span", {}, ["Li a ", el("a", { href: "politica-de-privacidade.html", target: "_blank", rel: "noopener", text: "Política de Privacidade" }),
        " e estou ciente de que o Grupo OSSI tratará os dados informados para analisar meu projeto, entrar em contato e preparar uma proposta."])]);
    sec.appendChild(cons);
    els.erroConsent = el("div", { class: "erro-msg", role: "alert", hidden: true, text: "Para enviar, confirme que leu a Política de Privacidade." });
    sec.appendChild(els.erroConsent);
    els.btnEnviar = el("button", { type: "button", class: "btn btn-primario btn-bloco", text: "Enviar briefing" });
    els.btnEnviar.addEventListener("click", pedirConfirmacao);
    sec.appendChild(el("div", { class: "hero-acoes" }, [els.btnEnviar]));
    return sec;
  }

  function textoResposta(q, v) {
    if (q.type === "choice" || q.type === "multi") {
      var lista = Array.isArray(v) ? v : [v];
      return lista.map(function (x) { var o = (q.options || []).filter(function (o) { return o.value === x; })[0]; return o ? o.label : x; }).join("; ");
    }
    if (q.type === "date" && v) { var p = v.split("-"); return p.length === 3 ? p[2] + "/" + p[1] + "/" + p[0] : v; }
    if (q.type === "cpf") { var d = V.digitos(v); return d.length === 11 ? "***." + d.slice(3, 6) + "." + d.slice(6, 9) + "-**" : v; }
    return String(v);
  }

  function renderRevisao() {
    var box = els.revConteudo; box.innerHTML = "";
    etapasVisiveis().forEach(function (s) {
      if (s.id === "revisao") return;
      var bloco = el("section", { class: "rev-etapa" });
      var ed = el("button", { type: "button", class: "btn-link", text: "Editar", "aria-label": "Editar " + s.title });
      ed.addEventListener("click", function () { vindoDaRevisao = true; irPara(s.id); });
      bloco.appendChild(el("header", {}, [el("h3", { text: s.title }), ed]));
      var dl = el("dl"), semResp = [];
      s.questions.forEach(function (q) {
        if (!perguntaVisivel(q)) return;
        var v = estado.respostas[q.id];
        if (q.type === "files") {
          if (arquivos.length) { dl.appendChild(el("dt", { text: q.label })); dl.appendChild(el("dd", { text: arquivos.map(function (f) { return f.name + " (" + fmtBytes(f.size) + ")"; }).join("\n") })); }
          else semResp.push(q.label);
          return;
        }
        var det = q.detail ? String(estado.respostas[q.id + "__detalhe"] || "").trim() : "";
        if (vazio(v) && !det) { semResp.push(q.label); return; }
        dl.appendChild(el("dt", { text: q.label }));
        var txt = vazio(v) ? "" : textoResposta(q, v);
        if (det) txt += (txt ? "\n" : "") + "Detalhes: " + det;
        dl.appendChild(el("dd", { text: txt }));
      });
      if (dl.childNodes.length) bloco.appendChild(dl);
      else bloco.appendChild(el("p", { class: "rev-resumo-vazio", text: "Nenhuma resposta nesta etapa (tudo bem, as perguntas são opcionais)." }));
      if (semResp.length && dl.childNodes.length) {
        var d = el("details", { class: "rev-resumo-vazio" }, [el("summary", { text: semResp.length + (semResp.length === 1 ? " pergunta sem resposta" : " perguntas sem resposta") })]);
        var ul = el("ul"); semResp.forEach(function (t) { ul.appendChild(el("li", { text: t })); }); d.appendChild(ul);
        bloco.appendChild(d);
      }
      box.appendChild(bloco);
    });
  }

  /* ---------------- modais ---------------- */
  function modal(titulo, conteudo, acoes) {
    var anterior = document.activeElement;
    var fundo = el("div", { class: "modal-fundo" });
    var m = el("div", { class: "modal", role: "dialog", "aria-modal": "true", "aria-labelledby": "modal-t" });
    m.appendChild(el("h2", { id: "modal-t", text: titulo }));
    (Array.isArray(conteudo) ? conteudo : [conteudo]).forEach(function (c) { if (c) m.appendChild(typeof c === "string" ? el("p", { text: c }) : c); });
    var barra = el("div", { class: "modal-acoes" });
    function fechar() { fundo.remove(); document.removeEventListener("keydown", esc); if (anterior && anterior.focus) anterior.focus(); }
    function esc(e) { if (e.key === "Escape" && !fundo.dataset.travado) fechar(); }
    acoes.forEach(function (a) {
      var b = el("button", { type: "button", class: "btn " + (a.primario ? "btn-primario" : "btn-secundario"), text: a.texto });
      b.addEventListener("click", function () { if (a.acao) a.acao(fechar, b); else fechar(); });
      barra.appendChild(b);
    });
    m.appendChild(barra);
    fundo.appendChild(m);
    document.body.appendChild(fundo);
    document.addEventListener("keydown", esc);
    var foco = barra.querySelector(".btn-secundario") || barra.querySelector("button"); foco.focus();
    return { fundo: fundo, modal: m, fechar: fechar, barra: barra };
  }
  function confirmar(titulo, texto, rotuloOk, aoConfirmar) {
    modal(titulo, texto, [{ texto: "Cancelar" }, { texto: rotuloOk, primario: true, acao: function (fechar) { fechar(); aoConfirmar(); } }]);
  }

  /* ---------------- envio ---------------- */
  function pedirConfirmacao() {
    if (!validarIdentificacao(true)) return;
    var cons = document.getElementById("f-consentimento");
    if (!cons.checked) { els.erroConsent.hidden = false; cons.focus(); return; }
    els.erroConsent.hidden = true;
    var respondidas = Object.keys(perguntas).filter(function (id) { return perguntaVisivel(perguntas[id]) && !vazio(estado.respostas[id]) && OBRIGATORIAS.indexOf(id) === -1; }).length;
    modal("Confirmar envio do briefing?", [
      "Depois de enviado, o briefing não poderá ser alterado por aqui. Se quiser complementar algo, basta falar com nossa equipe informando o número da solicitação.",
      el("ul", {}, [
        el("li", { text: "Solicitante: " + estado.respostas.nome }),
        el("li", { text: "E-mail: " + estado.respostas.email }),
        el("li", { text: "Perguntas respondidas (além da identificação): " + respondidas }),
        el("li", { text: "Arquivos anexados: " + arquivos.length })])
    ], [
      { texto: "Revisar mais" },
      { texto: "Sim, enviar", primario: true, acao: function (fechar, btn) { enviar(fechar, btn); } }
    ]);
  }

  function montarPayload() {
    var r = {};
    Object.keys(perguntas).forEach(function (id) {
      var q = perguntas[id];
      if (q.type === "files" || !perguntaVisivel(q)) return;
      if (!vazio(estado.respostas[id])) r[id] = estado.respostas[id];
      if (q.detail && !vazio(estado.respostas[id + "__detalhe"])) r[id + "__detalhe"] = estado.respostas[id + "__detalhe"];
    });
    return { versao: schema.version, respostas: r };
  }

  function enviar(fecharModal, btn) {
    var m = btn.closest(".modal");
    m.parentNode.dataset.travado = "1";
    m.querySelectorAll("button").forEach(function (b) { b.disabled = true; });
    btn.textContent = "Enviando…";
    var barra = el("span"); m.appendChild(el("div", { class: "enviando-barra" }, [barra]));
    var status = el("p", { class: "dica-campo", role: "status", text: "Preparando envio seguro…" }); m.appendChild(status);

    function falha(msg) {
      delete m.parentNode.dataset.travado;
      status.textContent = ""; m.appendChild(el("div", { class: "aviso aviso-erro", role: "alert", text: msg }));
      m.querySelectorAll("button").forEach(function (b) { b.disabled = false; });
      btn.textContent = "Tentar novamente";
    }

    fetch(CFG.api.token, { credentials: "same-origin", cache: "no-store" })
      .then(function (r) { if (!r.ok) throw new Error("token"); return r.json(); })
      .then(function (tk) {
        var fd = new FormData();
        fd.append("token", tk.token);
        fd.append("website", document.getElementById("f-website").value);
        fd.append("consentimento", "1");
        fd.append("payload", JSON.stringify(montarPayload()));
        arquivos.forEach(function (f) { fd.append("anexos[]", f, f.name); });
        var xhr = new XMLHttpRequest();
        xhr.open("POST", CFG.api.enviar, true);
        xhr.withCredentials = true;
        xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");
        xhr.upload.onprogress = function (e) {
          if (e.lengthComputable) { var p = Math.round(e.loaded / e.total * 100); barra.style.width = p + "%"; status.textContent = "Enviando… " + p + "%"; }
        };
        xhr.onerror = function () { falha("Não foi possível conectar ao servidor. Verifique sua internet e tente novamente. Suas respostas continuam salvas neste aparelho."); };
        xhr.onload = function () {
          var resp = null; try { resp = JSON.parse(xhr.responseText); } catch (e) { /* resposta inválida */ }
          if (xhr.status >= 200 && xhr.status < 300 && resp && resp.ok) { fecharModal(); sucesso(resp.id); return; }
          if (resp && resp.erros) {
            Object.keys(resp.erros).forEach(function (id) { mostrarErro(id, resp.erros[id]); });
            var ids = Object.keys(resp.erros);
            if (ids.some(function (id) { return OBRIGATORIAS.indexOf(id) !== -1; })) {
              fecharModal(); irPara("solicitante"); return;
            }
          }
          falha((resp && resp.mensagem) || "O servidor não conseguiu receber o briefing (código " + xhr.status + "). Tente novamente em instantes.");
        };
        xhr.send(fd);
      })
      .catch(function () { falha("Não foi possível iniciar o envio seguro. Verifique sua internet e tente novamente."); });
  }

  function sucesso(id) {
    apagarRascunho(); arquivos = [];
    app.innerHTML = "";
    var p = el("section", { class: "painel sucesso", "aria-labelledby": "t-sucesso" });
    p.appendChild(el("div", { class: "icone-ok", "aria-hidden": "true", html: '<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>' }));
    p.appendChild(el("h1", { id: "t-sucesso", tabindex: "-1", text: "Obrigado por apresentar seu projeto ao Grupo OSSI!" }));
    p.appendChild(el("p", { text: "Recebemos suas informações. Nossa equipe irá analisar sua solicitação e entrará em contato para dar continuidade ao entendimento do projeto e à elaboração de uma proposta." }));
    p.appendChild(el("p", { text: "Número da sua solicitação:" }));
    p.appendChild(el("div", { class: "protocolo", text: id }));
    p.appendChild(el("p", { class: "dica-campo", text: "Anote este número. Ele ajuda a localizar seu projeto quando falar com nossa equipe." }));
    p.appendChild(el("a", { class: "btn btn-primario", href: "index.html", text: "Voltar à página inicial" }));
    app.appendChild(p);
    window.scrollTo(0, 0);
    p.querySelector("h1").focus();
  }

  window.addEventListener("beforeunload", function (e) {
    if (arquivos.length && estado.iniciado) { e.preventDefault(); e.returnValue = ""; }
  });

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", iniciar); else iniciar();
})();
