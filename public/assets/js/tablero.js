/* Pepe Payá · portada «Pizarra»: la pizarra de la barra se rellena con los datos del panel */
(function () {
  "use strict";
  var RAIZ = document.documentElement.getAttribute("data-raiz") || "";
  if (!window.fetch || !document.getElementById("tablero-platos")) return;
  function esc(t) { return String(t == null ? "" : t).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }
  function cargar(n) { return fetch(RAIZ + "data/" + n + ".json", { cache: "no-cache" }).then(function (r) { if (!r.ok) throw r; return r.json(); }); }
  function fila(nombre, precio, desc) {
    return "<li><span class=\"t-nombre\">" + esc(nombre) + "</span>" + (precio ? "<span class=\"t-precio\">" + esc(precio) + "</span>" : "") +
      (desc ? "<span class=\"t-desc\">" + esc(desc) + "</span>" : "") + "</li>";
  }

  var fecha = document.getElementById("tablero-fecha");
  try { var f = new Date().toLocaleDateString("es-ES", { weekday: "long", day: "numeric", month: "long" }); fecha.textContent = f.charAt(0).toUpperCase() + f.slice(1); } catch (e) {}

  cargar("sugerencias").then(function (S) {
    var platos = (S.platos || []).filter(function (p) { return p.disponible !== false && p.nombre; });
    var grupo = document.getElementById("grupo-platos");
    if (!S.activo || !platos.length) return;
    grupo.hidden = false;
    document.getElementById("tablero-platos").innerHTML = platos.slice(0, 4).map(function (p) {
      return fila(p.nombre.trim(), p.precio, p.descripcion);
    }).join("");
  }).catch(function () {});

  cargar("vinos").then(function (V) {
    var secs = (V.secciones || []).map(function (s) { return (s.vinos || []).filter(function (v) { return v.disponible !== false && v.nombre; }); });
    var elegidos = [], vistos = {};
    function meter(v) { var k = v.nombre.toLowerCase(); if (vistos[k] || elegidos.length >= 3) return; vistos[k] = 1; elegidos.push(v); }
    secs.forEach(function (l) { l.forEach(function (v) { if (v.destacado) meter(v); }); });
    for (var i = 0; elegidos.length < 3 && i < 20; i++) secs.forEach(function (l) { if (l[i]) meter(l[i]); });
    if (!elegidos.length) return;
    document.getElementById("tablero-vinos").innerHTML = elegidos.map(function (v) {
      var zona = (v.zona || "").replace(/^D\.?O\.?(Ca)?\.?\s*/i, "");
      var uva = v.uva && v.uva.toLowerCase() !== v.nombre.toLowerCase() ? v.uva : "";
      return fila(v.nombre, v.precio_copa ? v.precio_copa + " la copa" : "", [zona, uva].filter(Boolean).join(" · "));
    }).join("");
  }).catch(function () {});

  cargar("promociones").then(function (P) {
    var hoy = new Date().toISOString().slice(0, 10);
    var p = (P.promociones || []).filter(function (x) {
      return x.activa !== false && x.titulo && (!x.desde || x.desde <= hoy) && (!x.hasta || x.hasta >= hoy);
    })[0];
    if (!p) return;
    var el = document.getElementById("tablero-promo");
    el.innerHTML = "<strong>" + esc(p.titulo) + ".</strong> " + esc(p.texto);
    el.classList.remove("oculto");
  }).catch(function () {});
})();
