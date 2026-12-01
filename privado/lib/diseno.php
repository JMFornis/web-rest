<?php
/* Pepe Payá · apartado «Diseño»: letras, colores y logo.
 * Lo que se guarda en el panel se convierte en public/data/diseno.css, que todas las páginas cargan
 * después de estilos.css. Solo se escriben los valores que cambian respecto al diseño original, y los
 * colores se comprueban antes de guardar para que los textos se sigan leyendo bien. */
declare(strict_types=1);

const DISENO_DEF = [
    'fuente_marca' => 'Big Shoulders Inline (la del cartel de la puerta)',
    'fuente_titulos' => 'Cormorant Garamond (la de ahora)',
    'fuente_texto' => 'Inter (la de ahora)',
    'color_principal' => '#5e1624',
    'color_acento' => '#c29a52',
    'color_oscuro' => '#170d0e',
    'color_fondo' => '#f6f0e6',
    'logo' => '',
    'logo_tamano' => 'Normal',
    'logo_con_nombre' => true,
];

/** [pila CSS, archivo de letra normal, archivo de negrita (o null)] */
function fuentes_titulos(): array {
    return [
        'Cormorant Garamond (la de ahora)' => ['"Cormorant Garamond", Georgia, "Times New Roman", serif', null, null],
        'Playfair Display' => ['"Playfair Display", Georgia, serif', 'playfair-display-latin-400-normal', 'playfair-display-latin-700-normal'],
        'Lora' => ['"Lora", Georgia, serif', 'lora-latin-400-normal', 'lora-latin-700-normal'],
        'Libre Baskerville' => ['"Libre Baskerville", Georgia, serif', 'libre-baskerville-latin-400-normal', 'libre-baskerville-latin-700-normal'],
        'DM Serif Display' => ['"DM Serif Display", Georgia, serif', 'dm-serif-display-latin-400-normal', null],
        'Montserrat' => ['"Montserrat", system-ui, sans-serif', 'montserrat-latin-400-normal', 'montserrat-latin-700-normal'],
        'Inter' => ['"Inter", system-ui, sans-serif', null, null],
    ];
}
/** Letras para el nombre «pepe payá» (cabecera, portada y pie) */
function fuentes_marca(): array {
    return ['Big Shoulders Inline (la del cartel de la puerta)' => ['"Big Shoulders Inline", "Arial Narrow", sans-serif', null, null]] + fuentes_titulos();
}
function fuentes_texto(): array {
    return [
        'Inter (la de ahora)' => ['"Inter", system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif', null, null],
        'Source Sans 3' => ['"Source Sans 3", system-ui, sans-serif', 'source-sans-3-latin-400-normal', 'source-sans-3-latin-700-normal'],
        'Montserrat' => ['"Montserrat", system-ui, sans-serif', 'montserrat-latin-400-normal', 'montserrat-latin-700-normal'],
        'Lora' => ['"Lora", Georgia, serif', 'lora-latin-400-normal', 'lora-latin-700-normal'],
        'Letra del móvil u ordenador (la más rápida)' => ['system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif', null, null],
    ];
}

function campos_diseno(): array {
    return [
        f('fuente_marca', 'Letra del nombre «pepe payá» (cabecera, portada y pie)', 'select', ['opc' => array_keys(fuentes_marca()), 'def' => DISENO_DEF['fuente_marca']]),
        f('fuente_titulos', 'Letra de los títulos y del nombre', 'select', ['opc' => array_keys(fuentes_titulos()), 'def' => DISENO_DEF['fuente_titulos']]),
        f('fuente_texto', 'Letra del texto (carta, precios, menús)', 'select', ['opc' => array_keys(fuentes_texto()), 'def' => DISENO_DEF['fuente_texto']]),
        f('color_principal', 'Color principal (botones y títulos de la carta)', 'color', ['def' => DISENO_DEF['color_principal']]),
        f('color_acento', 'Color de detalle (el dorado de cabecera, portada y pie)', 'color', ['def' => DISENO_DEF['color_acento']]),
        f('color_oscuro', 'Color de fondo oscuro (cabecera, portada y pie). Tiene que ser muy oscuro', 'color', ['def' => DISENO_DEF['color_oscuro']]),
        f('color_fondo', 'Color de fondo claro (páginas de carta y vinos). Tiene que ser muy claro', 'color', ['def' => DISENO_DEF['color_fondo']]),
        f('logo', 'Logo propio (opcional). Mejor PNG con fondo transparente. Sale junto al nombre en la cabecera, la portada y el pie', 'image'),
        f('logo_tamano', 'Tamaño del logo', 'select', ['opc' => ['Normal', 'Pequeño', 'Grande'], 'def' => 'Normal']),
        f('logo_con_nombre', 'Mostrar el nombre «Pepe Payá» al lado del logo en la cabecera', 'boolean', ['def' => true]),
    ];
}

// ---------- Colores ----------
function rgb(string $hex): array { $h = ltrim($hex, '#'); return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))]; }
function hex(array $c): string { return sprintf('#%02x%02x%02x', ...array_map(fn($v) => max(0, min(255, (int) round($v))), $c)); }
function luminancia(string $hex): float {
    $l = array_map(function ($v) { $v /= 255; return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4; }, rgb($hex));
    return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
}
function contraste(string $a, string $b): float {
    $x = luminancia($a); $y = luminancia($b);
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}
function mezcla(string $a, string $b, float $k): string {
    $x = rgb($a); $y = rgb($b);
    return hex([$x[0] + ($y[0] - $x[0]) * $k, $x[1] + ($y[1] - $x[1]) * $k, $x[2] + ($y[2] - $x[2]) * $k]);
}
/** Oscurece un color hasta que se lea sobre el fondo indicado */
function legible_sobre(string $color, string $fondo, float $min = 4.5): string {
    for ($k = 0; $k <= 1.0001 && contraste($color, $fondo) < $min; $k += 0.04) $color = mezcla($color, '#000000', 0.04);
    return $color;
}

/** Comprueba que los colores elegidos no dejan textos ilegibles. Lanza InvalidArgumentException con un mensaje claro. */
function validar_diseno(array $d): void {
    $d += DISENO_DEF;
    foreach (['color_principal', 'color_acento', 'color_oscuro', 'color_fondo'] as $k)
        if (!preg_match('/^#[0-9a-f]{6}$/', (string) $d[$k])) throw new InvalidArgumentException('Color no válido.');
    $p = $d['color_principal']; $a = $d['color_acento']; $o = $d['color_oscuro']; $f = $d['color_fondo'];
    if (contraste('#a08e80', $o) < 4.5)
        throw new InvalidArgumentException('El «color de fondo oscuro» es demasiado claro: los textos de la cabecera y del pie no se leerían. Elige un tono casi negro (por ejemplo azul noche, verde botella o granate muy oscuro).');
    if (contraste('#6b5a52', $f) < 4.5)
        throw new InvalidArgumentException('El «color de fondo claro» es demasiado oscuro: el texto de la carta no se leería. Elige un tono crema, blanco roto o gris muy claro.');
    if (contraste('#ffffff', $p) < 4.5)
        throw new InvalidArgumentException('El «color principal» es demasiado claro: el texto blanco de los botones no se leería. Prueba un tono más oscuro.');
    if (contraste($p, $f) < 4.5)
        throw new InvalidArgumentException('El «color principal» no se distingue bien del «color de fondo claro». Prueba un tono más oscuro.');
    if (contraste($a, $o) < 4.5)
        throw new InvalidArgumentException('El «color de detalle» no se lee sobre el fondo oscuro. Prueba un tono más claro o más vivo.');
}

/** Genera el CSS: solo lo que cambia respecto al diseño original. Con todo por defecto queda vacío. */
function css_diseno(array $d): string {
    $d += DISENO_DEF;
    $raiz = '../assets/fonts/';
    $out = []; $vars = []; $caras = [];
    foreach ([['fuente_marca', fuentes_marca(), '--marca'], ['fuente_titulos', fuentes_titulos(), '--serif'], ['fuente_texto', fuentes_texto(), '--sans']] as [$k, $lista, $var]) {
        if (($d[$k] ?? '') === DISENO_DEF[$k] || !isset($lista[$d[$k]])) continue;
        [$pila, $normal, $negrita] = $lista[$d[$k]];
        $vars[] = "$var:$pila";
        $familia = preg_match('/^"([^"]+)"/', $pila, $m) ? $m[1] : null;
        if ($familia && $normal && !isset($caras[$normal])) {
            $caras[$normal] = '@font-face{font-family:"' . $familia . '";font-style:normal;font-weight:' . ($negrita ? '400 599' : '400 900') . ';font-display:swap;src:url("' . $raiz . $normal . '.woff2") format("woff2")}';
            if ($negrita) $caras[$negrita] = '@font-face{font-family:"' . $familia . '";font-style:normal;font-weight:600 900;font-display:swap;src:url("' . $raiz . $negrita . '.woff2") format("woff2")}';
        }
    }
    $p = $d['color_principal']; $a = $d['color_acento']; $o = $d['color_oscuro']; $f = $d['color_fondo'];
    if ($p !== DISENO_DEF['color_principal']) {
        $hover = mezcla($p, '#ffffff', 0.12);
        if (contraste('#ffffff', $hover) < 4.5) $hover = mezcla($p, '#000000', 0.15);
        $vars[] = "--vino:$p"; $vars[] = "--vino-2:$hover"; $vars[] = '--vino-claro:' . mezcla($p, '#ffffff', 0.28);
    }
    if ($a !== DISENO_DEF['color_acento'] || $f !== DISENO_DEF['color_fondo']) {
        $vars[] = "--oro:$a";
        $vars[] = '--oro-texto:' . legible_sobre(legible_sobre(mezcla($a, '#000000', 0.35), $f), '#fffcf7');
    }
    if ($o !== DISENO_DEF['color_oscuro']) { $vars[] = "--noche:$o"; $vars[] = '--noche-2:' . mezcla($o, $p, 0.12); $vars[] = '--noche-pie:' . mezcla($o, '#000000', 0.3); }
    if ($f !== DISENO_DEF['color_fondo']) { $vars[] = "--papel:$f"; $vars[] = '--crema:' . mezcla($f, '#000000', 0.03); }
    if ($vars) $out[] = ':root{' . implode(';', $vars) . '}';
    // Las letras normales son mucho más anchas que la del cartel: se reduce el tamaño del nombre para que quepa
    if (($d['fuente_marca'] ?? DISENO_DEF['fuente_marca']) !== DISENO_DEF['fuente_marca'])
        $out[] = '.logo>span{font-size:1.5rem;line-height:1}.hero h1{font-size:clamp(3.2rem,12vw,8rem);line-height:1}.pie .marca-pie span{font-size:2rem}@media (max-width:620px){.logo>span{font-size:1.25rem}}';

    if ($d['logo'] !== '' && preg_match('#^/img/[A-Za-z0-9_\-./]+\.(jpe?g|png|webp)$#i', $d['logo']) && !str_contains($d['logo'], '..')) {
        $esc = ['Pequeño' => 0.8, 'Normal' => 1.0, 'Grande' => 1.3][$d['logo_tamano']] ?? 1.0;
        $u = 'url("' . $d['logo'] . '")';
        $alto = round(44 * $esc); $ancho = round(170 * $esc);
        $out[] = '.logo .sello,.hero .sello-grande svg,.pie .marca-pie svg{display:none}';
        $out[] = '.logo::before{content:"";flex:none;width:' . $ancho . 'px;max-width:46vw;height:' . $alto . 'px;background:' . $u . ' left center/contain no-repeat}';
        $out[] = '.hero .sello-grande{display:block;margin:0 auto 26px;width:min(' . round(320 * $esc) . 'px,80vw);height:' . round(110 * $esc) . 'px;background:' . $u . ' center/contain no-repeat}';
        $out[] = '.pie .marca-pie::before{content:"";flex:none;width:' . round(180 * $esc) . 'px;max-width:60vw;height:' . round(56 * $esc) . 'px;background:' . $u . ' left center/contain no-repeat}';
        $tope = empty($d['logo_con_nombre']) ? '60vw' : '32vw';
        $out[] = '@media (max-width:620px){.logo::before{height:' . round(36 * $esc) . 'px;width:' . round(130 * $esc) . 'px;max-width:' . $tope . '}.hero .sello-grande{height:' . round(84 * $esc) . 'px}}';
        if (empty($d['logo_con_nombre'])) $out[] = '.logo>span{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}';
    }
    $cab = "/* Generado por el panel (Carta y web › Diseño). No lo edites a mano: se sobrescribe al guardar. */\n";
    return $cab . implode("\n", array_merge(array_values($caras), $out)) . "\n";
}

function escribir_css_diseno(array $d): void {
    $destino = PUBLICA . '/data/diseno.css';
    $tmp = $destino . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, css_diseno($d), LOCK_EX) === false || !rename($tmp, $destino)) {
        @unlink($tmp);
        throw new RuntimeException('No se pudo guardar el diseño. Revisa los permisos de la carpeta data/.');
    }
}
