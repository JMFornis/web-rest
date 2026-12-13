/* Pepe Payá · toda la web lee su contenido de /data/*.json
   (los edita el propietario desde el panel; no hace falta tocar este archivo). */
(function () {
  "use strict";

  document.documentElement.classList.remove("no-js");
  document.documentElement.classList.add("js");
  var RAIZ = document.documentElement.getAttribute("data-raiz") || "";
  var pagina = document.body.getAttribute("data-pagina");

  /* ---------- Idiomas: castellano (principal), gallego, inglés, francés, alemán e italiano ----------
     Los textos del panel se traducen solos al guardarlos (data/traducciones.json).
     Si falta una traducción, se muestra el texto en castellano. */
  var IDIOMA = (document.documentElement.lang || "es").slice(0, 2);
  var LOCALE = { es: "es-ES", gl: "gl-ES", en: "en-GB", fr: "fr-FR", de: "de-DE", it: "it-IT" }[IDIOMA] || "es-ES";
  var UI = {
    es: { recomendado: "Recomendado", abiertoHasta: "Abierto ahora · hasta las {h}", abreHoy: "Cerrado · abre hoy a las {h}", abreManana: "Cerrado · abre mañana a las {h}", abreDia: "Cerrado · abre el {d} a las {h}", cerrado: "Cerrado",
      dias: ["domingo", "lunes", "martes", "miércoles", "jueves", "viernes", "sábado"], direccion: "Dirección", contacto: "Contacto", horario: "Horario", fueraCarta: "Fuera de carta", sugerencias: "Sugerencias",
      hasta: "Hasta el {f}", desde: "Desde el {f}", promocion: "Promoción", proximamente: "Próximamente", huecos: ["El local", "Jamón ibérico", "Tablas de quesos", "Nuestra bodega", "Tostas", "Pulpo a feira"],
      fotoAmpliada: "Foto ampliada (pulsa para cerrar)", mapa: "Mapa de situación de {n}", sin: "Sin {a}", errorCarta: "No se ha podido cargar la carta. Pregunte a nuestro personal.", errorVinos: "No se ha podido cargar la carta de vinos. Pregunte a nuestro personal.", copa: "Copa", botella: "Botella", reservar: "Reservar mesa" },
    gl: { recomendado: "Recomendado", abiertoHasta: "Aberto agora · ata as {h}", abreHoy: "Pechado · abre hoxe ás {h}", abreManana: "Pechado · abre mañá ás {h}", abreDia: "Pechado · abre o {d} ás {h}", cerrado: "Pechado",
      dias: ["domingo", "luns", "martes", "mércores", "xoves", "venres", "sábado"], direccion: "Enderezo", contacto: "Contacto", horario: "Horario", fueraCarta: "Fóra de carta", sugerencias: "Suxestións",
      hasta: "Ata o {f}", desde: "Desde o {f}", promocion: "Promoción", proximamente: "Proximamente", huecos: ["O local", "Xamón ibérico", "Táboas de queixos", "A nosa adega", "Tostas", "Polbo á feira"],
      fotoAmpliada: "Foto ampliada (preme para pechar)", mapa: "Mapa de situación de {n}", sin: "Sen {a}", errorCarta: "Non se puido cargar a carta. Pregunte ao noso persoal.", errorVinos: "Non se puido cargar a carta de viños. Pregunte ao noso persoal.", copa: "Copa", botella: "Botella", reservar: "Reservar mesa" },
    en: { recomendado: "Recommended", abiertoHasta: "Open now · until {h}", abreHoy: "Closed · opens today at {h}", abreManana: "Closed · opens tomorrow at {h}", abreDia: "Closed · opens on {d} at {h}", cerrado: "Closed",
      dias: ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"], direccion: "Address", contacto: "Contact", horario: "Opening hours", fueraCarta: "Off the menu", sugerencias: "Today's specials",
      hasta: "Until {f}", desde: "From {f}", promocion: "Offer", proximamente: "Coming soon", huecos: ["The place", "Iberian ham", "Cheese boards", "Our cellar", "Tostas", "Galician octopus"],
      fotoAmpliada: "Enlarged photo (tap to close)", mapa: "Map showing {n}", sin: "No {a}", errorCarta: "The menu could not be loaded. Please ask our staff.", errorVinos: "The wine list could not be loaded. Please ask our staff.", copa: "Glass", botella: "Bottle", reservar: "Book a table" },
    fr: { recomendado: "Recommandé", abiertoHasta: "Ouvert · jusqu'à {h}", abreHoy: "Fermé · ouvre aujourd'hui à {h}", abreManana: "Fermé · ouvre demain à {h}", abreDia: "Fermé · ouvre {d} à {h}", cerrado: "Fermé",
      dias: ["dimanche", "lundi", "mardi", "mercredi", "jeudi", "vendredi", "samedi"], direccion: "Adresse", contacto: "Contact", horario: "Horaires", fueraCarta: "Hors carte", sugerencias: "Suggestions du jour",
      hasta: "Jusqu'au {f}", desde: "À partir du {f}", promocion: "Offre", proximamente: "Bientôt", huecos: ["Le lieu", "Jambon ibérique", "Plateaux de fromages", "Notre cave", "Tostas", "Poulpe à la galicienne"],
      fotoAmpliada: "Photo agrandie (touchez pour fermer)", mapa: "Plan d'accès : {n}", sin: "Sans {a}", errorCarta: "Impossible de charger la carte. Demandez à notre personnel.", errorVinos: "Impossible de charger la carte des vins. Demandez à notre personnel.", copa: "Verre", botella: "Bouteille", reservar: "Réserver une table" },
    de: { recomendado: "Empfehlung", abiertoHasta: "Jetzt geöffnet · bis {h} Uhr", abreHoy: "Geschlossen · öffnet heute um {h} Uhr", abreManana: "Geschlossen · öffnet morgen um {h} Uhr", abreDia: "Geschlossen · öffnet am {d} um {h} Uhr", cerrado: "Geschlossen",
      dias: ["Sonntag", "Montag", "Dienstag", "Mittwoch", "Donnerstag", "Freitag", "Samstag"], direccion: "Adresse", contacto: "Kontakt", horario: "Öffnungszeiten", fueraCarta: "Außer der Karte", sugerencias: "Tagesempfehlungen",
      hasta: "Bis {f}", desde: "Ab {f}", promocion: "Angebot", proximamente: "Demnächst", huecos: ["Das Lokal", "Iberico-Schinken", "Käseplatten", "Unser Weinkeller", "Tostas", "Oktopus nach galicischer Art"],
      fotoAmpliada: "Vergrößertes Foto (zum Schließen tippen)", mapa: "Lageplan von {n}", sin: "Ohne {a}", errorCarta: "Die Speisekarte konnte nicht geladen werden. Bitte fragen Sie unser Personal.", errorVinos: "Die Weinkarte konnte nicht geladen werden. Bitte fragen Sie unser Personal.", copa: "Glas", botella: "Flasche", reservar: "Tisch reservieren" },
    it: { recomendado: "Consigliato", abiertoHasta: "Aperto ora · fino alle {h}", abreHoy: "Chiuso · apre oggi alle {h}", abreManana: "Chiuso · apre domani alle {h}", abreDia: "Chiuso · apre {d} alle {h}", cerrado: "Chiuso",
      dias: ["domenica", "lunedì", "martedì", "mercoledì", "giovedì", "venerdì", "sabato"], direccion: "Indirizzo", contacto: "Contatti", horario: "Orari", fueraCarta: "Fuori menù", sugerencias: "Suggerimenti del giorno",
      hasta: "Fino al {f}", desde: "Dal {f}", promocion: "Offerta", proximamente: "Prossimamente", huecos: ["Il locale", "Prosciutto iberico", "Taglieri di formaggi", "La nostra cantina", "Tostas", "Polpo alla galiziana"],
      fotoAmpliada: "Foto ingrandita (tocca per chiudere)", mapa: "Mappa di {n}", sin: "Senza {a}", errorCarta: "Impossibile caricare il menù. Chiedi al nostro personale.", errorVinos: "Impossibile caricare la carta dei vini. Chiedi al nostro personale.", copa: "Calice", botella: "Bottiglia", reservar: "Prenota un tavolo" }
  };
  var ALERGENOS = {
    gl: { "Gluten": "Glute", "Crustáceos": "Crustáceos", "Huevo": "Ovo", "Pescado": "Peixe", "Cacahuetes": "Cacahuetes", "Soja": "Soia", "Lácteos": "Lácteos", "Frutos secos": "Froitos secos", "Apio": "Apio", "Mostaza": "Mostaza", "Sésamo": "Sésamo", "Sulfitos": "Sulfitos", "Altramuces": "Chochos", "Moluscos": "Moluscos" },
    en: { "Gluten": "Gluten", "Crustáceos": "Crustaceans", "Huevo": "Egg", "Pescado": "Fish", "Cacahuetes": "Peanuts", "Soja": "Soy", "Lácteos": "Milk", "Frutos secos": "Nuts", "Apio": "Celery", "Mostaza": "Mustard", "Sésamo": "Sesame", "Sulfitos": "Sulphites", "Altramuces": "Lupin", "Moluscos": "Molluscs" },
    fr: { "Gluten": "Gluten", "Crustáceos": "Crustacés", "Huevo": "Œuf", "Pescado": "Poisson", "Cacahuetes": "Arachides", "Soja": "Soja", "Lácteos": "Lait", "Frutos secos": "Fruits à coque", "Apio": "Céleri", "Mostaza": "Moutarde", "Sésamo": "Sésame", "Sulfitos": "Sulfites", "Altramuces": "Lupin", "Moluscos": "Mollusques" },
    de: { "Gluten": "Gluten", "Crustáceos": "Krebstiere", "Huevo": "Ei", "Pescado": "Fisch", "Cacahuetes": "Erdnüsse", "Soja": "Soja", "Lácteos": "Milch", "Frutos secos": "Schalenfrüchte", "Apio": "Sellerie", "Mostaza": "Senf", "Sésamo": "Sesam", "Sulfitos": "Sulfite", "Altramuces": "Lupinen", "Moluscos": "Weichtiere" },
    it: { "Gluten": "Glutine", "Crustáceos": "Crostacei", "Huevo": "Uova", "Pescado": "Pesce", "Cacahuetes": "Arachidi", "Soja": "Soia", "Lácteos": "Latte", "Frutos secos": "Frutta a guscio", "Apio": "Sedano", "Mostaza": "Senape", "Sésamo": "Sesamo", "Sulfitos": "Solfiti", "Altramuces": "Lupini", "Moluscos": "Molluschi" }
  };
  function u(clave, datos) {
    var t = (UI[IDIOMA] || UI.es)[clave]; if (t == null) t = UI.es[clave];
    if (datos) Object.keys(datos).forEach(function (k) { t = t.replace("{" + k + "}", datos[k]); });
    return t;
  }
  // Campos del panel que se traducen (el resto: precios, teléfonos, nombres de bodega… se quedan igual)
  var CAMPOS = { titulo: 1, nota: 1, nota_alergenos: 1, nombre: 1, descripcion: 1, texto: 1, subtitulo: 1, eslogan: 1, aviso: 1, sobre_nosotros: 1, dias: 1, horas: 1, precio: 1, precio_copa: 1, precio_botella: 1, valoracion: 1 };
  var memoria = IDIOMA === "es" ? Promise.resolve(null) :
    fetch(RAIZ + "data/traducciones.json", { cache: "no-cache" }).then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; });
  function traducir(v, clave, M) {
    if (Array.isArray(v)) return v.map(function (x) { return clave === "alergenos" ? ((ALERGENOS[IDIOMA] || {})[x] || x) : traducir(x, "", M); });
    if (v && typeof v === "object") {
      var o = {}; Object.keys(v).forEach(function (k) { o[k] = traducir(v[k], k, M); }); return o;
    }
    if (typeof v === "string" && CAMPOS[clave] && M) { var e = M[v.trim()]; if (e && e[IDIOMA]) return e[IDIOMA]; }
    return v;
  }
  function cargar(nombre) {
    return Promise.all([
      fetch(RAIZ + "data/" + nombre + ".json", { cache: "no-cache" }).then(function (r) { if (!r.ok) throw new Error(nombre); return r.json(); }),
      memoria
    ]).then(function (res) {
      if (IDIOMA === "es" || !res[1]) return res[0];
      var t = traducir(res[0], "", res[1].textos || res[1]);
      Object.defineProperty(t, "_es", { value: res[0] });   // el horario original sirve para calcular «abierto ahora»
      return t;
    });
  }

  /* Primera visita: si el navegador está en gallego, inglés, francés, alemán o italiano, se abre esa versión.
     Si el visitante elige un idioma en el selector, se respeta siempre. */
  (function () {
    var guardado = null;
    try { guardado = localStorage.getItem("idioma"); } catch (e) {}
    document.querySelectorAll("a[data-idioma]").forEach(function (a) {
      a.addEventListener("click", function () { try { localStorage.setItem("idioma", a.getAttribute("data-idioma")); } catch (e) {} });
    });
    var preferido = guardado;
    if (!preferido) {
      var nav = navigator.languages || [navigator.language || "es"];
      for (var i = 0; i < nav.length; i++) { var c = String(nav[i]).slice(0, 2).toLowerCase(); if (/^(es|gl|en|fr|de|it|ca|eu|pt)$/.test(c)) { preferido = c; break; } }
      if (preferido === "ca" || preferido === "eu" || preferido === "pt") preferido = "es";
      if (!preferido) preferido = "en";   // otros idiomas: la versión en inglés
    }
    if (preferido && preferido !== IDIOMA && (guardado || IDIOMA === "es")) {
      var destino = document.querySelector('a[data-idioma="' + preferido + '"]');
      if (destino) location.replace(destino.href + location.hash);
    }
  })();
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
    return d.toLocaleDateString(LOCALE, { day: "numeric", month: "long" });
  }

  function filaPlato(p, extraClase) {
    return '<div class="plato' + (p.disponible === false ? " agotado" : "") + (extraClase || "") + '"' +
      (p.alergenos ? ' data-alergenos="' + esc((p.alergenos || []).join("|")) + '"' : "") + ">" +
      '<span class="nombre">' + esc(p.nombre) + '</span><span class="lider" aria-hidden="true"></span><span class="precio">' + esc(p.precio) + "</span>" +
      (p.descripcion ? '<span class="desc">' + esc(p.descripcion) + "</span>" : "") +
      ((p.destacado || (p.alergenos || []).length) ? '<span class="meta">' + (p.destacado ? '<span class="chip dest">' + u("recomendado") + "</span>" : "") +
        (p.alergenos || []).map(function (a) { return '<span class="chip">' + esc(a) + "</span>"; }).join("") + "</span>" : "") +
      "</div>";
  }

  /* ---------- ¿Abierto ahora? (a partir del horario del panel) ---------- */
  var DIAS = ["domingo", "lunes", "martes", "miercoles", "jueves", "viernes", "sabado"];
  function norm(t) { return String(t || "").toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, ""); }
  function diasDe(texto) {
    var t = norm(texto), res = [];
    var rango = t.match(/(lunes|martes|miercoles|jueves|viernes|sabado|domingo)\s+a\s+(lunes|martes|miercoles|jueves|viernes|sabado|domingo)/);
    if (rango) {
      var a = DIAS.indexOf(rango[1]), b = DIAS.indexOf(rango[2]);
      for (var i = a; ; i = (i + 1) % 7) { res.push(i); if (i === b) break; }
      return res;
    }
    DIAS.forEach(function (d, i) { if (t.indexOf(d) >= 0) res.push(i); });
    return res;
  }
  function tramos(texto) {
    var out = [], re = /(\d{1,2})[:.](\d{2})\s*[–—-]\s*(\d{1,2})[:.](\d{2})/g, m;
    while ((m = re.exec(texto))) {
      var ini = +m[1] * 60 + +m[2], fin = +m[3] * 60 + +m[4];
      if (fin <= ini) fin += 24 * 60;
      out.push([ini, fin, m[1] + ":" + m[2], m[3] + ":" + m[4]]);
    }
    return out;
  }
  function estadoApertura(horario) {
    var ahora = new Date();
    try { ahora = new Date(ahora.toLocaleString("en-US", { timeZone: "Europe/Madrid" })); } catch (e) {} // hora de Santiago, esté donde esté el visitante
    var dia = ahora.getDay(), min = ahora.getHours() * 60 + ahora.getMinutes();
    var porDia = {};
    (horario || []).forEach(function (h) { diasDe(h.dias).forEach(function (d) { porDia[d] = tramos(h.horas); }); });
    if (!Object.keys(porDia).length) return null;
    var ayer = (dia + 6) % 7, t;
    for (t of (porDia[ayer] || [])) if (t[1] > 1440 && min < t[1] - 1440) return { abierto: true, texto: u("abiertoHasta", { h: t[3] }) };
    for (t of (porDia[dia] || [])) {
      if (min >= t[0] && min < t[1]) return { abierto: true, texto: u("abiertoHasta", { h: t[3] }) };
      if (min < t[0]) return { abierto: false, texto: u("abreHoy", { h: t[2] }) };
    }
    for (var k = 1; k <= 7; k++) {
      var d = (dia + k) % 7;
      if ((porDia[d] || []).length) {
        return { abierto: false, texto: k === 1 ? u("abreManana", { h: porDia[d][0][2] }) : u("abreDia", { d: u("dias")[d], h: porDia[d][0][2] }) };
      }
    }
    return { abierto: false, texto: u("cerrado") };
  }

  /* ---------- Aparición suave al hacer scroll ---------- */
  if ("IntersectionObserver" in window) {
    var obsAparece = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add("visible"); obsAparece.unobserve(e.target); } });
    }, { rootMargin: "0px 0px -8% 0px" });
    document.querySelectorAll(".aparece").forEach(function (el) { obsAparece.observe(el); });
  } else {
    document.querySelectorAll(".aparece").forEach(function (el) { el.classList.add("visible"); });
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
    var icoInsta = '<svg class="ico-red" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".6" fill="currentColor"/></svg>';
    if (enlaceSeguro(L.instagram)) redes.push('<a class="red" href="' + esc(enlaceSeguro(L.instagram)) + '" target="_blank" rel="noopener noreferrer">' + icoInsta + 'Instagram</a>');
    document.querySelectorAll("[data-instagram]").forEach(function (el) {
      if (enlaceSeguro(L.instagram)) { el.href = enlaceSeguro(L.instagram); el.insertAdjacentHTML("afterbegin", icoInsta); el.classList.remove("oculto"); }
    });
    if (enlaceSeguro(L.facebook)) redes.push('<a href="' + esc(enlaceSeguro(L.facebook)) + '" target="_blank" rel="noopener noreferrer">Facebook</a>');
    var horario = (L.horario || []).map(function (h) { return esc(h.dias) + ": " + esc(h.horas); }).join("<br>");
    var pie = $("#pie-datos");
    if (pie) pie.innerHTML =
      '<div><h3>' + u("direccion") + '</h3><p>' + esc(L.direccion) + "<br>" + esc(L.cp_ciudad) + "</p></div>" +
      "<div><h3>" + u("contacto") + "</h3><p>" + tel + (L.email ? '<br><a href="mailto:' + esc(L.email) + '">' + esc(L.email) + "</a>" : "") +
      (redes.length ? "<br>" + redes.join(" · ") : "") + "</p></div>" +
      "<div><h3>" + u("horario") + "</h3><p>" + horario + "</p></div>";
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
        f.title = u("mapa", { n: L.nombre || "Pepe Payá" });
        f.referrerPolicy = "no-referrer";
        f.src = "https://www.openstreetmap.org/export/embed.html?bbox=" + (lo - d) + "%2C" + (la - d / 2) + "%2C" + (lo + d) + "%2C" + (la + d / 2) + "&layer=mapnik&marker=" + la + "%2C" + lo;
        cajaMapa.innerHTML = ""; cajaMapa.appendChild(f);
      });
    }
    var comoLlegar = $("#como-llegar");
    if (comoLlegar) comoLlegar.href = "https://www.google.com/maps/search/?api=1&query=" + encodeURIComponent(L.nombre + ", " + L.direccion + ", " + L.cp_ciudad);

    var res = $("#resenas");
    if (res) res.innerHTML = (L.resenas || []).slice(0, 6).map(function (r) {
      return '<blockquote class="resena">' + esc(r.texto) + "<footer>" + esc(r.autor) + "</footer></blockquote>";
    }).join("");
    var est = $("#estado"), e = estadoApertura((L._es || L).horario);
    if (est && e) { est.textContent = e.texto; est.classList.add(e.abierto ? "abierto" : "cerrado"); est.classList.remove("oculto"); }
    var val = $("#valoracion"); if (val && L.valoracion) val.textContent = L.valoracion;

    var reservar = $("#btn-reservar");
    if (reservar && enlaceSeguro(L.reservas_url)) { reservar.href = enlaceSeguro(L.reservas_url); reservar.rel = "noopener noreferrer"; reservar.target = "_blank"; reservar.textContent = u("reservar"); }

    if (ruta(L.foto_portada)) {
      var arco = $(".sm-arco img");
      if (arco) { arco.src = ruta(L.foto_portada); arco.alt = ""; }
      var hero = $(".hero");
      if (hero) { hero.classList.add("con-foto"); hero.style.backgroundImage = 'url("' + encodeURI(ruta(L.foto_portada)) + '")'; }
    }
  }).catch(function () {});

  /* ---------- Sugerencias y promociones ---------- */
  function pintarSugerencias(destino) {
    return cargar("sugerencias").then(function (S) {
      var platos = (S.platos || []).filter(function (p) { return p.disponible !== false; });
      if (!S.activo || !platos.length) return;
      destino.innerHTML = '<div class="pizarra"><span class="ornamento">' + u("fueraCarta") + '</span><h3>' + esc(S.titulo || u("sugerencias")) + "</h3>" +
        (S.texto ? '<p class="nota sub">' + esc(S.texto) + "</p>" : "") +
        platos.map(function (p) { return filaPlato({ nombre: p.nombre, precio: p.precio, descripcion: p.descripcion }); }).join("") + "</div>";
      destino.classList.remove("oculto");
    }).catch(function () {});
  }
  function pintarPromos(destino, soloCarta) {
    return cargar("promociones").then(function (P) {
      var lista = (P.promociones || []).filter(promoVigente)
        .filter(function (p) { return !soloCarta || p.mostrar_en_carta; });
      if (!lista.length) return;
      destino.innerHTML = '<div class="rejilla">' + lista.map(function (p) {
        var f = p.hasta ? u("hasta", { f: fechaBonita(p.hasta) }) : (p.desde ? u("desde", { f: fechaBonita(p.desde) }) : "");
        return '<article class="promo">' + (p.imagen ? '<img src="' + esc(ruta(p.imagen)) + '" alt="" loading="lazy">' : "") +
          '<div class="cuerpo"><span class="ornamento">' + u("promocion") + '</span><h3>' + esc(p.titulo) + "</h3><p>" + esc(p.texto) + "</p>" +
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
        var huecos = u("huecos").slice(0, max || 6);
        var icono = '<span class="marca-hueco" aria-hidden="true">pepe payá</span>';
        destino.innerHTML = huecos.map(function (t) {
          return '<figure><div class="hueco-foto">' + icono + "<b>" + t + "</b><small>" + u("proximamente") + "</small></div></figure>";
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
        v.className = "visor"; v.setAttribute("role", "dialog"); v.setAttribute("aria-label", u("fotoAmpliada"));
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
    var barra = nav.parentElement;              // la franja que se desliza en horizontal
    var pastilla = document.createElement("span");
    pastilla.className = "pastilla"; pastilla.setAttribute("aria-hidden", "true");
    nav.insertBefore(pastilla, nav.firstChild);
    barra.classList.add("con-pastilla");
    var actual = null, bloqueo = 0;
    var mq = window.matchMedia && matchMedia("(prefers-reduced-motion: reduce)");
    function colocar() {
      if (!actual) return;
      var w = actual.offsetWidth, x = actual.offsetLeft;   // leer antes de escribir: sin reflujos de más
      pastilla.style.width = w + "px";
      pastilla.style.transform = "translateX(" + x + "px)";
      pastilla.style.opacity = "1";
    }
    var pendiente = 0;
    function recolocar() { if (!pendiente) pendiente = requestAnimationFrame(function () { pendiente = 0; colocar(); }); }
    function marcar(a, animar) {
      if (!a || a === actual) return;
      actual = a;
      enlaces.forEach(function (x) { x.classList.toggle("activo", x === a); if (x === a) x.setAttribute("aria-current", "true"); else x.removeAttribute("aria-current"); });
      colocar();
      var rb = barra.getBoundingClientRect(), ra = a.getBoundingClientRect();
      var dx = ra.left - rb.left - (rb.width - ra.width) / 2;
      if (Math.abs(dx) > 2) barra.scrollBy({ left: dx, behavior: animar && !(mq && mq.matches) ? "smooth" : "auto" });
    }
    enlaces.forEach(function (a) {
      a.addEventListener("click", function () { bloqueo = Date.now() + 1200; marcar(a, true); });
    });
    window.addEventListener("scrollend", function () { bloqueo = 0; });
    window.addEventListener("resize", recolocar);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(recolocar);
    marcar(enlaces[0], false);
    requestAnimationFrame(function () { requestAnimationFrame(function () { barra.classList.add("lista"); }); });
    if (!("IntersectionObserver" in window)) return;
    var obs = new IntersectionObserver(function (entradas) {
      if (Date.now() < bloqueo) return;         // mientras baja tras pulsar una etiqueta, no saltar por las intermedias
      entradas.forEach(function (en) {
        if (!en.isIntersecting) return;
        enlaces.forEach(function (a) { if (a.getAttribute("href") === "#" + en.target.id) marcar(a, true); });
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
            return filaPlato({ nombre: p.nombre, precio: p.precio, descripcion: p.descripcion, alergenos: p.alergenos || [], destacado: p.destacado, disponible: p.disponible });
          }).join("") + "</section>";
      }).join("");
      var nota = $("#nota-carta"); if (nota && C.nota_alergenos) nota.textContent = C.nota_alergenos;
      navSecciones(secciones);

      // Filtro "sin ..." por alérgenos
      var lista = Object.keys(alergenos).sort();
      var cont = $("#filtro-opciones");
      if (cont && lista.length) {
        cont.innerHTML = lista.map(function (a) {
          return '<label><input type="checkbox" value="' + esc(a) + '">' + esc(u("sin", { a: IDIOMA === "en" ? a : a.toLowerCase() })) + "</label>";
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
    }).catch(function () { $("#carta").innerHTML = '<p class="nota">' + u("errorCarta") + '</p>'; });
  }

  /* ---------- Carta de vinos ---------- */
  function pintarVinos() {
    cargar("vinos").then(function (V) {
      function filaVino(v, grupo) {
        var sub = [v.bodega, v.zona === grupo ? "" : v.zona, v.uva].filter(Boolean).map(esc).join(" · ");   // la D.O. ya va en el título de la subsección
        var precios = "";
        if (v.precio_copa) precios += u("copa") + " <b>" + esc(v.precio_copa) + "</b><br>";
        if (v.precio_botella) precios += u("botella") + " <b>" + esc(v.precio_botella) + "</b>";
        return '<div class="plato' + (v.disponible === false ? " agotado" : "") + '">' +
          '<span class="nombre">' + esc(v.nombre) + '</span><span class="lider" aria-hidden="true"></span><span class="precios-vino">' + precios + "</span>" +
          (sub ? '<span class="desc">' + sub + "</span>" : "") +
          (v.descripcion ? '<span class="desc"><em>' + esc(v.descripcion) + "</em></span>" : "") +
          (v.destacado ? '<span class="meta"><span class="chip dest">' + u("recomendado") + "</span></span>" : "") + "</div>";
      }
      var secciones = (V.secciones || []).map(function (s) {
        return { nombre: s.nombre, vinos: s.vinos || [], subs: (s.subsecciones || []).filter(function (b) { return (b.vinos || []).length; }) };
      }).filter(function (s) { return s.vinos.length || s.subs.length; });
      $("#carta").innerHTML = secciones.map(function (s) {
        return '<section class="carta-seccion" id="' + slug(s.nombre) + '"><h2>' + esc(s.nombre) + "</h2>" +
          s.vinos.map(function (v) { return filaVino(v); }).join("") +
          s.subs.map(function (b) {
            return '<h3 class="carta-sub">' + esc(b.nombre) + "</h3>" + (b.nota ? '<p class="nota texto-izq">' + esc(b.nota) + "</p>" : "") +
              b.vinos.map(function (v) { return filaVino(v, b.nombre); }).join("");
          }).join("") + "</section>";
      }).join("");
      var nota = $("#nota-carta"); if (nota && V.nota) nota.textContent = V.nota;
      navSecciones(secciones);
      if (location.hash) { var t = document.getElementById(location.hash.slice(1)); if (t) t.scrollIntoView(); }
    }).catch(function () { $("#carta").innerHTML = '<p class="nota">' + u("errorVinos") + '</p>'; });
  }

  document.querySelectorAll("[data-imprimir]").forEach(function (b) { b.addEventListener("click", function () { window.print(); }); });

  /* ---------- Destacados de la carta (portada) ---------- */
  /* ---------- Portada: la carta en pestañas (fundido + pastilla que se desliza) ---------- */
  function pintarPestanasCarta() {
    var caja = $("#carta-pestanas"); if (!caja) return;
    var tabs = caja.querySelector(".sm-tabs"), panel = caja.querySelector(".sm-panel");
    var mq = window.matchMedia && matchMedia("(prefers-reduced-motion: reduce)");
    cargar("carta").then(function (C) {
      var secs = (C._es || C).secciones || [];
      var grupos = (C.secciones || []).map(function (s, i) {
        return { nombre: s.nombre, id: slug(secs[i] ? secs[i].nombre : s.nombre), ancla: slug(s.nombre), platos: (s.platos || []).filter(function (p) { return p.disponible !== false; }) };
      }).filter(function (g) { return g.platos.length && !/llevar/.test(g.id); });
      if (!grupos.length) { caja.classList.add("oculto"); return; }
      tabs.innerHTML = '<span class="sm-pastilla" aria-hidden="true"></span>' + grupos.map(function (g, i) {
        return '<button type="button" role="tab" id="pt-' + g.id + '" aria-controls="carta-panel" aria-selected="' + (i ? "false" : "true") + '" tabindex="' + (i ? "-1" : "0") + '">' + esc(g.nombre) + "</button>";
      }).join("");
      var botones = tabs.querySelectorAll("button"), pastilla = tabs.querySelector(".sm-pastilla"), actual = -1, turno = 0;
      function contenido(g) {
        return g.platos.slice(0, 5).map(function (p) { return filaPlato({ nombre: p.nombre, precio: p.precio, descripcion: p.descripcion }); }).join("") +
          (g.platos.length > 5 ? '<a class="sm-mas" href="carta/#' + g.ancla + '">' + esc(caja.getAttribute("data-ver-mas")) + " · " + esc(g.nombre) + " (" + g.platos.length + ")</a>" : "");
      }
      function colocar() {
        var b = botones[actual]; if (!b) return;
        var w = b.offsetWidth, h = b.offsetHeight, x = b.offsetLeft, y = b.offsetTop; // leer todo antes de escribir
        pastilla.style.width = w + "px"; pastilla.style.height = h + "px";
        pastilla.style.transform = "translate(" + x + "px," + y + "px)";
      }
      var pendiente = 0;
      function recolocar() { if (!pendiente) pendiente = requestAnimationFrame(function () { pendiente = 0; colocar(); }); }
      function elegir(i, foco) {
        if (i === actual) return;
        var primera = actual < 0; actual = i;
        botones.forEach(function (b, k) { b.setAttribute("aria-selected", k === i ? "true" : "false"); b.tabIndex = k === i ? 0 : -1; });
        if (foco) botones[i].focus();
        colocar();
        var html = contenido(grupos[i]), mio = ++turno;
        function poner() { panel.innerHTML = html; panel.setAttribute("aria-labelledby", botones[i].id); panel.inert = false; }
        if (primera || (mq && mq.matches)) { panel.classList.remove("saliendo"); panel.style.height = ""; poner(); return; }
        var antes = panel.offsetHeight + "px";
        panel.style.height = antes;                          // fija la altura para animarla
        panel.classList.add("saliendo");
        panel.inert = true;                                   // el contenido que se va no recibe foco
        setTimeout(function () {
          if (mio !== turno) return;                          // se pulsó otra pestaña mientras tanto
          poner();
          panel.style.height = "auto"; var alto = panel.offsetHeight;
          panel.style.height = antes;
          panel.offsetHeight;                                 // fuerza el cálculo antes de animar
          panel.style.height = alto + "px";
          panel.classList.remove("saliendo");
          setTimeout(function () { if (mio === turno) panel.style.height = ""; }, 420);
        }, 170);
      }
      botones.forEach(function (b, i) {
        b.addEventListener("click", function () { elegir(i); });
        b.addEventListener("keydown", function (e) {
          var n = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
          if (e.key === "Home") n = -actual; if (e.key === "End") n = botones.length - 1 - actual;
          if (n === undefined) return;
          e.preventDefault(); elegir((actual + n + botones.length) % botones.length, true);
        });
      });
      panel.tabIndex = 0;
      elegir(0);
      window.addEventListener("resize", recolocar);
      if (document.fonts && document.fonts.ready) document.fonts.ready.then(recolocar);
      requestAnimationFrame(function () { requestAnimationFrame(function () { tabs.classList.add("lista"); }); });
    }).catch(function () { caja.classList.add("oculto"); });
  }

  /* ---------- Portada: la bodega por zonas ---------- */
  function pintarBodega() {
    var cont = $("#bodega"); if (!cont) return;
    cargar("vinos").then(function (V) {
      cont.innerHTML = (V.secciones || []).map(function (s, i) {
        var todos = (s.vinos || []).concat.apply(s.vinos || [], (s.subsecciones || []).map(function (b) { return b.vinos || []; }));
        var vistos = {}, nombres = todos.filter(function (v) { var k = v.nombre + "|" + (v.zona || ""); if (v.disponible === false || vistos[k]) return false; return (vistos[k] = true); });
        if (!nombres.length) return "";
        return '<div class="sm-zona"><h3>' + esc(s.nombre) + "</h3><ul>" +
          nombres.map(function (v) { return "<li>" + esc(v.nombre) + (v.zona ? "<small>" + esc(v.zona) + "</small>" : "") + "</li>"; }).join("") + "</ul></div>";
      }).join("");
      if (!cont.innerHTML) cont.closest("section").classList.add("oculto");
    }).catch(function () { cont.closest("section").classList.add("oculto"); });
  }

  function pintarDestacados() {
    var cont = $("#destacados"); if (!cont) return;
    cargar("carta").then(function (C) {
      var lista = [];
      (C.secciones || []).forEach(function (s) { (s.platos || []).forEach(function (p) { if (p.destacado && p.disponible !== false) lista.push(p); }); });
      if (!lista.length) return;
      cont.innerHTML = lista.slice(0, 10).map(function (p) { return filaPlato({ nombre: p.nombre, precio: p.precio, descripcion: p.descripcion }); }).join("");
      $("#bloque-destacados").classList.remove("oculto");
    }).catch(function () {});
  }

  /* ---------- Arranque por página ---------- */
  if (pagina === "inicio") {
    Promise.all([pintarSugerencias($("#sugerencias")), pintarPromos($("#promos"))]).then(function () {
      var hoyB = $("#bloque-hoy");
      if (hoyB && hoyB.querySelector("#sugerencias:not(.oculto), [data-si-hay]:not(.oculto)")) hoyB.classList.remove("oculto");
    });
    if ($("#galeria")) pintarGaleria($("#galeria"), 6);
    pintarDestacados();
    pintarPestanasCarta();
    pintarBodega();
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
