/* Pepe Payá · panel de gestión: confirmaciones, avisos de reservas nuevas y QR de la verificación en dos pasos */
(function () {
  "use strict";
  // Pedir confirmación antes de acciones delicadas
  document.addEventListener("submit", function (e) {
    var f = e.target.closest("[data-confirmar]");
    if (f && !window.confirm(f.getAttribute("data-confirmar"))) e.preventDefault();
  });
  // Botón «Copiar» de un enlace (calendario)
  document.querySelectorAll("[data-copiar]").forEach(function (b) {
    b.addEventListener("click", function () {
      var inp = document.getElementById(b.getAttribute("data-copiar"));
      var hecho = function () { b.textContent = "Copiado"; setTimeout(function () { b.textContent = "Copiar"; }, 2000); };
      inp.select();
      if (navigator.clipboard) navigator.clipboard.writeText(inp.value).then(hecho, function () { document.execCommand("copy"); hecho(); });
      else { document.execCommand("copy"); hecho(); }
    });
  });
  // El selector de fecha cambia de día al momento
  document.querySelectorAll("[data-auto-envio]").forEach(function (el) {
    el.addEventListener("change", function () { if (el.value) el.form.submit(); });
  });
  // Evitar doble envío
  document.addEventListener("submit", function (e) {
    if (e.defaultPrevented) return;
    setTimeout(function () { e.target.querySelectorAll("button").forEach(function (x) { x.disabled = true; }); }, 0);
  });
  // QR para la aplicación de autenticación
  var qr = document.querySelector("[data-otpauth]");
  if (qr && window.qrcode) {
    var q = window.qrcode(0, "M"); q.addData(qr.getAttribute("data-otpauth")); q.make();
    qr.innerHTML = q.createSvgTag({ cellSize: 5, margin: 2, scalable: true });
  }
  // Instalar como app: Chrome/Android avisa con beforeinstallprompt; Safari (iPhone/iPad) no tiene aviso y se explica a mano
  var btnInstalar = document.querySelector("[data-instalar]"), ayudaInstalar = document.querySelector("[data-ayuda-instalar]");
  var yaInstalada = window.matchMedia("(display-mode: standalone)").matches || window.navigator.standalone === true;
  var esIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
  var avisoInstalar = null;
  if (btnInstalar && !yaInstalada) {
    window.addEventListener("beforeinstallprompt", function (e) { e.preventDefault(); avisoInstalar = e; btnInstalar.hidden = false; });
    window.addEventListener("appinstalled", function () { btnInstalar.hidden = true; avisoInstalar = null; });
    if (esIOS) btnInstalar.hidden = false;
    btnInstalar.addEventListener("click", function () {
      if (avisoInstalar) { avisoInstalar.prompt(); avisoInstalar.userChoice.then(function () { avisoInstalar = null; btnInstalar.hidden = true; }); }
      else if (ayudaInstalar) ayudaInstalar.hidden = !ayudaInstalar.hidden;
    });
  }
  // El menú «Más» del móvil se cierra al tocar fuera o al pulsar Escape
  var mas = document.querySelector(".mas-menu");
  if (mas) {
    document.addEventListener("click", function (e) { if (mas.open && !mas.contains(e.target)) mas.open = false; });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape" && mas.open) { mas.open = false; mas.querySelector("summary").focus(); } });
  }
  // Avisar de reservas nuevas sin recargar (cada minuto)
  var inicial = parseInt(document.body.getAttribute("data-pendientes") || "0", 10);
  var aviso = document.getElementById("aviso-nuevas");
  var tituloBase = document.title;
  var ultimoAviso = inicial;
  if (aviso && document.querySelector(".barra nav")) {
    setInterval(function () {
      fetch("./?p=contador", { cache: "no-store", credentials: "same-origin" })
        .then(function (r) { return r.ok ? r.text() : null; })
        .then(function (t) {
          if (t === null) return;
          var d;
          try { d = JSON.parse(t); } catch (e) {
            // La sesión caducó (como mucho dura 12 h): llega la página de entrada en vez de la cifra
            var enlace = aviso.querySelector("a");
            enlace.textContent = "La sesión ha caducado: pulsa aquí para volver a entrar y seguir recibiendo avisos.";
            enlace.href = "./";
            aviso.classList.remove("oculto"); document.title = "(!) " + tituloBase;
            return;
          }
          if (d.pendientes > inicial) {
            aviso.classList.remove("oculto"); document.title = "(" + d.pendientes + ") " + tituloBase;
            if (d.pendientes > ultimoAviso && sonidoActivo()) pitido();
            ultimoAviso = d.pendientes;
          }
        }).catch(function () {});   // sin conexión: se vuelve a probar al minuto
    }, 60000);
  }

  // ---------- Sonido de aviso (opcional, se guarda en este aparato) ----------
  function sonidoActivo() { try { return localStorage.getItem("pp-panel-sonido") === "1"; } catch (e) { return false; } }
  function pitido() {
    try {
      var C = window.AudioContext || window.webkitAudioContext, ctx = new C();
      [0, 0.25].forEach(function (t, i) {
        var o = ctx.createOscillator(), g = ctx.createGain();
        o.frequency.value = i ? 1046 : 784; o.connect(g); g.connect(ctx.destination);
        g.gain.setValueAtTime(0.0001, ctx.currentTime + t);
        g.gain.exponentialRampToValueAtTime(0.3, ctx.currentTime + t + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + t + 0.22);
        o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + 0.24);
      });
    } catch (e) {}
  }
  var bSonido = document.getElementById("sonido");
  if (bSonido) {
    var pintarSonido = function () {
      var on = sonidoActivo();
      bSonido.setAttribute("aria-pressed", on ? "true" : "false");
      bSonido.querySelector("span").textContent = on ? "Sonido de aviso: sí" : "Sonido de aviso: no";
    };
    pintarSonido();
    bSonido.addEventListener("click", function () {
      try { localStorage.setItem("pp-panel-sonido", sonidoActivo() ? "0" : "1"); } catch (e) {}
      pintarSonido(); if (sonidoActivo()) pitido();   // se oye una vez para comprobar el volumen
    });
  }

  // ---------- Imprimir la hoja del día ----------
  // La app instalada en iPhone/iPad no imprime: allí la hoja se abre en Safari con un enlace firmado
  document.querySelectorAll("[data-imprimir]").forEach(function (b) {
    b.addEventListener("click", function () {
      if (window.navigator.standalone === true && b.getAttribute("data-enlace")) window.open(b.getAttribute("data-enlace"), "_blank");
      else window.print();
    });
    if (b.hasAttribute("data-auto-imprimir")) window.addEventListener("load", function () { setTimeout(function () { window.print(); }, 300); });
  });

  // ---------- Respuestas rápidas en la ficha de una reserva ----------
  document.querySelectorAll("[data-respuesta]").forEach(function (b) {
    b.addEventListener("click", function () {
      var t = document.getElementById("motivo"); if (!t) return;
      var r = b.getAttribute("data-respuesta");
      t.value = t.value.trim() ? t.value.trim() + " " + r : r;
      t.focus();
    });
  });

  // ---------- Nueva reserva: horas del día con sitio libre ----------
  var cajaHoras = document.querySelector("[data-horas-dia]");
  if (cajaHoras) {
    var fNueva = cajaHoras.form || cajaHoras.closest("form");
    var filaFecha = fNueva.querySelector(".rejilla-form");
    if (filaFecha) filaFecha.parentNode.insertBefore(cajaHoras, filaFecha.nextSibling);   // justo debajo de día y hora
    var iFecha = fNueva.querySelector("[name=fecha]"), iPers = fNueva.querySelector("[name=personas]"), iHora = fNueva.querySelector("[name=hora]");
    var pintarHoras = function (lista) {
      cajaHoras.textContent = "";
      var tit = document.createElement("p"); tit.className = "ayuda";
      tit.textContent = lista.length ? "Horas de ese día (pulsa una):" : "Ese día no tiene horas de reserva configuradas: escribe la hora a mano.";
      cajaHoras.appendChild(tit);
      lista.forEach(function (h) {
        var b = document.createElement("button");
        b.type = "button"; b.className = "ficha-hora" + (h.libre ? "" : " lleno") + (iHora.value === h.hora ? " sel" : "");
        b.textContent = h.libre ? h.hora : h.hora + " · lleno";
        b.title = h.libre ? "Queda sitio" : "Según las mesas, a esa hora ya no queda sitio para tantas personas";
        b.addEventListener("click", function () {
          iHora.value = h.hora;
          cajaHoras.querySelectorAll(".ficha-hora").forEach(function (x) { x.classList.toggle("sel", x === b); });
        });
        cajaHoras.appendChild(b);
      });
    };
    var cargarHoras = function () {
      if (!iFecha.value) return;
      fetch("./?p=horas&fecha=" + encodeURIComponent(iFecha.value) + "&personas=" + encodeURIComponent(iPers.value || "2"), { credentials: "same-origin" })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) { if (d && d.horas) pintarHoras(d.horas); })
        .catch(function () {});
    };
    iFecha.addEventListener("change", cargarHoras); iPers.addEventListener("change", cargarHoras);
    cargarHoras();
  }

  // ---------- Ajustes: aviso de cambios sin guardar ----------
  var fCambios = document.querySelector("[data-avisar-cambios]");
  var sucio = false;
  function marcarCambios() {
    if (!fCambios) return;
    sucio = true;
    var t = fCambios.querySelector("[data-estado-cambios]");
    if (t) t.textContent = "Hay cambios sin guardar";
  }
  if (fCambios) {
    fCambios.addEventListener("input", marcarCambios);
    fCambios.addEventListener("change", marcarCambios);
    fCambios.addEventListener("submit", function () { sucio = false; });
    window.addEventListener("beforeunload", function (e) { if (sucio) { e.preventDefault(); e.returnValue = ""; } });
  }

  // ---------- Ajustes: horario con fichas ----------
  var ed = document.querySelector("[data-editor-horario]");
  if (ed) {
    var cajaTexto = document.querySelector("[data-horas-texto]");
    var dias = Array.prototype.slice.call(document.querySelectorAll("[data-dia]"));
    var NOMBRES = ["L", "M", "X", "J", "V", "S", "D"], LARGOS = ["lunes", "martes", "miércoles", "jueves", "viernes", "sábado", "domingo"];
    var leer = function (t) {   // igual que lista_horas() en PHP
      var m, re = /\b([01]?\d|2[0-3])[:.h]([0-5]\d)\b/g, h = [];
      while ((m = re.exec(t))) { var x = ("0" + m[1]).slice(-2) + ":" + m[2]; if (h.indexOf(x) < 0) h.push(x); }
      return h.sort();
    };
    var listas = dias.map(function (i) { return leer(i.value); });
    var abiertos = listas.map(function (l) { return l.length > 0; });
    var conHoras = listas.filter(function (l) { return l.length; });
    var iguales = conHoras.every(function (l) { return l.join() === (conHoras[0] || []).join(); });
    var comun = (conHoras[0] || []).slice();

    ed.innerHTML = '<p class="etq-ed">Días que se reserva</p><div class="dias-sem"></div>'
      + '<label class="casilla"><input type="checkbox" data-mismo> Mismo horario todos los días abiertos</label>'
      + '<div data-fichas><p class="etq-ed">Horas de llegada</p><div class="turnos-ed"></div>'
      + '<div class="anadir-hora"><label>Añadir hora <input type="time" step="300" data-nueva-hora></label><button type="button" class="boton sec peq" data-anadir-hora>+ Añadir</button></div>'
      + '<p class="ayuda" data-aviso-horas></p></div>';
    var cajaDias = ed.querySelector(".dias-sem"), chkMismo = ed.querySelector("[data-mismo]"), cajaFichas = ed.querySelector("[data-fichas]");
    var turnos = ed.querySelector(".turnos-ed"), aviso = ed.querySelector("[data-aviso-horas]");

    var volcar = function () {   // pasa el horario común a las cajas de texto, que son las que se guardan
      if (!chkMismo.checked) return;
      dias.forEach(function (inp, i) { inp.value = abiertos[i] ? comun.join(", ") : ""; });
      aviso.textContent = abiertos.some(Boolean) && !comun.length ? "Añade al menos una hora: sin horas, los días marcados quedan cerrados." : "";
    };
    var pintar = function () {
      cajaDias.textContent = "";
      NOMBRES.forEach(function (n, i) {
        var b = document.createElement("button");
        b.type = "button"; b.className = "dia-sem"; b.textContent = n;
        b.setAttribute("aria-pressed", abiertos[i] ? "true" : "false");
        b.setAttribute("aria-label", LARGOS[i] + (abiertos[i] ? ": se reserva" : ": cerrado"));
        b.addEventListener("click", function () { abiertos[i] = !abiertos[i]; volcar(); pintar(); marcarCambios(); });
        cajaDias.appendChild(b);
      });
      turnos.textContent = "";
      [["Comida", function (h) { return h < "17:00"; }], ["Cena", function (h) { return h >= "17:00"; }]].forEach(function (t) {
        var hs = comun.filter(t[1]);
        var caja = document.createElement("div"); caja.className = "turno-ed";
        var tt = document.createElement("p"); tt.className = "etq-turno"; tt.textContent = t[0] + (hs.length ? "" : ": sin horas");
        caja.appendChild(tt);
        hs.forEach(function (h) {
          var b = document.createElement("button");
          b.type = "button"; b.className = "ficha-hora"; b.textContent = h + " ×";
          b.setAttribute("aria-label", "Quitar las " + h);
          b.addEventListener("click", function () { comun.splice(comun.indexOf(h), 1); volcar(); pintar(); marcarCambios(); });
          caja.appendChild(b);
        });
        turnos.appendChild(caja);
      });
      cajaTexto.hidden = chkMismo.checked;
      cajaDias.hidden = !chkMismo.checked;
      cajaFichas.hidden = !chkMismo.checked;
    };
    ed.querySelector("[data-anadir-hora]").addEventListener("click", function () {
      var i = ed.querySelector("[data-nueva-hora]"), h = leer(i.value)[0];
      if (!h) { i.focus(); return; }
      if (comun.indexOf(h) < 0) { comun.push(h); comun.sort(); }
      i.value = ""; volcar(); pintar(); marcarCambios();
    });
    ed.querySelector("[data-nueva-hora]").addEventListener("keydown", function (e) {
      if (e.key === "Enter") { e.preventDefault(); ed.querySelector("[data-anadir-hora]").click(); }
    });
    chkMismo.checked = iguales;
    chkMismo.addEventListener("change", function () {
      if (chkMismo.checked) {   // al volver a horario común, se toma el del primer día abierto
        listas = dias.map(function (i) { return leer(i.value); });
        abiertos = listas.map(function (l) { return l.length > 0; });
        comun = (listas.filter(function (l) { return l.length; })[0] || comun).slice();
        volcar();
      }
      pintar();
    });
    ed.hidden = false;
    pintar();
  }

  // ---------- Ajustes: mesas con botones − y + ----------
  var tMesas = document.querySelector(".tabla-mesas");
  if (tMesas) {
    var filas = Array.prototype.slice.call(tMesas.querySelectorAll("[data-fila-mesa]"));
    var vacia = function (f) { return !f.querySelector("select").value && !f.querySelectorAll("input")[0].value && !f.querySelectorAll("input")[1].value; };
    var total = tMesas.parentNode.querySelector("[data-total-plazas]");
    var sumar = function () {
      var m = 0, p = 0;
      filas.forEach(function (f) {
        var i = f.querySelectorAll("input");
        if (f.querySelector("select").value) { m += +i[0].value || 0; p += (+i[0].value || 0) * (+i[1].value || 0); }
      });
      total.textContent = m ? "En total: " + m + (m === 1 ? " mesa, " : " mesas, ") + p + " plazas." : "Sin mesas: la web no controla el aforo por mesas.";
    };
    tMesas.querySelectorAll("input[type=number]").forEach(function (inp) {
      var caja = document.createElement("span"); caja.className = "paso";
      inp.parentNode.insertBefore(caja, inp);
      [["−", -1], null, ["+", 1]].forEach(function (x) {
        if (!x) { caja.appendChild(inp); return; }
        var b = document.createElement("button");
        b.type = "button"; b.textContent = x[0];
        b.setAttribute("aria-label", (x[1] > 0 ? "Sumar uno a " : "Restar uno a ") + inp.getAttribute("aria-label").toLowerCase());
        b.addEventListener("click", function () {
          inp.value = Math.max(0, Math.min(+inp.max || 999, (+inp.value || 0) + x[1]));
          inp.dispatchEvent(new Event("input", { bubbles: true }));
        });
        caja.appendChild(b);
      });
    });
    var primeraVacia = true;
    filas.forEach(function (f) {
      if (vacia(f)) { f.hidden = !primeraVacia || filas.some(function (g) { return !vacia(g); }); primeraVacia = false; }
    });
    var anadir = document.createElement("button");
    anadir.type = "button"; anadir.className = "boton sec peq"; anadir.textContent = "+ Añadir tipo de mesa";
    anadir.addEventListener("click", function () {
      var f = filas.filter(function (g) { return g.hidden; })[0];
      if (f) { f.hidden = false; f.querySelector("select").focus(); }
      if (!filas.some(function (g) { return g.hidden; })) anadir.hidden = true;
    });
    tMesas.parentNode.insertBefore(anadir, total);
    tMesas.addEventListener("input", sumar); tMesas.addEventListener("change", sumar);
    sumar();
  }
})();
