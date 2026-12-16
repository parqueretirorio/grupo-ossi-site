/* GRUPO OSSI — scripts comuns (menu e dados de contato configuráveis) */
(function () {
  "use strict";
  var cfg = window.OSSI_CONFIG || {};

  function get(path) {
    return path.split(".").reduce(function (o, k) { return o && o[k] !== undefined ? o[k] : ""; }, cfg);
  }

  // Menu móvel
  var toggle = document.querySelector(".menu-toggle");
  var nav = document.getElementById("nav-principal");
  if (toggle && nav) {
    toggle.addEventListener("click", function () {
      var aberto = nav.classList.toggle("aberto");
      toggle.setAttribute("aria-expanded", aberto ? "true" : "false");
    });
    nav.addEventListener("click", function (e) {
      if (e.target.closest("a")) { nav.classList.remove("aberto"); toggle.setAttribute("aria-expanded", "false"); }
    });
  }

  // Preenche textos a partir da configuração
  document.querySelectorAll("[data-config]").forEach(function (el) {
    var v = String(get(el.getAttribute("data-config")) || "");
    if (v) { el.textContent = v; el.classList.remove("pendente"); }
    else if (el.hasAttribute("data-pendente")) { el.textContent = el.getAttribute("data-pendente"); el.classList.add("pendente"); }
  });
  // Esconde blocos cujo dado não foi configurado
  document.querySelectorAll("[data-config-show]").forEach(function (el) {
    var ok = el.getAttribute("data-config-show").split(",").some(function (p) { return !!get(p.trim()); });
    el.hidden = !ok;
  });
  // Links de contato
  document.querySelectorAll("[data-config-href]").forEach(function (el) {
    var tipo = el.getAttribute("data-config-href");
    if (tipo === "email" && get("empresa.email")) el.href = "mailto:" + get("empresa.email");
    if (tipo === "whatsapp" && get("empresa.whatsapp")) el.href = "https://wa.me/" + String(get("empresa.whatsapp")).replace(/\D/g, "");
    if (tipo === "encarregado" && get("empresa.encarregadoEmail")) el.href = "mailto:" + get("empresa.encarregadoEmail");
  });
  document.querySelectorAll("[data-ano]").forEach(function (el) { el.textContent = new Date().getFullYear(); });
})();
