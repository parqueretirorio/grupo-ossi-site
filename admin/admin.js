/* Painel Grupo OSSI */
document.addEventListener("submit", function (e) {
  var msg = e.target.getAttribute("data-confirmar");
  if (msg && !window.confirm(msg)) e.preventDefault();
});
document.addEventListener("click", function (e) {
  if (e.target.closest("[data-imprimir]")) window.print();
});
