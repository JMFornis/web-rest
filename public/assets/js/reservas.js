/* Pepe Payá · formulario de reservas: muestra solo las horas libres del día elegido */
(function () {
  "use strict";
  var fecha = document.getElementById("fecha"), personas = document.getElementById("personas"),
      hora = document.getElementById("hora"), ayuda = document.getElementById("ayuda-hora");
  if (!fecha || !hora) return;
  var RAIZ = document.documentElement.getAttribute("data-raiz") || "";
  var form = fecha.form;
  function zona() { var z = form && form.querySelector('input[name="zona"]:checked, select[name="zona"]'); return z ? z.value : ""; }
  var ficha = form && form.querySelector('input[name="r"]');

  function actualizar() {
    var elegida = hora.value || hora.getAttribute("data-elegida") || "";
    if (!fecha.value) { hora.disabled = true; ayuda.textContent = "Elige primero el día."; return; }
    ayuda.textContent = "Buscando horas libres…";
    fetch(RAIZ + "api/horas.php?fecha=" + encodeURIComponent(fecha.value) + "&personas=" + encodeURIComponent(personas.value) + "&zona=" + encodeURIComponent(zona()) + (ficha ? "&r=" + encodeURIComponent(ficha.value) : ""), { cache: "no-store" })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        hora.innerHTML = "";
        var vacia = document.createElement("option"); vacia.value = ""; vacia.textContent = "Elige hora"; hora.appendChild(vacia);
        (d.horas || []).forEach(function (h) {
          var o = document.createElement("option");
          o.value = h.hora; o.textContent = h.hora + (h.libre ? "" : " (completo)"); o.disabled = !h.libre;
          if (h.libre && h.hora === elegida) o.selected = true;
          hora.appendChild(o);
        });
        hora.disabled = !(d.horas || []).some(function (h) { return h.libre; });
        ayuda.textContent = d.mensaje || "";
      })
      .catch(function () { hora.disabled = false; ayuda.textContent = ""; });
  }
  fecha.addEventListener("change", actualizar);
  personas.addEventListener("change", actualizar);
  if (form) form.querySelectorAll('[name="zona"]').forEach(function (z) { z.addEventListener("change", actualizar); });
  actualizar();
})();
