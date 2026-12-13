<?php
/* Edición de la carta, vinos, sugerencias, promociones, fotos y datos del local desde /gestion/.
   Cada apartado es un archivo public/data/*.json. Los formularios se generan a partir de estos esquemas
   (los mismos campos que lee app.js). Al guardar se valida todo y se guarda una copia de la versión anterior. */
declare(strict_types=1);

require_once __DIR__ . '/diseno.php';
require_once __DIR__ . '/traducir.php';

const ALERGENOS = ['Gluten', 'Crustáceos', 'Huevo', 'Pescado', 'Cacahuetes', 'Soja', 'Lácteos', 'Frutos secos', 'Apio', 'Mostaza', 'Sésamo', 'Sulfitos', 'Altramuces', 'Moluscos'];

// Moneda de los precios: al escribir solo el número (18 o 18,5) se guarda «18,00 €». Para otro país basta con añadir su forma aquí.
const MONEDAS = [
    '€' => ['simbolo' => '€', 'antes' => false, 'decimal' => ',', 'miles' => '.'],
    '$' => ['simbolo' => '$', 'antes' => true, 'decimal' => '.', 'miles' => ','],
    '£' => ['simbolo' => '£', 'antes' => true, 'decimal' => '.', 'miles' => ','],
];

function formato_precio(string $v, string $moneda): string {
    $n = str_replace(' ', '', $v);
    if (!preg_match('/^\d{1,6}(?:[.,]\d{1,2})?$/', $n)) return $v;   // «S/M», «Consultar» o ya con moneda: tal cual
    $m = MONEDAS[$moneda] ?? MONEDAS['€'];
    $txt = number_format((float) str_replace(',', '.', $n), 2, $m['decimal'], $m['miles']);
    return $m['antes'] ? $m['simbolo'] . $txt : $txt . ' ' . $m['simbolo'];
}

function f(string $n, string $l, string $t = 'string', array $extra = []): array { return ['n' => $n, 'l' => $l, 't' => $t] + $extra; }
function lista(string $n, string $l, array $campos, string $titulo = 'nombre'): array { return ['n' => $n, 'l' => $l, 't' => 'lista', 'campos' => $campos, 'titulo' => $titulo]; }

function campos_vino(): array {
    return [
        f('nombre', 'Vino', 'string', ['req' => true]), f('bodega', 'Bodega'), f('zona', 'Denominación / zona'), f('uva', 'Uva'),
        f('descripcion', 'Nota de cata (opcional)'), f('precio_copa', 'Precio copa (vacío si no se sirve por copa)', 'precio'),
        f('precio_botella', 'Precio botella (solo el número o «Consultar»)', 'precio'), f('destacado', 'Marcar como recomendado', 'boolean', ['def' => false]),
        f('disponible', 'Disponible', 'boolean', ['def' => true]),
    ];
}

/** Pasa los vinos sueltos de cada sección a subsecciones según su «Denominación / zona». Los que no la tienen se quedan donde están. */
function agrupar_vinos_por_zona(array $d): array {
    foreach ($d['secciones'] ?? [] as $i => $s) {
        $subs = $s['subsecciones'] ?? [];
        $sueltos = [];
        foreach ($s['vinos'] ?? [] as $v) {
            $z = trim((string) ($v['zona'] ?? ''));
            if ($z === '') { $sueltos[] = $v; continue; }
            $k = null;
            foreach ($subs as $j => $sub) if (mb_strtolower(trim((string) ($sub['nombre'] ?? ''))) === mb_strtolower($z)) { $k = $j; break; }
            if ($k === null) { $subs[] = ['nombre' => $z, 'nota' => '', 'vinos' => []]; $k = array_key_last($subs); }
            $subs[$k]['vinos'][] = $v;
        }
        $d['secciones'][$i]['vinos'] = $sueltos;
        $d['secciones'][$i]['subsecciones'] = $subs;
    }
    return $d;
}

function esquemas(): array {
    return [
        'sugerencias' => ['icono' => 'estrella', 'titulo' => 'Sugerencias del día', 'desc' => 'Platos fuera de carta. Salen en la portada y arriba de la carta del QR.', 'campos' => [
            f('activo', 'Mostrar sugerencias en la web', 'boolean', ['def' => true]),
            f('titulo', 'Título'),
            f('texto', 'Texto bajo el título'),
            lista('platos', 'Platos sugeridos', [
                f('nombre', 'Plato', 'string', ['req' => true]), f('descripcion', 'Descripción'),
                f('precio', 'Precio (escribe solo el número, ej. 14,50; la moneda se pone sola. O S/M)', 'precio'), f('disponible', 'Disponible', 'boolean', ['def' => true]),
            ]),
        ]],
        'promociones' => ['icono' => 'etiqueta', 'titulo' => 'Promociones', 'desc' => 'Ofertas y eventos. Con fecha «Hasta» desaparecen solas al pasar el día.', 'campos' => [
            lista('promociones', 'Promociones', [
                f('titulo', 'Título', 'string', ['req' => true]), f('texto', 'Texto', 'text'), f('imagen', 'Imagen (opcional)', 'image'),
                f('desde', 'Desde (opcional)', 'date'), f('hasta', 'Hasta (opcional, se oculta sola al pasar la fecha)', 'date'),
                f('activa', 'Activa', 'boolean', ['def' => true]), f('mostrar_en_carta', 'Mostrar también en la carta del QR', 'boolean', ['def' => true]),
            ], 'titulo'),
        ]],
        'carta' => ['icono' => 'plato', 'titulo' => 'Carta de comida', 'desc' => 'La carta del QR de comida. Desmarca «Disponible» si un plato se agota.', 'campos' => [
            f('titulo', 'Título'),
            f('nota_alergenos', 'Nota al pie (alérgenos, IVA…)', 'text'),
            lista('secciones', 'Secciones', [
                f('nombre', 'Nombre de la sección', 'string', ['req' => true]), f('nota', 'Nota de la sección (opcional)'),
                lista('platos', 'Platos', [
                    f('nombre', 'Plato', 'string', ['req' => true]), f('descripcion', 'Descripción (opcional)'),
                    f('precio', 'Precio (escribe solo el número, ej. 18; la moneda se pone sola. O S/M)', 'precio'), f('alergenos', 'Alérgenos', 'multi', ['opc' => ALERGENOS]),
                    f('destacado', 'Marcar como recomendado', 'boolean', ['def' => false]),
                    f('disponible', 'Disponible (desmarca si se agota)', 'boolean', ['def' => true]),
                ]),
            ]),
        ]],
        'vinos' => ['icono' => 'copa', 'titulo' => 'Carta de vinos', 'desc' => 'La carta del QR de vinos. Dentro de cada sección puedes crear subsecciones (D.O., IGP…) para agrupar los vinos.', 'campos' => [
            f('titulo', 'Título'),
            f('nota', 'Nota al pie', 'text'),
            lista('secciones', 'Secciones', [
                f('nombre', 'Sección (Blancos, Tintos…)', 'string', ['req' => true]),
                lista('vinos', 'Vinos', campos_vino()),
                lista('subsecciones', 'Subsecciones: D.O., IGP… (opcional; salen debajo de los vinos sueltos)', [
                    f('nombre', 'Subsección (ej. D.O. Ribeiro, IGP Castilla)', 'string', ['req' => true]),
                    f('nota', 'Nota de la subsección (opcional)'),
                    lista('vinos', 'Vinos', campos_vino()),
                ]),
            ]),
        ]],
        'galeria' => ['icono' => 'camara', 'titulo' => 'Fotos del local', 'desc' => 'Fotos propias del local y de los platos (JPG o PNG, máx. 8 MB; se reducen solas).', 'campos' => [
            lista('fotos', 'Fotos', [f('imagen', 'Foto', 'image', ['req' => true]), f('texto', 'Pie de foto (opcional)')], 'texto'),
        ]],
        'local' => ['icono' => 'info', 'titulo' => 'Datos del local, horario y opiniones', 'desc' => 'Dirección, horario, redes, aviso temporal y datos legales del titular.', 'campos' => [
            f('nombre', 'Nombre'), f('subtitulo', 'Subtítulo'), f('eslogan', 'Frase de portada', 'text'),
            f('foto_portada', 'Foto de portada (opcional)', 'image'),
            f('aviso', 'Aviso temporal (vacaciones, cierre…). Déjalo vacío para no mostrar nada'),
            f('sobre_nosotros', 'Sobre nosotros', 'text'), f('direccion', 'Dirección'), f('cp_ciudad', 'Código postal y ciudad'),
            f('telefono', 'Teléfono'), f('email', 'Email'), f('instagram', 'Instagram (enlace completo)', 'url'), f('facebook', 'Facebook (enlace completo)', 'url'),
            f('moneda', 'Moneda de los precios de la carta', 'select', ['opc' => array_keys(MONEDAS), 'def' => '€']),
            f('reservas_url', 'Enlace de reservas externo (déjalo vacío para usar las reservas de esta web)', 'url'),
            f('titular', 'LEGAL · Titular (nombre o razón social)'), f('nif', 'LEGAL · NIF / CIF'), f('domicilio_fiscal', 'LEGAL · Domicilio social'),
            f('email_legal', 'LEGAL · Email para privacidad y contacto'), f('registro_mercantil', 'LEGAL · Datos del Registro Mercantil (solo sociedades)'),
            lista('horario', 'Horario', [f('dias', 'Días'), f('horas', 'Horas')], 'dias'),
            lista('resenas', 'Opiniones destacadas', [f('texto', 'Opinión', 'text'), f('autor', 'Fuente o autor')], 'autor'),
            f('valoracion', 'Texto de valoración (ej. 4,4 ★ en Google)'),
            f('mapa_lat', 'Latitud del mapa', 'number'), f('mapa_lng', 'Longitud del mapa', 'number'),
        ]],
        'diseno' => ['icono' => 'paleta', 'titulo' => 'Diseño: logo, letras y colores', 'desc' => 'Cambia el logo, el tipo de letra y los colores de toda la web. Si un color no se leería bien, el panel te avisa y no lo guarda.', 'campos' => campos_diseno()],
    ];
}

function ruta_datos(string $nombre): string { return PUBLICA . '/data/' . $nombre . '.json'; }

function leer_contenido(string $nombre): array {
    $f = ruta_datos($nombre);
    $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : [];
    return is_array($d) ? $d : [];
}

/** Limpia un valor según su esquema. Lanza InvalidArgumentException con un mensaje claro si algo no vale. */
function limpiar_campos(array $campos, $datos, string $ruta = ''): array {
    if (!is_array($datos)) $datos = [];
    $res = [];
    foreach ($campos as $c) {
        $v = $datos[$c['n']] ?? null;
        $donde = trim($ruta . ' › ' . $c['l'], ' ›');
        switch ($c['t']) {
            case 'boolean': $res[$c['n']] = $v === null ? (bool) ($c['def'] ?? false) : (bool) $v; break;
            case 'number':
                if ($v === '' || $v === null) { $res[$c['n']] = null; break; }
                if (!is_numeric($v)) throw new InvalidArgumentException("$donde: debe ser un número.");
                $res[$c['n']] = $v + 0; break;
            case 'text': $res[$c['n']] = texto($v ?? '', 4000); break;
            case 'precio': $res[$c['n']] = formato_precio(linea($v ?? '', 60), (string) (leer_contenido('local')['moneda'] ?? '€')); break;
            case 'date':
                $v = linea($v ?? '', 10);
                if ($v !== '' && !fecha_valida($v)) throw new InvalidArgumentException("$donde: fecha no válida.");
                $res[$c['n']] = $v; break;
            case 'url':
                $v = linea($v ?? '', 500);
                if ($v !== '' && !preg_match('#^https?://[^\s<>"]+$#i', $v)) throw new InvalidArgumentException("$donde: tiene que empezar por https://");
                $res[$c['n']] = $v; break;
            case 'image':
                $v = linea($v ?? '', 300);
                if ($v !== '' && (!preg_match('#^/img/[A-Za-z0-9_\-./]+\.(jpe?g|png|webp|gif|svg)$#i', $v) || str_contains($v, '..')))
                    throw new InvalidArgumentException("$donde: imagen no válida (súbela con el botón).");
                $res[$c['n']] = $v; break;
            case 'color':
                $v = strtolower(linea($v ?? '', 7));
                if ($v === '') $v = (string) ($c['def'] ?? '');
                if (!preg_match('/^#[0-9a-f]{6}$/', $v)) throw new InvalidArgumentException("$donde: color no válido (formato #RRGGBB).");
                $res[$c['n']] = $v; break;
            case 'select':
                $v = linea($v ?? '', 120);
                $res[$c['n']] = in_array($v, $c['opc'], true) ? $v : (string) ($c['def'] ?? $c['opc'][0]);
                break;
            case 'multi':
                $v = is_array($v) ? array_values(array_intersect($c['opc'], $v)) : [];
                $res[$c['n']] = $v; break;
            case 'lista':
                $items = [];
                foreach (array_values(is_array($v) ? $v : []) as $i => $it) {
                    if (count($items) >= 500) break;
                    $items[] = limpiar_campos($c['campos'], $it, $donde . ' ' . ($i + 1));
                }
                $res[$c['n']] = $items; break;
            default: $res[$c['n']] = linea($v ?? '', 300);
        }
        if (!empty($c['req']) && ($res[$c['n']] === '' || $res[$c['n']] === null)) throw new InvalidArgumentException("$donde: es obligatorio.");
    }
    // Conserva claves que existan en el archivo pero no en el esquema (por compatibilidad), solo si son texto simple
    foreach ($datos as $k => $v) if (!array_key_exists($k, $res) && is_string($k) && preg_match('/^[a-z_]{1,40}$/', $k) && (is_scalar($v) || $v === null)) $res[$k] = is_string($v) ? linea($v, 300) : $v;
    return $res;
}

/** Guarda un apartado. Devuelve el resultado de la traducción automática (o null si el apartado no se traduce). */
function guardar_contenido(string $nombre, array $datos, string $usuario): ?array {
    $esq = esquemas()[$nombre] ?? null;
    if (!$esq) throw new InvalidArgumentException('Apartado desconocido.');
    $limpio = limpiar_campos($esq['campos'], $datos);
    if ($nombre === 'diseno') validar_diseno($limpio);
    $json = json_encode($limpio, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || strlen($json) > 1_500_000) throw new InvalidArgumentException('El contenido es demasiado grande.');
    $destino = ruta_datos($nombre);
    // Copia de la versión anterior (se guardan las 30 últimas de cada apartado)
    $copias = DATOS . '/copias';
    if (!is_dir($copias)) mkdir($copias, 0700, true);
    if (is_file($destino)) copy($destino, $copias . '/' . $nombre . '-' . date('Ymd-His') . '.json');
    $viejas = glob($copias . '/' . $nombre . '-*.json') ?: [];
    rsort($viejas);
    foreach (array_slice($viejas, 30) as $v) @unlink($v);
    // Escritura atómica: primero a un temporal y luego se renombra
    $tmp = $destino . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false || !rename($tmp, $destino)) {
        @unlink($tmp);
        throw new RuntimeException('No se pudo guardar el archivo. Revisa los permisos de la carpeta data/.');
    }
    if ($nombre === 'diseno') escribir_css_diseno($limpio);
    anotar($usuario, 'Editó ' . $esq['titulo']);
    return in_array($nombre, APARTADOS_TRADUCIBLES, true) ? traducir_pendientes() : null;
}

function copias_de(string $nombre): array {
    $l = glob(DATOS . '/copias/' . $nombre . '-*.json') ?: [];
    rsort($l);
    return array_map(fn($f) => basename($f), $l);
}

/**
 * Sube una imagen: comprueba que de verdad es una imagen, la vuelve a generar (quita datos ocultos y metadatos GPS)
 * y la reduce a 2000 px como máximo. Devuelve la ruta pública "/img/subidas/…".
 */
function subir_imagen(array $f): string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new InvalidArgumentException('No ha llegado ninguna imagen.');
    if ($f['size'] > 8 * 1024 * 1024) throw new InvalidArgumentException('La imagen pesa más de 8 MB.');
    $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$tipo] ?? null;
    if (!$ext || !@getimagesize($f['tmp_name'])) throw new InvalidArgumentException('Solo se admiten fotos JPG, PNG o WebP.');
    $dir = PUBLICA . '/img/subidas';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $nombre = date('Ym') . '-' . bin2hex(random_bytes(6));
    if (function_exists('imagecreatefromstring')) {
        $img = @imagecreatefromstring((string) file_get_contents($f['tmp_name']));
        if (!$img) throw new InvalidArgumentException('La imagen está dañada.');
        if ($ext === 'jpg' && function_exists('exif_read_data')) {   // gira las fotos del móvil según su orientación
            $o = (int) (@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
            if (in_array($o, [3, 6, 8], true)) $img = imagerotate($img, [3 => 180, 6 => -90, 8 => 90][$o], 0);
        }
        $w = imagesx($img); $h = imagesy($img); $max = 2000;
        if (max($w, $h) > $max) {
            $k = $max / max($w, $h);
            $n = imagecreatetruecolor((int) round($w * $k), (int) round($h * $k));
            imagealphablending($n, false); imagesavealpha($n, true);
            imagecopyresampled($n, $img, 0, 0, 0, 0, imagesx($n), imagesy($n), $w, $h);
            $img = $n;
        }
        if ($ext === 'png') { imagesavealpha($img, true); $ok = imagepng($img, "$dir/$nombre.png", 7); }
        elseif ($ext === 'webp' && function_exists('imagewebp')) { $ok = imagewebp($img, "$dir/$nombre.webp", 82); }
        else { $ext = 'jpg'; $ok = imagejpeg($img, "$dir/$nombre.jpg", 82); }
        if (!$ok) throw new RuntimeException('No se pudo guardar la imagen.');
    } else {
        if (!move_uploaded_file($f['tmp_name'], "$dir/$nombre.$ext")) throw new RuntimeException('No se pudo guardar la imagen.');
    }
    return "/img/subidas/$nombre.$ext";
}
