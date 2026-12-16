/* GRUPO OSSI — máscaras e validações (CPF, telefone, e-mail, links)
   As mesmas regras são repetidas no servidor (api/lib/Validator.php). */
(function (global) {
  "use strict";

  function digitos(v) { return String(v || "").replace(/\D/g, ""); }

  function cpfValido(valor) {
    var c = digitos(valor);
    if (c.length !== 11 || /^(\d)\1{10}$/.test(c)) return false;
    for (var t = 9; t < 11; t++) {
      var soma = 0;
      for (var i = 0; i < t; i++) soma += parseInt(c.charAt(i), 10) * (t + 1 - i);
      var dv = ((soma * 10) % 11) % 10;
      if (dv !== parseInt(c.charAt(t), 10)) return false;
    }
    return true;
  }

  function mascaraCPF(v) {
    var d = digitos(v).slice(0, 11);
    if (d.length > 9) return d.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/, "$1.$2.$3-$4");
    if (d.length > 6) return d.replace(/(\d{3})(\d{3})(\d{1,3})/, "$1.$2.$3");
    if (d.length > 3) return d.replace(/(\d{3})(\d{1,3})/, "$1.$2");
    return d;
  }

  function mascaraTelefone(v) {
    var d = digitos(v);
    // remove DDI 55 se colado com ele (ex.: +55 21 9...)
    if (d.length > 11 && d.indexOf("55") === 0) d = d.slice(2);
    d = d.slice(0, 11);
    if (d.length === 0) return "";
    if (d.length <= 2) return "(" + d;
    if (d.length <= 6) return "(" + d.slice(0, 2) + ") " + d.slice(2);
    if (d.length <= 10) return "(" + d.slice(0, 2) + ") " + d.slice(2, 6) + "-" + d.slice(6);
    return "(" + d.slice(0, 2) + ") " + d.slice(2, 7) + "-" + d.slice(7);
  }

  function telefoneValido(v) {
    var d = digitos(v);
    if (d.length !== 10 && d.length !== 11) return false;
    var ddd = parseInt(d.slice(0, 2), 10);
    if (ddd < 11 || ddd > 99 || d.charAt(0) === "0" || d.charAt(1) === "0") return false;
    if (d.length === 11 && d.charAt(2) !== "9") return false; // celular com 11 dígitos começa com 9
    if (/^(\d)\1+$/.test(d.slice(2))) return false;
    return true;
  }

  function emailValido(v) {
    var s = String(v || "").trim();
    if (s.length > 160) return false;
    return /^[^\s@"'<>(),;:\\]+@[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*\.[A-Za-z]{2,}$/.test(s);
  }

  function nomeValido(v) {
    var s = String(v || "").trim().replace(/\s+/g, " ");
    if (s.length < 5 || s.length > 120) return false;
    if (/[0-9<>{}[\]\\/@#$%^*=+_|~`]/.test(s)) return false;
    return s.split(" ").filter(function (p) { return p.length >= 1; }).length >= 2;
  }

  /** Recebe texto com um link por linha e devolve {validos:[], invalidos:[]} */
  function analisarLinks(texto) {
    var validos = [], invalidos = [];
    String(texto || "").split(/[\r\n]+/).map(function (l) { return l.trim(); }).filter(Boolean).forEach(function (l) {
      var url = l;
      if (!/^https?:\/\//i.test(url) && /^[\w-]+(\.[\w-]+)+/.test(url)) url = "https://" + url;
      try {
        var u = new URL(url);
        if ((u.protocol === "http:" || u.protocol === "https:") && u.hostname.indexOf(".") > 0) validos.push(u.href);
        else invalidos.push(l);
      } catch (e) { invalidos.push(l); }
    });
    return { validos: validos, invalidos: invalidos };
  }

  global.OSSIValid = {
    digitos: digitos, cpfValido: cpfValido, mascaraCPF: mascaraCPF,
    mascaraTelefone: mascaraTelefone, telefoneValido: telefoneValido,
    emailValido: emailValido, nomeValido: nomeValido, analisarLinks: analisarLinks
  };
})(window);
