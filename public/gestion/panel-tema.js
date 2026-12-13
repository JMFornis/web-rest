/* Pepe Payá · modo claro / oscuro del panel. Se carga en <head> para que no haya parpadeo.
   Sin elección guardada, sigue el modo del móvil u ordenador. La elección se guarda en este aparato. */
(function () {
  "use strict";
  var raiz = document.documentElement, CLAVE = "pp-panel-tema";
  function sistemaOscuro() { return window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches; }
  function guardado() { try { return localStorage.getItem(CLAVE); } catch (e) { return null; } }
  function aplicar(t) { raiz.setAttribute("data-tema", t); }
  aplicar(guardado() || (sistemaOscuro() ? "oscuro" : "claro"));
  document.addEventListener("DOMContentLoaded", function () {
    // Calendario: al cambiar de mes la página vuelve al calendario (iPad en vertical). Igual que El Cotarro, aquí en JS
    var cal = document.querySelector(".calendario");
    if (cal) {
      cal.id = "calendario"; cal.style.scrollMarginTop = "72px";
      cal.querySelectorAll(".cal-cab a").forEach(function (a) { a.href = a.href.split("#")[0] + "#calendario"; });
      if (location.hash === "#calendario") cal.scrollIntoView();
    }
    var b = document.getElementById("cambiar-tema");
    if (!b) return;
    function etiqueta() { b.setAttribute("aria-label", raiz.getAttribute("data-tema") === "oscuro" ? "Cambiar a modo claro" : "Cambiar a modo oscuro"); }
    etiqueta();
    b.addEventListener("click", function () {
      var t = raiz.getAttribute("data-tema") === "oscuro" ? "claro" : "oscuro";
      aplicar(t); etiqueta();
      try { localStorage.setItem(CLAVE, t); } catch (e) {}
    });
  });
})();
