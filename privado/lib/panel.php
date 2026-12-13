<?php
/* Área privada /gestion/: sesiones, acceso con contraseña (+ código 2FA opcional), CSRF y plantilla. */
declare(strict_types=1);

const SESION_INACTIVIDAD = 7200;   // 2 h sin usar el panel → hay que volver a entrar
const SESION_MAXIMA = 43200;       // 12 h como mucho
const SESION_RECORDAR = 2592000;   // 30 días si se marca «Seguir conectado en este dispositivo» (la app en el iPhone/tableta)

function iniciar_sesion(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $dir = DATOS . '/sesiones';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    session_save_path($dir);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) SESION_RECORDAR);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '50');
    session_name(cfg('modo_local') ? 'pp_gestion' : '__Host-pp_gestion');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !cfg('modo_local'), 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    $ahora = time();
    if (isset($_SESSION['uid'])) {
        $rec = !empty($_SESSION['recordar']);
        if ($ahora - ($_SESSION['actividad'] ?? 0) > ($rec ? SESION_RECORDAR : SESION_INACTIVIDAD) || $ahora - ($_SESSION['inicio'] ?? 0) > ($rec ? SESION_RECORDAR : SESION_MAXIMA)) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['aviso'] = 'La sesión ha caducado. Vuelve a entrar.';
        } else {
            $_SESSION['actividad'] = $ahora;
            if ($rec) cookie_recordar();
        }
    }
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = ficha_aleatoria(32);
}

function usuario_actual(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $q = bd()->prepare('SELECT * FROM usuarios WHERE id = ?');
        $q->execute([(int) $_SESSION['uid']]);
        $u = $q->fetch() ?: null;
    }
    return $u;
}

// La cookie de sesión normal se borra al cerrar la app del iPhone; con «recordar» dura 30 días desde el último uso
function cookie_recordar(): void {
    $p = session_get_cookie_params();
    setcookie(session_name(), session_id(), ['expires' => time() + SESION_RECORDAR, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => $p['samesite']]);
}

function entrar_como(array $u, bool $recordar = false): void {
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int) $u['id'], 'inicio' => time(), 'actividad' => time(), 'csrf' => ficha_aleatoria(32), 'recordar' => $recordar];
    if ($recordar) cookie_recordar();
    bd()->prepare('UPDATE usuarios SET ultimo_acceso = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $u['id']]);
    anotar($u['usuario'], 'Entrada al panel');
    purgar_antiguas();
}

function pendientes_futuras(): int {
    $q = bd()->prepare("SELECT COUNT(*) FROM reservas WHERE estado = 'pendiente' AND fecha >= ?");
    $q->execute([date('Y-m-d')]);
    return (int) $q->fetchColumn();
}

function csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf'] ?? '') . '">'; }
function csrf_ok(): bool {
    $t = (string) ($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? ''));
    if ($t === '' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) return false;
    // Defensa extra: la petición debe venir de esta misma web
    $o = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($o !== '' && $o !== 'null') {
        $host = parse_url($o, PHP_URL_HOST);
        if ($host !== ($_SERVER['HTTP_HOST'] ?? '') && $host !== parse_url((string) cfg('url'), PHP_URL_HOST) && !(cfg('modo_local') && in_array($host, ['localhost', '127.0.0.1'], true))) return false;
    }
    return true;
}

function aviso_flash(string $t, string $tipo = 'ok'): void { $_SESSION['flash'] = [$tipo, $t]; }

// ---------------- 2FA (TOTP, compatible con Google Authenticator, Microsoft Authenticator, 2FAS, etc.) ----------------

function base32_cod(string $b): string {
    $alf = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $s = '';
    foreach (str_split($b) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 5) as $p) $s .= $alf[bindec(str_pad($p, 5, '0'))];
    return $s;
}
function base32_dec(string $s): string {
    $alf = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $b = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) $bits .= str_pad(decbin(strpos($alf, $c)), 5, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 8) as $p) if (strlen($p) === 8) $b .= chr(bindec($p));
    return $b;
}
function totp_codigo(string $secreto32, int $paso): string {
    $h = hash_hmac('sha1', pack('J', $paso), base32_dec($secreto32), true);
    $o = ord($h[19]) & 0xF;
    $n = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Devuelve el paso de tiempo usado si el código es válido (±30 s), o 0. No admite reutilizar un código. */
function totp_valido(string $secreto32, string $codigo, int $ultimo = 0): int {
    $codigo = preg_replace('/\D/', '', $codigo);
    if (strlen($codigo) !== 6) return 0;
    $ahora = intdiv(time(), 30);
    foreach ([0, -1, 1] as $d) {
        $p = $ahora + $d;
        if ($p > $ultimo && hash_equals(totp_codigo($secreto32, $p), $codigo)) return $p;
    }
    return 0;
}

// ---------------- Plantilla del panel ----------------

function cabecera_panel(string $titulo, string $activa = ''): void {
    cabeceras_seguridad(true);
    header('Content-Type: text/html; charset=utf-8');
    $u = usuario_actual();
    $pend = 0;
    if ($u) $pend = pendientes_futuras();
    $menu = ['hoy' => 'Hoy', 'reservas' => 'Reservas', 'nueva' => '+ Nueva', 'contenido' => 'Carta y web', 'idiomas' => 'Idiomas', 'ajustes' => 'Ajustes', 'cuenta' => 'Mi cuenta'];
    ?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?= e($titulo) ?> · Gestión Pepe Payá</title>
<link rel="icon" href="../img/favicon.svg" type="image/svg+xml">
<link rel="manifest" href="manifest.webmanifest" crossorigin="use-credentials">
<link rel="apple-touch-icon" href="../img/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Gestión">
<meta name="theme-color" content="#11181b">
<meta name="author" content="Krecea Gourmet · krecea.com">
<script src="panel-tema.js?v=20261208o"></script>
<link rel="stylesheet" href="panel.css?v=20261208o">
</head>
<body data-pendientes="<?= $pend ?>">
<header class="barra">
  <a class="marca" href="./"><span>Gestión <small>Pepe Payá</small></span></a>
  <?php if ($u): ?>
  <nav aria-label="Panel">
    <?php foreach ($menu as $k => $t): ?>
      <a href="./?p=<?= $k ?>"<?= $activa === $k ? ' aria-current="page"' : '' ?>><?= e($t) ?><?php if ($k === 'reservas' && $pend): ?> <span class="globo" title="Pendientes de confirmar"><?= $pend ?></span><?php endif; ?></a>
    <?php endforeach; ?>
    <button type="button" class="tema" id="cambiar-tema" aria-label="Cambiar a modo oscuro" title="Modo claro / oscuro"><span class="ico-luna" aria-hidden="true">☾</span><span class="ico-sol" aria-hidden="true">☀</span></button>
    <form method="post" action="./?p=salir" class="salir"><?= csrf_campo() ?><button type="submit">Salir</button></form>
  </nav>
  <?php endif; ?>
</header>
<?php if ($u): $actual = fn(string $k) => $activa === $k ? ' aria-current="page"' : ''; ?>
<nav class="barra-inf" aria-label="Menú principal">
  <a href="./?p=hoy"<?= $actual('hoy') ?>><?= ico('hoy') ?>Hoy<?php if ($pend): ?> <span class="globo" title="Pendientes de confirmar"><?= $pend ?></span><?php endif; ?></a>
  <a href="./?p=reservas"<?= $actual('reservas') ?>><?= ico('calendario') ?>Reservas</a>
  <a href="./?p=nueva" class="destacada"<?= $actual('nueva') ?>><span class="circulo"><?= ico('mas') ?></span>Nueva</a>
  <a href="./?p=contenido"<?= $actual('contenido') ?>><?= ico('plato') ?>Carta</a>
  <a href="./?p=ajustes" class="en-tableta"<?= $actual('ajustes') ?>><?= ico('ajustes') ?>Ajustes</a>
  <a href="./?p=idiomas" class="en-tableta"<?= $actual('idiomas') ?>><?= ico('idioma') ?>Idiomas</a>
  <details class="mas-menu">
    <summary<?= in_array($activa, ['cuenta', 'usuarios', 'registro'], true) ? ' class="activa"' : (in_array($activa, ['ajustes', 'idiomas'], true) ? ' class="activa-movil"' : '') ?>><?= ico('menu') ?>Más</summary>
    <div>
      <a href="./?p=ajustes" class="solo-movil"<?= $actual('ajustes') ?>>Ajustes de reservas</a>
      <a href="./?p=idiomas" class="solo-movil"<?= $actual('idiomas') ?>>Idiomas</a>
      <a href="./?p=cuenta"<?= $actual('cuenta') ?>>Mi cuenta</a>
      <a href="./?p=usuarios">Usuarios</a>
      <a href="./?p=registro">Actividad</a>
      <a href="../" target="_blank" rel="noopener">Ver la web</a>
      <button type="button" class="instalar" data-instalar hidden>Instalar como app</button>
      <p class="ayuda-instalar" data-ayuda-instalar hidden>Pulsa <b>Compartir</b> en Safari y luego <b>«Añadir a pantalla de inicio»</b>.</p>
      <?= firma_krecea('firma-menu') ?>
    </div>
  </details>
</nav>
<?php endif; ?>
<div id="aviso-nuevas" class="flash info oculto" role="status"><a href="./?p=reservas&amp;vista=pendientes">Han entrado reservas nuevas. Pulsa para verlas.</a></div>
<main class="cuerpo">
<?php
    if (!empty($_SESSION['flash'])) {
        [$tipo, $txt] = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<p class="flash ' . e($tipo) . '" role="status">' . e($txt) . '</p>';
    }
}

// Firma de quien ha hecho la web (pie del panel y menú «Más» en móvil y tableta)
function firma_krecea(string $clase): string {
    return '<a class="' . $clase . '" href="https://krecea.com" target="_blank" rel="noopener"><span>Desarrollado por <strong>Krecea Gourmet</strong></span><small>con tecnología de Krecea Software</small></a>';
}

function pie_panel(array $scripts = ['panel.js']): void {
    // Antes de entrar, el pie solo enseña el enlace a la web
    $mas = usuario_actual() ? ' · <a href="./?p=registro">Actividad</a> · <a href="./?p=usuarios">Usuarios</a>' : '';
    echo "</main>\n<footer class=\"pie-panel\"><p><a href=\"../\" target=\"_blank\" rel=\"noopener\">Ver la web</a>" . $mas . "</p>" . firma_krecea('firma') . "</footer>\n";
    foreach ($scripts as $s) echo '<script src="' . e($s) . '?v=20261208o"></script>' . "\n";   // la versión obliga a coger el JS nuevo tras actualizar
    echo "</body>\n</html>\n";
}

// Iconos de línea del panel (SVG en el propio HTML, sin emojis: se ven igual en todos los aparatos)
function ico(string $n): string {
    static $d = [
        'calendario' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'mas' => '<path d="M12 5v14M5 12h14"/>',
        'plato' => '<path d="M5 3v8a2 2 0 0 0 4 0V3M7 13v8M17 21V3c-2.2 1.2-3 4-3 7s1 4 3 4"/>',
        'ajustes' => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'idioma' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/>',
        'hoy' => '<path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'llegada' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/>',
        'imprimir' => '<path d="M6 9V3h12v6M6 18H4a1 1 0 0 1-1-1v-6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v6a1 1 0 0 1-1 1h-2"/><rect x="6" y="14" width="12" height="7"/>',
        'sonido' => '<path d="M11 5L6 9H3v6h3l5 4zM15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'alerta' => '<path d="M12 3l10 18H2zM12 10v5M12 18v.5"/>',
        'estrella' => '<path d="M12 3l2.7 5.6 6.1.8-4.5 4.2 1.1 6.1L12 16.8 6.6 19.7l1.1-6.1L3.2 9.4l6.1-.8z"/>',
        'etiqueta' => '<path d="M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9z"/><circle cx="8" cy="8" r="1.5"/>',
        'copa' => '<path d="M7 3h10l-1 6a4 4 0 0 1-8 0zM12 13v8M8 21h8"/>',
        'camara' => '<path d="M4 7h3l2-3h6l2 3h3a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="4"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>',
        'paleta' => '<path d="M12 3a9 9 0 0 0 0 18c1.5 0 2-1 2-2s-1-1.5-1-2.5 1-1.5 2-1.5h2a4 4 0 0 0 4-4c0-4.4-4-8-9-8z"/><circle cx="7.5" cy="11" r="1"/><circle cx="10" cy="7" r="1"/><circle cx="15" cy="7" r="1"/>',
        'comentario' => '<path d="M4 5h16v11H9l-5 4z"/>',
        'telefono' => '<path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2z"/>',
        'correo' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($d[$n] ?? '') . '</svg>';
}
