<?php
/* Área privada /gestion/: sesiones, acceso con contraseña (+ código 2FA opcional), CSRF y plantilla. */
declare(strict_types=1);

const SESION_INACTIVIDAD = 7200;   // 2 h sin usar el panel → hay que volver a entrar
const SESION_MAXIMA = 43200;       // 12 h como mucho

function iniciar_sesion(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $dir = DATOS . '/sesiones';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    session_save_path($dir);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) SESION_MAXIMA);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '50');
    session_name(cfg('modo_local') ? 'pp_gestion' : '__Host-pp_gestion');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !cfg('modo_local'), 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    $ahora = time();
    if (isset($_SESSION['uid'])) {
        if ($ahora - ($_SESSION['actividad'] ?? 0) > SESION_INACTIVIDAD || $ahora - ($_SESSION['inicio'] ?? 0) > SESION_MAXIMA) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['aviso'] = 'La sesión ha caducado. Vuelve a entrar.';
        } else {
            $_SESSION['actividad'] = $ahora;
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

function entrar_como(array $u): void {
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int) $u['id'], 'inicio' => time(), 'actividad' => time(), 'csrf' => ficha_aleatoria(32)];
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
    $menu = ['reservas' => 'Reservas', 'nueva' => '+ Nueva', 'contenido' => 'Carta y web', 'idiomas' => 'Idiomas', 'ajustes' => 'Ajustes', 'cuenta' => 'Mi cuenta'];
    ?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?= e($titulo) ?> · Gestión Pepe Payá</title>
<link rel="icon" href="../img/favicon.svg" type="image/svg+xml">
<script src="panel-tema.js?v=20261205e"></script>
<link rel="stylesheet" href="panel.css?v=20261205e">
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
<div id="aviso-nuevas" class="flash info oculto" role="status"><a href="./?p=reservas&amp;vista=pendientes">Han entrado reservas nuevas. Pulsa para verlas.</a></div>
<main class="cuerpo">
<?php
    if (!empty($_SESSION['flash'])) {
        [$tipo, $txt] = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<p class="flash ' . e($tipo) . '" role="status">' . e($txt) . '</p>';
    }
}

function pie_panel(array $scripts = ['panel.js']): void {
    echo "</main>\n<footer class=\"pie-panel\"><a href=\"../\" target=\"_blank\" rel=\"noopener\">Ver la web</a> · <a href=\"./?p=registro\">Actividad</a> · <a href=\"./?p=usuarios\">Usuarios</a></footer>\n";
    foreach ($scripts as $s) echo '<script src="' . e($s) . '"></script>' . "\n";
    echo "</body>\n</html>\n";
}
