/* =========================================================
   GRUPO OSSI — Sistema de ajuda contextual
   - Ícone (?) em cada pergunta: clique/toque abre a ajuda na hora.
   - Computador: cursor parado sobre a área da pergunta por 5 s abre a ajuda.
   - Celular/tablet: toque prolongado de 5 s no título da pergunta ou na opção.
   Marcação esperada:
     <div data-help-area="CHAVE"> … <button class="help-btn" data-help="CHAVE"> … </div>
     Elementos com [data-longpress] aceitam o toque prolongado.
   ========================================================= */
(function (global) {
  "use strict";

  var ATRASO = 5000;          // 5 segundos (exigência do projeto)
  var TOLERANCIA_MOV = 12;    // px que o dedo pode se mover durante o toque prolongado
  var lookup = function () { return null; };

  var pop, fundo, aberto = null; // {key, btn, via, area}
  var hover = { area: null, timer: null, btn: null };
  var dispensadas = new WeakSet(); // áreas cujo balão foi fechado sem o cursor sair delas
  var toque = { timer: null, x: 0, y: 0, btn: null };
  var suprimirClique = false;

  function ehFolha() {
    return global.matchMedia && global.matchMedia("(max-width: 699px), (pointer: coarse)").matches;
  }

  function criarElementos() {
    pop = document.createElement("div");
    pop.id = "help-pop";
    pop.className = "help-pop";
    pop.setAttribute("role", "dialog");
    pop.setAttribute("aria-labelledby", "help-pop-titulo");
    pop.hidden = true;
    pop.innerHTML = '<button type="button" class="help-fechar" aria-label="Fechar ajuda">×</button>' +
      '<h3 id="help-pop-titulo"></h3><dl></dl>';
    fundo = document.createElement("div");
    fundo.className = "help-fundo";
    fundo.hidden = true;
    document.body.appendChild(fundo);
    document.body.appendChild(pop);
    pop.querySelector(".help-fechar").addEventListener("click", function () { fechar(true); });
    fundo.addEventListener("click", function () { fechar(true); });
  }

  function botaoDaArea(area) {
    if (!area) return null;
    var key = area.getAttribute("data-help-area");
    return area.querySelector('.help-btn[data-help="' + cssEsc(key) + '"]');
  }
  function cssEsc(s) { return global.CSS && CSS.escape ? CSS.escape(s) : String(s).replace(/"/g, '\\"'); }

  function preencher(info) {
    pop.querySelector("h3").textContent = info.title || "Ajuda";
    var dl = pop.querySelector("dl");
    dl.innerHTML = "";
    [["meaning", "O que significa"], ["why", "Por que é importante"], ["how", "Como responder"], ["example", "Exemplo"]].forEach(function (p) {
      if (!info[p[0]]) return;
      var dt = document.createElement("dt"); dt.textContent = p[1];
      var dd = document.createElement("dd"); dd.textContent = info[p[0]];
      dl.appendChild(dt); dl.appendChild(dd);
    });
  }

  function posicionar(btn) {
    if (!aberto) return;
    if (ehFolha()) { pop.classList.add("folha"); pop.style.left = ""; pop.style.top = ""; return; }
    pop.classList.remove("folha");
    var r = btn.getBoundingClientRect();
    var w = pop.offsetWidth, h = pop.offsetHeight;
    var vw = document.documentElement.clientWidth, vh = global.innerHeight;
    var left = Math.min(Math.max(12, r.right - w), vw - w - 12);
    var top = r.bottom + 8;
    if (top + h > vh - 12 && r.top - h - 8 > 12) top = r.top - h - 8;
    top = Math.max(12, Math.min(top, vh - h - 12));
    pop.style.left = left + "px";
    pop.style.top = top + "px";
  }

  function abrir(key, btn, via, area) {
    var info = lookup(key);
    if (!info) return;
    if (aberto && aberto.btn && aberto.btn !== btn) aberto.btn.setAttribute("aria-expanded", "false");
    preencher(info);
    aberto = { key: key, btn: btn, via: via, area: area || (btn && btn.closest("[data-help-area]")) };
    pop.hidden = false;
    var folha = ehFolha();
    fundo.hidden = !folha;
    if (btn) btn.setAttribute("aria-expanded", "true");
    posicionar(btn);
    pararAnel();
    if (via === "click" || via === "longpress") {
      pop.querySelector(".help-fechar").focus({ preventScroll: true });
    }
  }

  function fechar(devolverFoco) {
    if (!aberto) return;
    var btn = aberto.btn, area = aberto.area;
    if (aberto.via === "hover" && area) dispensadas.add(area);
    if (btn) btn.setAttribute("aria-expanded", "false");
    pop.hidden = true; fundo.hidden = true;
    aberto = null;
    if (devolverFoco && btn && document.contains(btn)) btn.focus({ preventScroll: true });
  }

  function iniciarAnel(btn) {
    if (!btn) return;
    btn.style.setProperty("--help-delay", ATRASO + "ms");
    btn.classList.remove("carregando");
    void btn.offsetWidth; // reinicia a animação
    btn.classList.add("carregando");
  }
  function pararAnel() {
    document.querySelectorAll(".help-btn.carregando").forEach(function (b) { b.classList.remove("carregando"); });
  }

  /* ---------- Computador: cursor parado por 5 s ---------- */
  function cancelarHover() {
    clearTimeout(hover.timer); hover.timer = null;
    if (hover.btn) hover.btn.classList.remove("carregando");
    hover.btn = null;
  }

  function aoPassarMouse(e) {
    if (e.pointerType && e.pointerType !== "mouse") return;
    var t = e.target;
    if (pop.contains(t)) return;
    var area = t.closest ? t.closest("[data-help-area]") : null;

    // Balão aberto por permanência fecha quando o cursor sai da área de origem
    if (aberto && aberto.via === "hover" && aberto.area && !aberto.area.contains(t)) fechar(false);

    if (area === hover.area) return;
    // saiu de uma área: ela volta a poder exibir ajuda
    if (hover.area && (!area || !hover.area.contains(area))) dispensadas.delete(hover.area);
    cancelarHover();
    hover.area = area;
    if (!area || dispensadas.has(area)) return;
    if (aberto && aberto.area === area) return;
    var btn = botaoDaArea(area);
    if (!btn) return;
    hover.btn = btn;
    iniciarAnel(btn);
    hover.timer = setTimeout(function () {
      hover.timer = null;
      abrir(area.getAttribute("data-help-area"), btn, "hover", area);
    }, ATRASO);
  }

  function aoSairDoDocumento(e) {
    if (!e.relatedTarget) { cancelarHover(); hover.area = null; }
  }

  /* ---------- Toque prolongado de 5 s ---------- */
  function cancelarToque() {
    clearTimeout(toque.timer); toque.timer = null;
    if (toque.btn) toque.btn.classList.remove("carregando");
    toque.btn = null;
  }

  function aoTocar(e) {
    if (e.pointerType === "mouse") return;
    if (e.target.closest(".help-btn")) return; // o ícone já abre ao tocar
    var lp = e.target.closest("[data-longpress]");
    if (!lp) return;
    var area = lp.closest("[data-help-area]");
    var btn = botaoDaArea(area);
    if (!btn) return;
    cancelarToque();
    toque.x = e.clientX; toque.y = e.clientY; toque.btn = btn;
    iniciarAnel(btn);
    toque.timer = setTimeout(function () {
      toque.timer = null;
      suprimirClique = true;
      setTimeout(function () { suprimirClique = false; }, 1200);
      if (navigator.vibrate) { try { navigator.vibrate(25); } catch (er) { /* opcional */ } }
      abrir(area.getAttribute("data-help-area"), btn, "longpress", area);
    }, ATRASO);
  }
  function aoMoverToque(e) {
    if (!toque.timer) return;
    if (Math.abs(e.clientX - toque.x) > TOLERANCIA_MOV || Math.abs(e.clientY - toque.y) > TOLERANCIA_MOV) cancelarToque();
  }

  /* ---------- Clique/toque no ícone ---------- */
  function aoClicar(e) {
    if (suprimirClique && e.target.closest("[data-longpress]")) {
      // evita que o toque prolongado marque/desmarque a opção
      e.preventDefault(); e.stopPropagation(); suprimirClique = false; return;
    }
    var btn = e.target.closest(".help-btn");
    if (btn) {
      e.preventDefault();
      cancelarHover(); cancelarToque();
      var key = btn.getAttribute("data-help");
      if (aberto && aberto.key === key && aberto.via !== "hover") { fechar(true); return; }
      abrir(key, btn, "click");
      return;
    }
    if (aberto && !pop.contains(e.target) && aberto.via !== "hover") fechar(false);
  }

  function aoTeclar(e) {
    if (e.key === "Escape" && aberto) { e.preventDefault(); fechar(true); }
  }

  function init(opcoes) {
    opcoes = opcoes || {};
    if (typeof opcoes.lookup === "function") lookup = opcoes.lookup;
    if (opcoes.atraso) ATRASO = opcoes.atraso;
    if (!pop) {
      criarElementos();
      document.addEventListener("pointerover", aoPassarMouse);
      document.addEventListener("pointerout", aoSairDoDocumento);
      document.addEventListener("pointerdown", aoTocar, { passive: true });
      document.addEventListener("pointermove", aoMoverToque, { passive: true });
      ["pointerup", "pointercancel"].forEach(function (ev) { document.addEventListener(ev, cancelarToque, { passive: true }); });
      document.addEventListener("contextmenu", function (e) { if (toque.timer && e.target.closest("[data-longpress]")) e.preventDefault(); });
      document.addEventListener("click", aoClicar, true);
      document.addEventListener("keydown", aoTeclar);
      global.addEventListener("resize", function () { if (aberto) posicionar(aberto.btn); });
      global.addEventListener("scroll", function () {
        if (!aberto) return;
        if (aberto.via === "hover") fechar(false); else posicionar(aberto.btn);
      }, { passive: true });
    }
  }

  /** Cria o botão (?) para uma chave de ajuda */
  function criarBotao(key, rotulo, mini) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "help-btn" + (mini ? " help-btn-mini" : "");
    b.setAttribute("data-help", key);
    b.setAttribute("aria-label", "Ajuda: " + rotulo);
    b.setAttribute("aria-expanded", "false");
    b.setAttribute("aria-controls", "help-pop");
    b.setAttribute("title", "Ajuda (toque no ícone ou mantenha o cursor sobre a pergunta por 5 segundos)");
    b.innerHTML = '<span class="help-ico" aria-hidden="true">?</span>' +
      '<svg class="help-anel" viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="18"/></svg>';
    if (mini) b.querySelector("circle").setAttribute("r", "16");
    return b;
  }

  global.OSSIHelp = { init: init, criarBotao: criarBotao, fechar: function () { fechar(false); } };
})(window);
