/* Pepe Payá · generador de códigos QR */
(function(){
  var input = document.getElementById("dominio");
  var guardado = "";
  try { guardado = localStorage.getItem("pp-dominio") || ""; } catch(e) {}
  // Página interna: genera los QR de /carta/ y /vinos/ a partir del dominio de la web
  var publicado = /^https?:$/.test(location.protocol) && !/^(localhost|127\.|192\.168\.)/.test(location.hostname);
  input.value = publicado ? location.origin : (guardado || "https://www.tudominio.es");

  function base(){ var v = input.value.trim().replace(/\/+$/,""); return v + "/"; }
  function pintar(){
    try { localStorage.setItem("pp-dominio", input.value.trim()); } catch(e) {}
    document.querySelectorAll(".qr-tarjeta").forEach(function(t){
      var url = base() + t.getAttribute("data-ruta");
      var qr = qrcode(0, "M"); qr.addData(url); qr.make();
      t.querySelector(".qr").innerHTML = qr.createSvgTag({ cellSize: 8, margin: 2, scalable: true });
      t.querySelector(".url").textContent = url;
      t._qr = qr; t._url = url;
    });
  }
  function bajar(nombre, href){ var a = document.createElement("a"); a.download = nombre; a.href = href; document.body.appendChild(a); a.click(); a.remove(); }
  document.addEventListener("click", function(e){
    var t = e.target.closest(".qr-tarjeta"); if (!t) return;
    var nombre = "qr-pepepaya-" + t.getAttribute("data-nombre");
    if (e.target.hasAttribute("data-svg")) {
      var svg = t._qr.createSvgTag({ cellSize: 20, margin: 2 });
      bajar(nombre + ".svg", "data:image/svg+xml;charset=utf-8," + encodeURIComponent(svg));
    }
    if (e.target.hasAttribute("data-png")) {
      var n = t._qr.getModuleCount(), celda = 24, m = 2, lado = (n + m * 2) * celda;
      var c = document.createElement("canvas"); c.width = c.height = lado;
      var x = c.getContext("2d"); x.fillStyle = "#fff"; x.fillRect(0,0,lado,lado); x.fillStyle = "#000";
      for (var r = 0; r < n; r++) for (var k = 0; k < n; k++) if (t._qr.isDark(r,k)) x.fillRect((k+m)*celda,(r+m)*celda,celda,celda);
      bajar(nombre + ".png", c.toDataURL("image/png"));
    }
  });
  input.addEventListener("input", pintar);
  pintar();
})();
