/* Pepe Payá · panel de gestión: confirmaciones, avisos de reservas nuevas y QR de la verificación en dos pasos */
(function () {
  "use strict";
  // Pedir confirmación antes de acciones delicadas
  document.addEventListener("submit", function (e) {
    var f = e.target.closest("[data-confirmar]");
    if (f && !window.confirm(f.getAttribute("data-confirmar"))) e.preventDefault();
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
  // Avisar de reservas nuevas sin recargar (cada minuto)
  var inicial = parseInt(document.body.getAttribute("data-pendientes") || "0", 10);
  var aviso = document.getElementById("aviso-nuevas");
  var tituloBase = document.title;
  if (aviso && document.querySelector(".barra nav")) {
    setInterval(function () {
      fetch("./?p=contador", { cache: "no-store", credentials: "same-origin" })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (!d) return;
          if (d.pendientes > inicial) { aviso.classList.remove("oculto"); document.title = "(" + d.pendientes + ") " + tituloBase; }
        }).catch(function () {});
    }, 60000);
  }
})();
