<?php
/* Cabecera y pie de las páginas públicas hechas en PHP (reservas), iguales que el resto de la web. */
declare(strict_types=1);

const SELLO_SVG = '<svg viewBox="0 0 64 64" aria-hidden="true" fill="none" stroke="currentColor"><circle cx="32" cy="32" r="30" stroke-width="1.2"/><circle cx="32" cy="32" r="25.5" stroke-width=".8" stroke-dasharray="1.5 2.5"/><text x="32" y="40.5" text-anchor="middle" fill="currentColor" stroke="none" font-family="Cormorant Garamond, Georgia, serif" font-size="24" font-weight="700" letter-spacing="1">PP</text></svg>';

function cabecera_publica(string $titulo, string $descripcion, string $raiz = '../', string $h1 = '', bool $indexar = true): void {
    cabeceras_seguridad(false);
    header('Content-Type: text/html; charset=utf-8');
    $r = e($raiz);
    ?><!doctype html>
<html lang="es" class="no-js" data-raiz="<?= $r ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="strict-origin-when-cross-origin">
<title><?= e($titulo) ?> · Pepe Payá</title>
<meta name="description" content="<?= e($descripcion) ?>">
<meta name="robots" content="<?= $indexar ? 'index, follow' : 'noindex, nofollow' ?>">
<meta property="og:type" content="website">
<meta property="og:locale" content="es_ES">
<meta property="og:site_name" content="Pepe Payá">
<meta property="og:title" content="<?= e($titulo) ?> · Pepe Payá">
<meta property="og:description" content="<?= e($descripcion) ?>">
<meta property="og:image" content="<?= $r ?>img/og-pepepaya.png">
<meta name="theme-color" content="#4a121c">
<link rel="icon" href="<?= $r ?>img/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= $r ?>img/apple-touch-icon.png">
<link rel="manifest" href="<?= $r ?>site.webmanifest">
<link rel="preload" href="<?= $r ?>assets/fonts/cormorant-garamond-latin-600-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $r ?>assets/css/estilos.css?v=20261201b">
<link rel="stylesheet" href="<?= $r ?>assets/css/puerta.css?v=20261203a">
<link rel="stylesheet" href="<?= $r ?>data/diseno.css?v=20261201b">
</head>
<body data-pagina="reservas">
<a class="saltar" href="#contenido">Saltar al contenido</a>
<header class="cabecera">
  <nav class="contenedor" aria-label="Principal">
    <a class="logo" href="<?= $r ?>" aria-label="Pepe Payá, inicio"><span>Pepe Payá<small>Vinoteca · Restaurante</small></span></a>
    <button class="btn-menu" aria-label="Abrir menú" aria-expanded="false" aria-controls="menu-principal"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h10"/></svg></button>
    <ul class="menu" id="menu-principal">
      <li><a href="<?= $r ?>carta/">Carta</a></li>
      <li><a href="<?= $r ?>vinos/">Vinos</a></li>
      <li><a href="<?= $r ?>local/">El local</a></li>
      <li><a href="<?= $r ?>contacto/">Contacto</a></li>
      <li class="cta"><a href="<?= $r ?>reservas/" aria-current="page">Reservar</a></li>
    </ul>
  </nav>
</header>
<div class="cabecera-carta"><p>Pepe Payá · Vinoteca Restaurante</p><h1><?= e($h1 ?: $titulo) ?></h1></div>
<?php
}

function pie_publico(string $raiz = '../', array $scripts = []): void {
    $r = e($raiz);
    ?>
<footer class="pie">
  <div class="contenedor">
    <div class="marca-pie"><span>Pepe Payá</span></div>
    <div class="rejilla" id="pie-datos"></div>
    <div class="legal">
      <div class="enlaces-legales"><a href="<?= $r ?>aviso-legal/">Aviso legal</a><a href="<?= $r ?>privacidad/">Política de privacidad</a><a href="<?= $r ?>cookies/">Política de cookies</a></div>
      <p>Precios con IVA incluido · Información sobre alérgenos disponible en el establecimiento · Hojas de reclamaciones a disposición de los clientes</p>
      © <span id="anio"></span> Pepe Payá · Vinoteca Restaurante · Santiago de Compostela
    </div>
  </div>
</footer>
<script src="<?= $r ?>assets/js/app.js?v=20261201b"></script>
<?php foreach ($scripts as $s): ?><script src="<?= $r . e($s) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
