/* Pepe Payá · rediseño «La barra y la mesa»: piezas propias de la portada y barra del móvil */
(function () {
  "use strict";
  var RAIZ = document.documentElement.getAttribute("data-raiz") || "";
  function esc(t) { return String(t == null ? "" : t).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }

  /* La bodega: zonas de los vinos de la carta, con sus uvas */
  var zonas = document.getElementById("zonas");
  if (zonas && window.fetch) {
    fetch(RAIZ + "data/vinos.json", { cache: "no-cache" }).then(function (r) { return r.json(); }).then(function (V) {
      var mapa = {}, orden = [];
      (V.secciones || []).forEach(function (s) {
        (s.vinos || []).forEach(function (v) {
          if (v.disponible === false || !v.zona) return;
          var z = v.zona.replace(/^D\.?O\.?(Ca)?\.?\s*/i, "");
          if (!mapa[z]) { mapa[z] = { uvas: [], tipos: [] }; orden.push(z); }
          if (v.uva && mapa[z].uvas.indexOf(v.uva) < 0) mapa[z].uvas.push(v.uva);
          if (mapa[z].tipos.indexOf(s.nombre) < 0) mapa[z].tipos.push(s.nombre);
        });
      });
      if (!orden.length) return;
      zonas.innerHTML = orden.slice(0, 8).map(function (z) {
        return '<li><span class="zona-nombre">' + esc(z) + '</span><span class="zona-uvas">' +
          esc(mapa[z].uvas.join(", ") || mapa[z].tipos.join(", ")) + "</span></li>";
      }).join("");
    }).catch(function () {});
  }

  /* Barra del móvil: en la portada aparece cuando la cabecera grande ya no se ve */
  var barra = document.querySelector(".barra-movil");
  var hero = document.querySelector(".casa-hero");
  if (barra) {
    document.body.classList.add("con-barra");
    if (hero && "IntersectionObserver" in window) {
      barra.classList.add("escondida");
      new IntersectionObserver(function (e) {
        barra.classList.toggle("escondida", e[0].isIntersecting);
      }, { rootMargin: "0px 0px -40% 0px" }).observe(hero);
    }
  }
})();

/* Vídeo de portada: aparece cuando hay imagen; se pausa fuera de pantalla */
(function () {
  var v = document.getElementById("video-portada"); if (!v) return;
  var mostrar = function () { v.classList.add("listo"); };
  if (v.readyState >= 2) mostrar(); else v.addEventListener("loadeddata", mostrar);
  if ("IntersectionObserver" in window) new IntersectionObserver(function (e) {
    if (e[0].isIntersecting) { var p = v.play(); if (p && p.catch) p.catch(function () {}); } else v.pause();
  }).observe(v);
})();
