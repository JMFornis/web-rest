/* Pepe Payá · editor de la carta y la web: genera los formularios a partir del esquema y guarda en el servidor */
(function () {
  "use strict";
  var form = document.getElementById("editor");
  if (!form) return;
  var esquema = JSON.parse(document.getElementById("esquema").textContent);
  var datos = JSON.parse(document.getElementById("datos").textContent || "{}");
  var archivo = form.getAttribute("data-archivo");
  var csrf = form.getAttribute("data-csrf");
  var estado = document.getElementById("estado-guardado");
  var cambios = false;
  var uid = 0;

  function el(tag, attrs, hijos) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === "texto") n.textContent = attrs[k];
      else if (k === "clase") n.className = attrs[k];
      else n.setAttribute(k, attrs[k]);
    });
    (hijos || []).forEach(function (h) { if (h) n.appendChild(h); });
    return n;
  }
  function vacio(campos) {
    var o = {};
    campos.forEach(function (c) {
      o[c.n] = c.t === "boolean" ? (c.def !== undefined ? c.def : false) : c.t === "lista" || c.t === "multi" ? [] : c.t === "number" ? null : "";
    });
    return o;
  }

  /* Cada campo devuelve {nodo, valor()} */
  function campo(c, valor) {
    var id = "c" + (++uid);
    if (c.t === "lista") return listaCampo(c, Array.isArray(valor) ? valor : []);
    if (c.t === "boolean") {
      var cb = el("input", { type: "checkbox", id: id });
      cb.checked = valor === undefined || valor === null ? !!c.def : !!valor;
      return { nodo: el("label", { clase: "casilla" }, [cb, document.createTextNode(" " + c.l)]), valor: function () { return cb.checked; } };
    }
    if (c.t === "multi") {
      var marcados = Array.isArray(valor) ? valor : [];
      var cajas = c.opc.map(function (o) {
        var x = el("input", { type: "checkbox", value: o }); x.checked = marcados.indexOf(o) >= 0;
        return x;
      });
      var fs = el("fieldset", { clase: "multi" }, [el("legend", { texto: c.l })].concat(cajas.map(function (x) {
        return el("label", { clase: "chipcheck" }, [x, document.createTextNode(" " + x.value)]);
      })));
      return { nodo: fs, valor: function () { return cajas.filter(function (x) { return x.checked; }).map(function (x) { return x.value; }); } };
    }
    if (c.t === "image") return imagenCampo(c, valor || "", id);
    if (c.t === "select") {
      var sel = el("select", { id: id });
      c.opc.forEach(function (o) { var op = el("option", { value: o, texto: o }); sel.appendChild(op); });
      sel.value = c.opc.indexOf(valor) >= 0 ? valor : (c.def || c.opc[0]);
      return { nodo: el("label", { for: id }, [document.createTextNode(c.l), sel]), valor: function () { return sel.value; } };
    }
    if (c.t === "color") {
      var inicial = /^#[0-9a-fA-F]{6}$/.test(valor || "") ? valor.toLowerCase() : (c.def || "#000000");
      var paleta = el("input", { type: "color", id: id, "aria-label": c.l });
      var codigo = el("input", { type: "text", maxlength: "7", clase: "codigo-color", "aria-label": c.l + " (código)", spellcheck: "false" });
      var original = el("button", { type: "button", clase: "boton sec peq", texto: "Volver al original" });
      paleta.value = inicial; codigo.value = inicial;
      paleta.addEventListener("input", function () { codigo.value = paleta.value; });
      codigo.addEventListener("input", function () { if (/^#[0-9a-fA-F]{6}$/.test(codigo.value)) paleta.value = codigo.value.toLowerCase(); });
      original.addEventListener("click", function () { paleta.value = codigo.value = c.def; marcar(); });
      return {
        nodo: el("div", { clase: "campo-color" }, [el("label", { for: id, texto: c.l }), el("div", { clase: "botones" }, [paleta, codigo, c.def ? original : null])]),
        valor: function () { return /^#[0-9a-fA-F]{6}$/.test(codigo.value) ? codigo.value.toLowerCase() : paleta.value; }
      };
    }
    var input;
    if (c.t === "text") { input = el("textarea", { id: id, rows: "3" }); input.value = valor || ""; }
    else {
      input = el("input", { id: id, type: c.t === "number" ? "number" : c.t === "date" ? "date" : c.t === "url" ? "url" : "text" });
      if (c.t === "number") input.step = "any";
      if (c.t === "url") input.placeholder = "https://…";
      input.value = valor === null || valor === undefined ? "" : valor;
    }
    if (c.req) input.required = true;
    return {
      nodo: el("label", { for: id }, [document.createTextNode(c.l + (c.req ? " *" : "")), input]),
      valor: function () { return c.t === "number" ? (input.value === "" ? null : Number(input.value)) : input.value; }
    };
  }

  function imagenCampo(c, valor, id) {
    var ruta = el("input", { type: "text", id: id, readonly: "readonly", placeholder: "Sin imagen" });
    ruta.value = valor;
    var vista = el("img", { alt: "", clase: "vista" });
    var archivoInput = el("input", { type: "file", accept: "image/jpeg,image/png,image/webp", clase: "oculto" });
    var subir = el("button", { type: "button", clase: "boton sec peq", texto: "Subir foto…" });
    var quitar = el("button", { type: "button", clase: "boton enlace-peligro peq", texto: "Quitar" });
    var msg = el("span", { clase: "ayuda" });
    function pintar() {
      if (ruta.value) { vista.src = ".." + ruta.value; vista.classList.remove("oculto"); quitar.classList.remove("oculto"); }
      else { vista.removeAttribute("src"); vista.classList.add("oculto"); quitar.classList.add("oculto"); }
    }
    subir.addEventListener("click", function () { archivoInput.click(); });
    quitar.addEventListener("click", function () { ruta.value = ""; pintar(); marcar(); });
    archivoInput.addEventListener("change", function () {
      if (!archivoInput.files[0]) return;
      var fd = new FormData(); fd.append("imagen", archivoInput.files[0]);
      msg.textContent = "Subiendo…"; subir.disabled = true;
      fetch("./?p=subir", { method: "POST", body: fd, headers: { "X-CSRF": csrf }, credentials: "same-origin" })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d.ruta) { ruta.value = d.ruta; msg.textContent = "Foto subida. Recuerda pulsar «Guardar cambios»."; pintar(); marcar(); }
          else msg.textContent = d.error || "No se pudo subir.";
        })
        .catch(function () { msg.textContent = "No se pudo subir. Revisa la conexión."; })
        .then(function () { subir.disabled = false; archivoInput.value = ""; });
    });
    pintar();
    return {
      nodo: el("div", { clase: "campo-imagen" }, [el("label", { for: id, texto: c.l + (c.req ? " *" : "") }), vista, ruta, el("div", { clase: "botones" }, [subir, quitar, archivoInput]), msg]),
      valor: function () { return ruta.value; }
    };
  }

  function listaCampo(c, items) {
    var cont = el("div", { clase: "items" });
    var elementos = [];
    function tituloDe(v) { return (v && (v[c.titulo] || v.nombre || v.titulo)) || "(sin nombre)"; }

    function crearItem(v, abierto) {
      var sub = grupo(c.campos, v);
      var titulo = el("span", { clase: "titulo-item", texto: tituloDe(v) });
      var arriba = el("button", { type: "button", clase: "mini", title: "Subir", "aria-label": "Subir", texto: "↑" });
      var abajo = el("button", { type: "button", clase: "mini", title: "Bajar", "aria-label": "Bajar", texto: "↓" });
      var borrar = el("button", { type: "button", clase: "mini peligro", title: "Eliminar", "aria-label": "Eliminar", texto: "✕" });
      var resumen = el("summary", {}, [titulo, el("span", { clase: "controles-item" }, [arriba, abajo, borrar])]);
      var det = el("details", { clase: "item" }, [resumen, sub.nodo]);
      if (abierto) det.open = true;
      var item = { nodo: det, valor: sub.valor };
      sub.nodo.addEventListener("input", function () { titulo.textContent = tituloDe(sub.valor()); });
      function mover(d) {
        var i = elementos.indexOf(item), j = i + d;
        if (j < 0 || j >= elementos.length) return;
        elementos.splice(i, 1); elementos.splice(j, 0, item);
        if (d < 0) cont.insertBefore(det, elementos[j + 1].nodo); else cont.insertBefore(det, elementos[j].nodo.nextSibling);
        marcar();
      }
      arriba.addEventListener("click", function (e) { e.preventDefault(); mover(-1); });
      abajo.addEventListener("click", function (e) { e.preventDefault(); mover(1); });
      borrar.addEventListener("click", function (e) {
        e.preventDefault();
        if (!window.confirm("¿Eliminar «" + tituloDe(sub.valor()) + "»?")) return;
        elementos.splice(elementos.indexOf(item), 1); det.remove(); marcar();
      });
      return item;
    }
    items.forEach(function (v) { var it = crearItem(v, false); elementos.push(it); cont.appendChild(it.nodo); });
    var anadir = el("button", { type: "button", clase: "boton sec peq", texto: "+ Añadir" });
    anadir.addEventListener("click", function () {
      var it = crearItem(vacio(c.campos), true); elementos.push(it); cont.appendChild(it.nodo); marcar();
      var primero = it.nodo.querySelector("input,textarea"); if (primero) primero.focus();
    });
    var fs = el("fieldset", { clase: "lista" }, [el("legend", { texto: c.l + " (" + items.length + ")" }), cont, anadir]);
    return { nodo: fs, valor: function () { return elementos.map(function (x) { return x.valor(); }); } };
  }

  function grupo(campos, v) {
    v = v || {};
    var partes = campos.map(function (c) { return { c: c, f: campo(c, v[c.n]) }; });
    var nodo = el("div", { clase: "grupo" }, partes.map(function (p) { return p.f.nodo; }));
    return {
      nodo: nodo,
      valor: function () {
        var o = {};
        Object.keys(v).forEach(function (k) { o[k] = v[k]; }); // conserva campos extra
        partes.forEach(function (p) { o[p.c.n] = p.f.valor(); });
        return o;
      }
    };
  }

  function marcar() { cambios = true; estado.textContent = "Hay cambios sin guardar"; estado.className = "pendiente"; }

  var raiz = grupo(esquema, datos);
  form.appendChild(raiz.nodo);
  form.addEventListener("input", marcar);
  form.addEventListener("change", marcar);
  form.addEventListener("submit", function (e) { e.preventDefault(); });

  var boton = document.getElementById("guardar");
  boton.addEventListener("click", function () {
    boton.disabled = true; estado.textContent = "Guardando…"; estado.className = "";
    fetch("./?p=guardar&f=" + encodeURIComponent(archivo), {
      method: "POST", credentials: "same-origin",
      headers: { "Content-Type": "application/json", "X-CSRF": csrf },
      body: JSON.stringify(raiz.valor())
    }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (x) {
        if (x.ok) {
          cambios = false; estado.className = "ok";
          var tr = x.d && x.d.traduccion;
          estado.textContent = "✓ Guardado. Ya está en la web." + (tr ? (tr.error ? " Traducción pendiente: " + tr.error : (tr.nuevas ? " Traducido a gallego, inglés, francés, alemán e italiano." : "")) : "");
        }
        else { estado.textContent = "⚠️ " + (x.d.error || "No se pudo guardar."); estado.className = "error"; }
      })
      .catch(function () { estado.textContent = "⚠️ No se pudo guardar. Revisa la conexión."; estado.className = "error"; })
      .then(function () { boton.disabled = false; });
  });
  window.addEventListener("beforeunload", function (e) { if (cambios) { e.preventDefault(); e.returnValue = ""; } });
})();
