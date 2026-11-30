/* Pepe Payá · toda la web lee su contenido de /data/*.json
   (los edita el propietario desde el panel; no hace falta tocar este archivo). */
(function () {
  "use strict";

  var RAIZ = document.documentElement.getAttribute("data-raiz") || "";
  var pagina = document.body.getAttribute("data-pagina");

  function cargar(nombre) {
    return fetch(RAIZ + "data/" + nombre + ".json", { cache: "no-cache" })
      .then(function (r) { if (!r.ok) throw new Error(nombre); return r.json(); });
  }
  function esc(t) {
    return String(t == null ? "" : t).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }
  function $(sel) { return document.querySelector(sel); }
  function slug(t) {
    return String(t).toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g, "")
      .replace(/[^a-z0-9]+/g, "-").replace(/(^-|-$)/g, "");
  }
  // Seguridad: solo se aceptan enlaces http(s), tel: y mailto: (evita "javascript:" y similares)
  function enlaceSeguro(u) {
    u = String(u || "").trim();
    return /^(https:\/\/|http:\/\/|tel:|mailto:)/i.test(u) ? u : "";
  }
  function ruta(img) { // imágenes subidas desde el panel: "/img/..." o "img/..."
    img = String(img || "").trim();
    if (!img) return "";
    if (/^https:\/\//i.test(img)) return img;
    if (!/^\/?img\/[\w\-./ %]+$/i.test(img) || img.indexOf("..") >= 0) return ""; // solo imágenes propias
    return RAIZ + img.replace(/^\//, "");
  }
  function hoy() { var d = new Date(); return d.toISOString().slice(0, 10); }
  function promoVigente(p) {
    if (!p.activa) return false;
    var h = hoy();
    if (p.desde && h < p.desde) return false;
    if (p.hasta && h > p.hasta) return false;
    return true;
  }
  function fechaBonita(f) {
    if (!f) return "";
    var d = new Date(f + "T12:00:00");
    return d.toLocaleDateString("es-ES", { day: "numeric", month: "long" });
  }

  /* ---------- Menú móvil ---------- */
  var boton = $(".btn-menu"), menu = $(".menu");
  if (boton && menu) boton.addEventListener("click", function () {
    var abierto = menu.classList.toggle("abierto");
    boton.setAttribute("aria-expanded", abierto);
  });

  /* ---------- Datos del local (pie, contacto, inicio) ---------- */
  cargar("local").then(function (L) {
    var tel = L.telefono ? '<a href="tel:+34' + esc(L.telefono.replace(/\s/g, "")) + '">' + esc(L.telefono) + "</a>" : "";
    var redes = [];
    if (enlaceSeguro(L.instagram)) redes.push('<a href="' + esc(enlaceSeguro(L.instagram)) + '" target="_blank" rel="noopener noreferrer">Instagram</a>');
    if (enlaceSeguro(L.facebook)) redes.push('<a href="' + esc(enlaceSeguro(L.facebook)) + '" target="_blank" rel="noopener noreferrer">Facebook</a>');
    var horario = (L.horario || []).map(function (h) { return esc(h.dias) + ": " + esc(h.horas); }).join("<br>");
    var pie = $("#pie-datos");
    if (pie) pie.innerHTML =
      '<div><h3>' + esc(L.nombre) + '</h3><p>' + esc(L.direccion) + "<br>" + esc(L.cp_ciudad) + "</p></div>" +
      "<div><h3>Contacto</h3><p>" + tel + (L.email ? '<br><a href="mailto:' + esc(L.email) + '">' + esc(L.email) + "</a>" : "") +
      (redes.length ? "<br>" + redes.join(" · ") : "") + "</p></div>" +
      "<div><h3>Horario</h3><p>" + horario + "</p></div>";
    var anio = $("#anio"); if (anio) anio.textContent = new Date().getFullYear();

    document.querySelectorAll("[data-local]").forEach(function (el) {
      var k = el.getAttribute("data-local");
      if (L[k]) { el.textContent = L[k]; el.classList.remove("pendiente"); }
      else if (el.hasAttribute("data-pendiente")) { el.textContent = "[" + el.getAttribute("data-pendiente") + "]"; el.classList.add("pendiente"); }
    });
    document.querySelectorAll("[data-mail]").forEach(function (el) {
      var m = L.email_legal || L.email;
      if (m) { el.href = "mailto:" + m; el.textContent = m; el.classList.remove("pendiente"); }
      else { el.removeAttribute("href"); el.textContent = "[email de contacto]"; el.classList.add("pendiente"); }
    });
    document.querySelectorAll("[data-tel]").forEach(function (el) {
      if (L.telefono) el.href = "tel:+34" + L.telefono.replace(/\s/g, "");
    });
    var aviso = $("#aviso");
    if (aviso && L.aviso) { aviso.textContent = L.aviso; aviso.classList.remove("oculto"); }

    var hTabla = $("#tabla-horario");
    if (hTabla) hTabla.innerHTML = (L.horario || []).map(function (h) {
      return "<tr><td>" + esc(h.dias) + "</td><td>" + esc(h.horas) + "</td></tr>";
    }).join("");

    // Mapa: solo se carga (y solo entonces se conecta con OpenStreetMap) si el visitante lo pide
    var cajaMapa = $("#mapa");
    var la = +L.mapa_lat, lo = +L.mapa_lng;
    if (cajaMapa && isFinite(la) && isFinite(lo) && la && lo) {
      var btnMapa = cajaMapa.querySelector("button");
      if (btnMapa) btnMapa.addEventListener("click", function () {
        var d = 0.004, f = document.createElement("iframe");
        f.title = "Mapa de situación de " + (L.nombre || "Pepe Payá");
        f.referrerPolicy = "no-referrer";
        f.src = "https://www.openstreetmap.org/export/embed.html?bbox=" + (lo - d) + "%2C" + (la - d / 2) + "%2C" + (lo + d) + "%2C" + (la + d / 2) + "&layer=mapnik&marker=" + la + "%2C" + lo;
        cajaMapa.innerHTML = ""; cajaMapa.appendChild(f);
      });
    }
    var comoLlegar = $("#como-llegar");
    if (comoLlegar) comoLlegar.href = "https://www.google.com/maps/search/?api=1&query=" + encodeURIComponent(L.nombre + ", " + L.direccion + ", " + L.cp_ciudad);

    var res = $("#resenas");
    if (res) res.innerHTML = (L.resenas || []).slice(0, 6).map(function (r) {
      return '<blockquote class="tarjeta resena">“' + esc(r.texto) + "”<footer>— " + esc(r.autor) + "</footer></blockquote>";
    }).join("");
    var val = $("#valoracion"); if (val && L.valoracion) val.textContent = L.valoracion;

    var reservar = $("#btn-reservar");
    if (reservar && enlaceSeguro(L.reservas_url)) { reservar.href = enlaceSeguro(L.reservas_url); reservar.rel = "noopener noreferrer"; reservar.target = "_blank"; reservar.textContent = "Reservar mesa"; }

    if (ruta(L.foto_portada)) {
      var hero = $(".hero");
      if (hero) { hero.classList.add("con-foto"); hero.style.backgroundImage = 'url("' + encodeURI(ruta(L.foto_portada)) + '")'; }
    }
  }).catch(function () {});

  /* ---------- Sugerencias y promociones ---------- */
  function pintarSugerencias(destino) {
    return cargar("sugerencias").then(function (S) {
      var platos = (S.platos || []).filter(function (p) { return p.disponible !== false; });
      if (!S.activo || !platos.length) return;
      destino.innerHTML = '<div class="banda-sugerencias"><h3>' + esc(S.titulo || "Sugerencias") + "</h3>" +
        (S.texto ? '<p class="nota sub">' + esc(S.texto) + "</p>" : "") +
        platos.map(function (p) {
          return '<div class="plato"><span class="nombre">' + esc(p.nombre) + '</span><span class="precio">' + esc(p.precio) + "</span>" +
            (p.descripcion ? '<span class="desc">' + esc(p.descripcion) + "</span>" : "") + "</div>";
        }).join("") + "</div>";
      destino.classList.remove("oculto");
    }).catch(function () {});
  }
  function pintarPromos(destino, soloCarta) {
    return cargar("promociones").then(function (P) {
      var lista = (P.promociones || []).filter(promoVigente)
        .filter(function (p) { return !soloCarta || p.mostrar_en_carta; });
      if (!lista.length) return;
      destino.innerHTML = '<div class="rejilla">' + lista.map(function (p) {
        var f = p.hasta ? "Hasta el " + fechaBonita(p.hasta) : (p.desde ? "Desde el " + fechaBonita(p.desde) : "");
        return '<article class="promo">' + (p.imagen ? '<img src="' + esc(ruta(p.imagen)) + '" alt="" loading="lazy">' : "") +
          '<div class="cuerpo"><span class="ornamento">Promoción</span><h3>' + esc(p.titulo) + "</h3><p>" + esc(p.texto) + "</p>" +
          (f ? '<span class="fechas">' + esc(f) + "</span>" : "") + "</div></article>";
      }).join("") + "</div>";
      var sec = destino.closest("[data-si-hay]") || destino;
      sec.classList.remove("oculto");
    }).catch(function () {});
  }

  /* ---------- Galería ---------- */
  function pintarGaleria(destino, max) {
    return cargar("galeria").then(function (G) {
      var fotos = (G.fotos || []).filter(function (f) { return f.imagen; });
      if (max) fotos = fotos.slice(0, max);
      if (!fotos.length) {
        var huecos = ["El local", "Jamón ibérico", "Tablas de quesos", "Nuestra bodega", "Tostas", "Pulpo a feira"].slice(0, max || 6);
        destino.innerHTML = huecos.map(function (t) {
          return '<figure><div class="hueco-foto">' + t + "<br><small>(foto pendiente)</small></div></figure>";
        }).join("");
        return;
      }
      destino.innerHTML = fotos.map(function (f) {
        return '<figure><img src="' + esc(ruta(f.imagen)) + '" alt="' + esc(f.texto || "Pepe Payá") + '" loading="lazy">' +
          (f.texto ? "<figcaption>" + esc(f.texto) + "</figcaption>" : "") + "</figure>";
      }).join("");
      destino.addEventListener("click", function (e) {
        if (e.target.tagName !== "IMG") return;
        var v = document.createElement("div"), im = document.createElement("img");
        v.className = "visor"; v.setAttribute("role", "dialog"); v.setAttribute("aria-label", "Foto ampliada (pulsa para cerrar)");
        im.src = e.target.src; im.alt = e.target.alt; v.appendChild(im); v.tabIndex = -1;
        function cerrar() { v.remove(); document.removeEventListener("keydown", tecla); }
        function tecla(ev) { if (ev.key === "Escape") cerrar(); }
        v.addEventListener("click", cerrar); document.addEventListener("keydown", tecla);
        document.body.appendChild(v); v.focus();
      });
    }).catch(function () {});
  }

  /* ---------- Navegación por secciones (carta / vinos) ---------- */
  function navSecciones(secciones) {
    var nav = $("#nav-secciones");
    if (!nav) return;
    nav.innerHTML = secciones.map(function (s) {
      return '<a href="#' + slug(s.nombre) + '">' + esc(s.nombre) + "</a>";
    }).join("");
    var enlaces = nav.querySelectorAll("a");
    if (!("IntersectionObserver" in window)) return;
    var obs = new IntersectionObserver(function (entradas) {
      entradas.forEach(function (en) {
        if (!en.isIntersecting) return;
        enlaces.forEach(function (a) {
          var activo = a.getAttribute("href") === "#" + en.target.id;
          a.classList.toggle("activo", activo);
          if (activo) a.scrollIntoView({ block: "nearest", inline: "center" });
        });
      });
    }, { rootMargin: "-140px 0px -65% 0px" });
    document.querySelectorAll(".carta-seccion").forEach(function (s) { obs.observe(s); });
  }

  /* ---------- Carta de comida ---------- */
  function pintarCarta() {
    cargar("carta").then(function (C) {
      var secciones = (C.secciones || []).filter(function (s) { return (s.platos || []).length; });
      var alergenos = {};
      $("#carta").innerHTML = secciones.map(function (s) {
        return '<section class="carta-seccion" id="' + slug(s.nombre) + '"><h2>' + esc(s.nombre) + "</h2>" +
          (s.nota ? '<p class="nota texto-izq">' + esc(s.nota) + "</p>" : "") +
          s.platos.map(function (p) {
            (p.alergenos || []).forEach(function (a) { alergenos[a] = 1; });
            return '<div class="plato' + (p.disponible === false ? " agotado" : "") + '" data-alergenos="' + esc((p.alergenos || []).join("|")) + '">' +
              '<span class="nombre">' + esc(p.nombre) + '</span><span class="precio">' + esc(p.precio) + "</span>" +
              (p.descripcion ? '<span class="desc">' + esc(p.descripcion) + "</span>" : "") +
              '<span class="meta">' + (p.destacado ? '<span class="chip dest">Recomendado</span>' : "") +
              (p.alergenos || []).map(function (a) { return '<span class="chip">' + esc(a) + "</span>"; }).join("") + "</span></div>";
          }).join("") + "</section>";
      }).join("");
      var nota = $("#nota-carta"); if (nota && C.nota_alergenos) nota.textContent = C.nota_alergenos;
      navSecciones(secciones);

      // Filtro "sin ..." por alérgenos
      var lista = Object.keys(alergenos).sort();
      var cont = $("#filtro-opciones");
      if (cont && lista.length) {
        cont.innerHTML = lista.map(function (a) {
          return '<label><input type="checkbox" value="' + esc(a) + '">Sin ' + esc(a.toLowerCase()) + "</label>";
        }).join("");
        cont.addEventListener("change", function () {
          var fuera = [].map.call(cont.querySelectorAll("input:checked"), function (i) { return i.value; });
          document.querySelectorAll(".plato[data-alergenos]").forEach(function (el) {
            var tiene = el.getAttribute("data-alergenos").split("|");
            el.classList.toggle("oculto", fuera.some(function (f) { return tiene.indexOf(f) >= 0; }));
          });
        });
        $("#filtro").classList.remove("oculto");
      }
      if (location.hash) { var t = document.getElementById(location.hash.slice(1)); if (t) t.scrollIntoView(); }
    }).catch(function () { $("#carta").innerHTML = '<p class="nota">No se ha podido cargar la carta. Pregunte a nuestro personal.</p>'; });
  }

  /* ---------- Carta de vinos ---------- */
  function pintarVinos() {
    cargar("vinos").then(function (V) {
      var secciones = (V.secciones || []).filter(function (s) { return (s.vinos || []).length; });
      $("#carta").innerHTML = secciones.map(function (s) {
        return '<section class="carta-seccion" id="' + slug(s.nombre) + '"><h2>' + esc(s.nombre) + "</h2>" +
          s.vinos.map(function (v) {
            var sub = [v.bodega, v.zona, v.uva].filter(Boolean).map(esc).join(" · ");
            var precios = "";
            if (v.precio_copa) precios += "Copa <b>" + esc(v.precio_copa) + "</b><br>";
            if (v.precio_botella) precios += "Botella <b>" + esc(v.precio_botella) + "</b>";
            return '<div class="plato' + (v.disponible === false ? " agotado" : "") + '">' +
              '<span class="nombre">' + esc(v.nombre) + '</span><span class="precios-vino">' + precios + "</span>" +
              (sub ? '<span class="desc">' + sub + "</span>" : "") +
              (v.descripcion ? '<span class="desc"><em>' + esc(v.descripcion) + "</em></span>" : "") +
              (v.destacado ? '<span class="meta"><span class="chip dest">Recomendado</span></span>' : "") + "</div>";
          }).join("") + "</section>";
      }).join("");
      var nota = $("#nota-carta"); if (nota && V.nota) nota.textContent = V.nota;
      navSecciones(secciones);
    }).catch(function () { $("#carta").innerHTML = '<p class="nota">No se ha podido cargar la carta de vinos. Pregunte a nuestro personal.</p>'; });
  }

  document.querySelectorAll("[data-imprimir]").forEach(function (b) { b.addEventListener("click", function () { window.print(); }); });

  /* ---------- Arranque por página ---------- */
  if (pagina === "inicio") {
    pintarSugerencias($("#sugerencias"));
    pintarPromos($("#promos"));
    pintarGaleria($("#galeria"), 6);
  } else if (pagina === "carta") {
    pintarSugerencias($("#sugerencias"));
    pintarPromos($("#promos"), true);
    pintarCarta();
  } else if (pagina === "vinos") {
    pintarVinos();
  } else if (pagina === "local") {
    pintarGaleria($("#galeria"));
  }
})();
