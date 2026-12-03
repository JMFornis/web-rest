/* Pepe Payá · portada «Bodegón»: escena 3D en tiempo real (three.js, alojado en la web).
   Una botella entra, sirve una copa de vino junto a una tabla de queso, chorizo, uvas y aceitunas,
   y se retira. Después la escena queda quieta; solo se mueve un poco con el ratón.
   Movimiento según Emil Kowalski: una única escena al cargar, curvas de salida suaves,
   nada que se repita, y versión quieta si el sistema pide reducir movimiento. */
import * as THREE from "../vendor/three/three.module.min.js";
import { RoomEnvironment } from "../vendor/three/RoomEnvironment.js";

const caja = document.getElementById("bodegon");
if (caja) iniciar(caja);

function iniciar(caja) {
  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: "high-performance" });
  } catch (e) { caja.classList.add("sin-3d"); return; }
  const reducir = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  const movil = window.matchMedia("(max-width: 760px)").matches;

  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, movil ? 1.5 : 1.75));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.05;
  renderer.shadowMap.enabled = true;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  renderer.domElement.setAttribute("aria-hidden", "true");
  caja.appendChild(renderer.domElement);

  const escena = new THREE.Scene();
  const fondo = new THREE.Color("#1c0b0f");
  escena.background = fondo;
  escena.fog = new THREE.Fog(fondo, 1.1, 2.6);
  const pmrem = new THREE.PMREMGenerator(renderer);
  escena.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
  escena.environmentIntensity = 0.35;

  const camara = new THREE.PerspectiveCamera(32, 1, 0.01, 10);

  /* ---------- Luz: una ventana cálida a la izquierda, contraluz frío detrás ---------- */
  const clave = new THREE.SpotLight("#ffd9a8", 5, 3, 0.6, 0.7, 1.2);
  clave.position.set(-0.55, 0.85, 0.45);
  clave.target.position.set(0.05, 0.05, 0);
  clave.castShadow = true;
  clave.shadow.mapSize.set(movil ? 1024 : 2048, movil ? 1024 : 2048);
  clave.shadow.bias = -0.0004;
  clave.shadow.radius = 6;
  escena.add(clave, clave.target);
  const contra = new THREE.DirectionalLight("#ffd2b0", 0.55);
  contra.position.set(0.6, 0.5, -0.9);
  escena.add(contra);
  escena.add(new THREE.AmbientLight("#ffe6d0", 0.12));

  /* ---------- Texturas pintadas en el momento ---------- */
  function lienzo(w, h, pintar) {
    const c = document.createElement("canvas"); c.width = w; c.height = h;
    pintar(c.getContext("2d"), w, h);
    const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 8;
    return t;
  }
  const azar = (() => { let s = 7; return () => (s = (s * 16807) % 2147483647) / 2147483647; })();
  function vetas(ctx, w, h, base, osc, cla, n) {
    ctx.fillStyle = base; ctx.fillRect(0, 0, w, h);
    for (let i = 0; i < n; i++) {
      const y = azar() * h, amp = 2 + azar() * 10, f = 0.002 + azar() * 0.006;
      ctx.strokeStyle = azar() > 0.5 ? osc : cla; ctx.globalAlpha = 0.15 + azar() * 0.35;
      ctx.lineWidth = 0.6 + azar() * 2.4; ctx.beginPath();
      for (let x = 0; x <= w; x += 8) ctx.lineTo(x, y + Math.sin(x * f + i) * amp);
      ctx.stroke();
    }
    ctx.globalAlpha = 1;
  }
  const texMesa = lienzo(2048, 1024, (c, w, h) => vetas(c, w, h, "#3a2416", "#22140b", "#5a3a24", 260));
  texMesa.wrapS = texMesa.wrapT = THREE.RepeatWrapping; texMesa.repeat.set(2, 2);
  const texTabla = lienzo(1024, 512, (c, w, h) => vetas(c, w, h, "#7a5232", "#55361d", "#8f6440", 140));
  const texChorizo = lienzo(512, 512, (c, w, h) => {
    const g = c.createRadialGradient(w / 2, h / 2, 10, w / 2, h / 2, w / 2);
    g.addColorStop(0, "#9b1f14"); g.addColorStop(0.85, "#7a160e"); g.addColorStop(0.93, "#5b0f0a"); g.addColorStop(1, "#3c0906");
    c.fillStyle = g; c.fillRect(0, 0, w, h);
    for (let i = 0; i < 140; i++) {
      const a = azar() * Math.PI * 2, r = Math.sqrt(azar()) * w * 0.42;
      c.fillStyle = azar() > 0.3 ? "rgba(246,226,214,.9)" : "rgba(200,60,40,.7)";
      c.beginPath(); c.ellipse(w / 2 + Math.cos(a) * r, h / 2 + Math.sin(a) * r, 3 + azar() * 9, 2 + azar() * 6, azar() * 3, 0, 7); c.fill();
    }
  });
  const texEtiqueta = lienzo(1024, 400, (c, w, h) => {
    c.fillStyle = "#efe6d2"; c.fillRect(0, 0, w, h);
    c.fillStyle = "#6b1528"; c.fillRect(0, 0, w, 14); c.fillRect(0, h - 14, w, 14);
    c.fillStyle = "#2a1a14"; c.textAlign = "center";
    c.font = "700 92px 'Big Shoulders Display', 'Arial Narrow', sans-serif"; c.fillText("MENCÍA", w * 0.25, h * 0.52);
    c.font = "500 34px 'Archivo', sans-serif"; c.fillText("Vino tinto · Galicia", w * 0.25, h * 0.72);
  });

  /* ---------- Mesa y tabla ---------- */
  const mesa = new THREE.Mesh(new THREE.PlaneGeometry(4, 4), new THREE.MeshStandardMaterial({ map: texMesa, roughness: 0.55, metalness: 0 }));
  mesa.rotation.x = -Math.PI / 2; mesa.receiveShadow = true; escena.add(mesa);

  const tabla = new THREE.Mesh(new THREE.BoxGeometry(0.34, 0.018, 0.2), new THREE.MeshStandardMaterial({ map: texTabla, roughness: 0.7 }));
  tabla.position.set(0.17, 0.009, -0.06); tabla.rotation.y = -0.18; tabla.castShadow = tabla.receiveShadow = true;
  escena.add(tabla);
  const sobre = new THREE.Group(); sobre.position.set(0.17, 0.018, -0.06); sobre.rotation.y = -0.18; escena.add(sobre);

  // Queso: cuñas con corteza
  const forma = new THREE.Shape(); forma.moveTo(0, 0); forma.lineTo(0.095, 0.022); forma.lineTo(0.095, -0.022); forma.closePath();
  const geoQueso = new THREE.ExtrudeGeometry(forma, { depth: 0.042, bevelEnabled: true, bevelThickness: 0.002, bevelSize: 0.0015, bevelSegments: 2 });
  geoQueso.rotateX(-Math.PI / 2);
  const matQueso = new THREE.MeshPhysicalMaterial({ color: "#e3c070", roughness: 0.78, sheen: 0.15, sheenColor: "#fff2c4" });
  [[-0.1, 0.02, 0.4], [-0.085, -0.035, 0.05], [-0.04, 0.045, 0.9]].forEach(([x, z, r]) => {
    const q = new THREE.Mesh(geoQueso, matQueso); q.position.set(x, 0.002, z); q.rotation.y = r; q.castShadow = q.receiveShadow = true; sobre.add(q);
  });
  // Chorizo en rodajas
  const geoRodaja = new THREE.CylinderGeometry(0.019, 0.019, 0.004, 40);
  const matRodaja = [new THREE.MeshPhysicalMaterial({ color: "#5b130c", roughness: 0.45, clearcoat: 0.4 }),
    new THREE.MeshPhysicalMaterial({ map: texChorizo, roughness: 0.4, clearcoat: 0.5, clearcoatRoughness: 0.3 }),
    new THREE.MeshPhysicalMaterial({ map: texChorizo, roughness: 0.4 })];
  for (let i = 0; i < 7; i++) {
    const r = new THREE.Mesh(geoRodaja, matRodaja); r.position.set(0.03 + i * 0.016, 0.004 + i * 0.0012, 0.045 - i * 0.004);
    r.rotation.set(0.32, 0, -0.1); r.castShadow = r.receiveShadow = true; sobre.add(r);
  }
  // Uvas
  const geoUva = new THREE.SphereGeometry(0.0095, 24, 16);
  const matUva = new THREE.MeshPhysicalMaterial({ color: "#3a0d2a", roughness: 0.28, clearcoat: 1, clearcoatRoughness: 0.35, sheen: 0.6, sheenColor: "#8a6aa0" });
  const uvas = new THREE.InstancedMesh(geoUva, matUva, 22); uvas.castShadow = true;
  const m = new THREE.Matrix4(); let k = 0;
  for (let fila = 0; fila < 5; fila++) for (let j = 0; j < 6 - fila && k < 22; j++, k++) {
    const s = 0.9 + azar() * 0.22;
    m.compose(new THREE.Vector3(0.07 + j * 0.016 + fila * 0.008 + (azar() - 0.5) * 0.004, 0.009 + fila * 0.0095, -0.04 - fila * 0.006 + (azar() - 0.5) * 0.01),
      new THREE.Quaternion(), new THREE.Vector3(s, s * 1.08, s));
    uvas.setMatrixAt(k, m);
  }
  uvas.count = k; sobre.add(uvas);
  // Aceitunas en la mesa
  const geoOliva = new THREE.SphereGeometry(0.008, 20, 14); geoOliva.scale(1, 0.8, 1.35);
  const matOliva = new THREE.MeshPhysicalMaterial({ color: "#5e6a1f", roughness: 0.25, clearcoat: 1, clearcoatRoughness: 0.2 });
  [[0.07, 0.1, 0.3], [0.09, 0.115, 1.4], [0.06, 0.122, 2.2], [0.082, 0.135, 0.8]].forEach(([x, z, r]) => {
    const o = new THREE.Mesh(geoOliva, matOliva); o.position.set(x, 0.0064, z); o.rotation.y = r; o.castShadow = true; escena.add(o);
  });

  /* ---------- La copa ---------- */
  const radioCopa = (y) => { // radio interior del cáliz en función de la altura (y en metros, desde la base)
    const t = THREE.MathUtils.clamp((y - 0.098) / (0.215 - 0.098), 0, 1);
    return 0.0035 + Math.sin(Math.pow(t, 0.62) * Math.PI * 0.62) * 0.043 - t * t * 0.004;
  };
  const perfil = [];
  perfil.push(new THREE.Vector2(0.0001, 0), new THREE.Vector2(0.034, 0), new THREE.Vector2(0.036, 0.0015), new THREE.Vector2(0.033, 0.003),
    new THREE.Vector2(0.006, 0.006), new THREE.Vector2(0.0042, 0.012), new THREE.Vector2(0.0036, 0.09), new THREE.Vector2(0.006, 0.096));
  for (let i = 0; i <= 24; i++) { const y = 0.098 + (0.117 * i) / 24; perfil.push(new THREE.Vector2(radioCopa(y) + 0.0016, y)); }
  for (let i = 24; i >= 0; i--) { const y = 0.098 + (0.117 * i) / 24; perfil.push(new THREE.Vector2(radioCopa(y), Math.max(y, 0.1))); }
  const matCristal = new THREE.MeshPhysicalMaterial({ color: "#ffffff", roughness: 0.03, metalness: 0, transmission: 1, thickness: 0.003, ior: 1.5, specularIntensity: 1, envMapIntensity: 1.6, side: THREE.DoubleSide, transparent: true });
  const copa = new THREE.Mesh(new THREE.LatheGeometry(perfil, 96), matCristal);
  copa.castShadow = true; escena.add(copa);

  // Vino dentro: sólido del cáliz recortado por un plano (nivel) + tapa con la superficie
  const perfilVino = [new THREE.Vector2(0.0001, 0.1)];
  for (let i = 0; i <= 30; i++) { const y = 0.1 + (0.112 * i) / 30; perfilVino.push(new THREE.Vector2(radioCopa(y) - 0.0004, y)); }
  const plano = new THREE.Plane(new THREE.Vector3(0, -1, 0), 0.1);
  const matVino = new THREE.MeshPhysicalMaterial({ color: "#4a0716", roughness: 0.12, clearcoat: 1, clearcoatRoughness: 0.08, sheen: 0.3, sheenColor: "#c0304a", clippingPlanes: [plano] });
  renderer.localClippingEnabled = true;
  const vino = new THREE.Mesh(new THREE.LatheGeometry(perfilVino, 72), matVino);
  escena.add(vino);
  const tapa = new THREE.Mesh(new THREE.CircleGeometry(1, 72), new THREE.MeshPhysicalMaterial({ color: "#2a020a", roughness: 0.03, clearcoat: 1, clearcoatRoughness: 0.02, envMapIntensity: 1.5 }));
  tapa.rotation.x = -Math.PI / 2; escena.add(tapa);

  /* ---------- La botella ---------- */
  const pb = [new THREE.Vector2(0.0001, 0), new THREE.Vector2(0.036, 0), new THREE.Vector2(0.037, 0.004), new THREE.Vector2(0.037, 0.2),
    new THREE.Vector2(0.034, 0.215), new THREE.Vector2(0.022, 0.235), new THREE.Vector2(0.0135, 0.255), new THREE.Vector2(0.0125, 0.3),
    new THREE.Vector2(0.0145, 0.302), new THREE.Vector2(0.0145, 0.31), new THREE.Vector2(0.0001, 0.31)];
  const botella = new THREE.Group();
  const vidrio = new THREE.Mesh(new THREE.LatheGeometry(pb, 72), new THREE.MeshPhysicalMaterial({ color: "#0f2a1c", roughness: 0.08, metalness: 0, transmission: 0.45, thickness: 0.02, ior: 1.5, attenuationColor: "#0b3a22", attenuationDistance: 0.05, clearcoat: 1, envMapIntensity: 1.4 }));
  vidrio.castShadow = true;
  const etiqueta = new THREE.Mesh(new THREE.CylinderGeometry(0.0375, 0.0375, 0.085, 72, 1, true, -Math.PI * 0.55, Math.PI * 1.1),
    new THREE.MeshStandardMaterial({ map: texEtiqueta, roughness: 0.85 }));
  etiqueta.position.y = 0.1;
  const capsula = new THREE.Mesh(new THREE.CylinderGeometry(0.0148, 0.0142, 0.05, 40), new THREE.MeshStandardMaterial({ color: "#5a0f20", roughness: 0.35, metalness: 0.6 }));
  capsula.position.y = 0.282; capsula.visible = false; // la botella ya viene abierta
  botella.add(vidrio, etiqueta, capsula);
  // girar la botella sobre la boca: un grupo pivote en la boca
  const pivote = new THREE.Group(); escena.add(pivote);
  botella.position.y = -0.31; pivote.add(botella);

  // Chorro
  const geoChorro = new THREE.CylinderGeometry(0.0032, 0.0042, 1, 16, 1, true); geoChorro.translate(0, -0.5, 0);
  const chorro = new THREE.Mesh(geoChorro, matVino.clone()); chorro.material.clippingPlanes = []; chorro.visible = false;
  escena.add(chorro);

  /* ---------- Coreografía ---------- */
  const bocaServir = new THREE.Vector3(0.012, 0.285, 0.0);
  const bocaFuera = new THREE.Vector3(0.42, 0.62, -0.05);
  const nivelFinal = 0.152, nivelVacio = 0.1;
  const eOut = (t) => 1 - Math.pow(1 - t, 3.2);
  const eInOut = (t) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
  const tramo = (t, a, b) => THREE.MathUtils.clamp((t - a) / (b - a), 0, 1);
  // segundos
  const T = { entra: [0.2, 1.3], inclina: [1.0, 1.7], chorro: [1.55, 1.75], llena: [1.6, 3.9], corta: [3.7, 4.0], endereza: [3.85, 4.5], sale: [4.3, 5.4] };

  function pose(t) {
    const a = eInOut(tramo(t, ...T.entra)) - eInOut(tramo(t, ...T.sale));
    pivote.position.lerpVectors(bocaFuera, bocaServir, a);
    const inc = eInOut(tramo(t, ...T.inclina)) - eInOut(tramo(t, ...T.endereza));
    pivote.rotation.set(0.05, 0.25, THREE.MathUtils.lerp(-0.35, 1.95, inc)); // 1.95 rad ≈ boca abajo hacia la copa
    pivote.visible = a > 0.001;

    const ll = eOut(tramo(t, ...T.llena));
    const nivel = THREE.MathUtils.lerp(nivelVacio, nivelFinal, ll);
    // la superficie se mueve con el chorro y se calma después (oscilación amortiguada)
    const tr = Math.max(0, t - T.llena[0]);
    const amort = Math.exp(-Math.max(0, t - T.corta[1]) * 1.6);
    const ola = tr > 0 ? 0.09 * Math.sin(tr * 9.5) * amort * (t < T.corta[1] ? 0.55 : 1) : 0;
    const ola2 = tr > 0 ? 0.05 * Math.cos(tr * 7.3) * amort : 0;
    const n = new THREE.Vector3(Math.sin(ola), Math.cos(ola), Math.sin(ola2)).normalize();
    plano.normal.copy(n).negate(); plano.constant = n.dot(new THREE.Vector3(0, nivel, 0));
    tapa.position.set(0, nivel, 0); tapa.quaternion.setFromUnitVectors(new THREE.Vector3(0, 0, 1), n);
    const rr = radioCopa(nivel) - 0.0004; tapa.scale.set(rr * 1.04, rr * 1.04, 1);
    tapa.visible = vino.visible = ll > 0.005;

    // chorro: cae de la boca a la superficie
    const cae = eOut(tramo(t, ...T.chorro)), corta = eOut(tramo(t, ...T.corta));
    chorro.visible = cae > 0 && corta < 1;
    if (chorro.visible) {
      const boca = new THREE.Vector3(0, 0, 0).applyMatrix4(pivote.matrixWorld);
      const largo = Math.max(0.001, (boca.y - nivel) * cae);
      chorro.position.set(boca.x * (1 - corta) + 0.002, boca.y - (boca.y - nivel) * corta, boca.z);
      chorro.scale.set(1 - corta * 0.6, largo * (1 - corta), 1 - corta * 0.6);
    }
  }

  /* ---------- Cámara: encuadre según ancho, deriva lenta y paralaje con el ratón ---------- */
  const mira = new THREE.Vector3(), base = new THREE.Vector3();
  const raton = { x: 0, y: 0, sx: 0, sy: 0 };
  function encuadre() {
    const w = caja.clientWidth, h = caja.clientHeight; if (!w || !h) return;
    renderer.setSize(w, h, false); camara.aspect = w / h;
    const ancho = camara.aspect > 1.2;
    camara.fov = ancho ? 30 : 38;
    // en pantallas anchas la escena se va a la derecha para dejar sitio al texto
    const desplaza = ancho ? Math.min(0.24, (camara.aspect - 1.2) * 0.16 + 0.06) : 0;
    if (ancho) { base.set(0.05 - desplaza, 0.3, 0.92); mira.set(0.08 - desplaza, 0.115, -0.03); }
    else { base.set(0.1, 0.27, 0.72); mira.set(0.1, 0.135, -0.03); }
    camara.updateProjectionMatrix();
  }
  encuadre();
  new ResizeObserver(() => { encuadre(); pedir(); }).observe(caja);
  if (window.matchMedia("(hover: hover) and (pointer: fine)").matches && !reducir) {
    window.addEventListener("pointermove", (e) => {
      raton.x = (e.clientX / window.innerWidth - 0.5) * 2; raton.y = (e.clientY / window.innerHeight - 0.5) * 2; pedir();
    }, { passive: true });
  }

  /* ---------- Bucle: solo dibuja mientras hay algo que mover y la escena se ve ---------- */
  const reloj = new THREE.Clock(false);
  const fin = T.sale[1] + 2.5;
  let tEscena = reducir ? fin : 0, visible = true, pendiente = false, empezado = false;
  function pedir() { if (!pendiente && visible) { pendiente = true; requestAnimationFrame(cuadro); } }
  function cuadro() {
    pendiente = false;
    if (empezado && tEscena < fin) tEscena = Math.min(fin, tEscena + Math.min(reloj.getDelta(), 1 / 20));
    // muelle para el ratón: suave y que llega a reposo
    raton.sx += (raton.x - raton.sx) * 0.06; raton.sy += (raton.y - raton.sy) * 0.06;
    const deriva = reducir ? 0 : Math.sin(Math.min(tEscena, fin) * 0.25) * 0.012;
    camara.position.set(base.x + raton.sx * 0.03 + deriva, base.y - raton.sy * 0.015, base.z);
    if (!reducir && tEscena < 1.4) camara.position.z += (1 - eOut(tEscena / 1.4)) * 0.06; // ligera aproximación al entrar
    camara.lookAt(mira);
    pose(tEscena);
    renderer.render(escena, camara);
    const ratonQuieto = Math.abs(raton.x - raton.sx) + Math.abs(raton.y - raton.sy) < 0.001;
    if (tEscena < fin || !ratonQuieto) pedir();
  }
  new IntersectionObserver((e) => { visible = e[0].isIntersecting; if (visible) { reloj.getDelta(); pedir(); } }).observe(caja);
  document.addEventListener("visibilitychange", () => { if (!document.hidden) reloj.getDelta(); });

  // Empezar cuando la letra de la etiqueta esté lista y el primer cuadro dibujado
  const arranque = () => {
    texEtiqueta.image.getContext("2d"); // repinta la etiqueta con las fuentes ya cargadas
    const c = texEtiqueta.image.getContext("2d"), w = 1024, h = 400;
    c.fillStyle = "#efe6d2"; c.fillRect(0, 0, w, h); c.fillStyle = "#6b1528"; c.fillRect(0, 0, w, 14); c.fillRect(0, h - 14, w, 14);
    c.fillStyle = "#2a1a14"; c.textAlign = "center";
    c.font = "700 92px 'Big Shoulders Display', 'Arial Narrow', sans-serif"; c.fillText("MENCÍA", w * 0.25, h * 0.52);
    c.font = "500 34px 'Archivo', sans-serif"; c.fillText("Vino tinto · Galicia", w * 0.25, h * 0.72);
    texEtiqueta.needsUpdate = true;
    caja.classList.add("listo");
    empezado = true; reloj.start(); pedir();
  };
  pose(tEscena); renderer.render(escena, camara);
  (document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve()).then(() => setTimeout(arranque, 250));
}
