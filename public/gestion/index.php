<?php
/* Pepe Payá · área privada de gestión: reservas, carta y web, ajustes y usuarios */
declare(strict_types=1);
define('PUBLICA', dirname(__DIR__));
require PUBLICA . '/../privado/lib/inicio.php';
require PRIVADA . '/lib/plantilla.php';
require PRIVADA . '/lib/panel.php';
require PRIVADA . '/lib/contenido.php';
require PRIVADA . '/lib/informes.php';

iniciar_sesion();
$p = preg_replace('/[^a-z0-9_]/', '', (string) ($_GET['p'] ?? 'hoy'));
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$hay_usuarios = (int) bd()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0;

if ($post && !csrf_ok()) {
    if (str_starts_with((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') || $p === 'subir') json_salida(['error' => 'La sesión ha caducado. Recarga la página.'], 403);
    aviso_flash('El formulario ha caducado. Inténtalo de nuevo.', 'error');
    redirigir('./?p=' . $p);
}

// ======================= Primera instalación =======================
if (!$hay_usuarios) {
    $error = '';
    if ($post) {
        $clave_inst = (string) cfg('clave_instalacion', '');
        if (!limite_ok('instalar|' . huella_ip(), 5, 3600)) $error = 'Demasiados intentos. Espera una hora.';
        elseif (strlen($clave_inst) < 12 || !hash_equals($clave_inst, (string) ($_POST['clave_instalacion'] ?? ''))) $error = 'La clave de instalación no coincide con la de privado/config.php (mínimo 12 caracteres).';
        else {
            $err = validar_nuevo_usuario($_POST);
            if ($err) $error = $err;
            else {
                $u = crear_usuario($_POST);
                anotar($u['usuario'], 'Instalación: primer usuario creado');
                entrar_como($u);
                aviso_flash('¡Listo! Ya puedes gestionar la web. Te recomendamos activar la verificación en dos pasos en «Mi cuenta».');
                redirigir('./?p=cuenta');
            }
        }
    }
    cabecera_panel('Instalación');
    ?>
    <section class="tarjeta estrecha">
      <h1>Crear el primer usuario</h1>
      <p>Esta pantalla solo aparece una vez. Escribe la <strong>clave de instalación</strong> que pusiste en <code>privado/config.php</code> y elige tu usuario y contraseña.</p>
      <?php if ($error): ?><p class="flash error"><?= e($error) ?></p><?php endif; ?>
      <form method="post" action="./" class="form">
        <?= csrf_campo() ?>
        <label>Clave de instalación <input type="password" name="clave_instalacion" required autocomplete="off"></label>
        <?= campos_usuario() ?>
        <button class="boton" type="submit">Crear usuario y entrar</button>
      </form>
    </section>
    <?php
    pie_panel([]);
    exit;
}

// ======================= Acceso =======================
if ($p === 'salir' && $post) {
    if ($u = usuario_actual()) anotar($u['usuario'], 'Salida del panel');
    $_SESSION = [];
    session_regenerate_id(true);
    redirigir('./');
}

// Hoja del día con enlace firmado y caducidad de 1 hora: la app instalada en iPhone y iPad no puede imprimir,
// así que la hoja se abre en Safari, que no comparte la sesión con la app
$hoja_firmada = $p === 'imprimir' && !$post && fecha_valida((string) ($_GET['fecha'] ?? '')) && (int) ($_GET['x'] ?? 0) >= time()
    && firma_valida('hoja|' . $_GET['fecha'] . '|' . (int) $_GET['x'], (string) ($_GET['f'] ?? ''));
if (!usuario_actual() && !$hoja_firmada) {
    $error = '';
    $paso2 = !empty($_SESSION['2fa_uid']) && time() - (int) ($_SESSION['2fa_t'] ?? 0) < 300;
    if ($post && $p === 'entrar') {
        $usuario = linea($_POST['usuario'] ?? '', 60);
        $clave_ip = 'login-ip|' . huella_ip();
        $clave_us = 'login-us|' . mb_strtolower($usuario);
        if (!limite_ok($clave_ip, 10, 900, false) || !limite_ok($clave_us, 5, 900, false)) {
            $error = 'Demasiados intentos fallidos. Espera 15 minutos.';
        } else {
            $q = bd()->prepare('SELECT * FROM usuarios WHERE usuario = ?');
            $q->execute([$usuario]);
            $u = $q->fetch();
            // Si el usuario no existe se comprueba igualmente una contraseña ficticia (mismo tiempo de respuesta)
            $ok = password_verify((string) ($_POST['clave'] ?? ''), $u ? $u['clave_hash'] : password_hash('sin-usuario', PASSWORD_DEFAULT));
            if ($u && $ok) {
                if (password_needs_rehash($u['clave_hash'], PASSWORD_DEFAULT)) {
                    bd()->prepare('UPDATE usuarios SET clave_hash = ? WHERE id = ?')->execute([password_hash((string) $_POST['clave'], PASSWORD_DEFAULT), $u['id']]);
                }
                limite_borrar($clave_us);
                if ($u['totp_secreto']) {
                    session_regenerate_id(true);
                    $_SESSION['2fa_uid'] = (int) $u['id'];
                    $_SESSION['2fa_t'] = time();
                    $_SESSION['2fa_recordar'] = !empty($_POST['recordar']);
                    redirigir('./?p=codigo');
                }
                entrar_como($u, !empty($_POST['recordar']));
                redirigir('./');
            }
            limite_ok($clave_ip, 10, 900); limite_ok($clave_us, 5, 900);
            anotar($usuario ?: '(vacío)', 'Intento de acceso fallido', 'huella IP ' . huella_ip());
            $error = 'Usuario o contraseña incorrectos.';
        }
    } elseif ($post && $p === 'codigo' && $paso2) {
        $q = bd()->prepare('SELECT * FROM usuarios WHERE id = ?');
        $q->execute([(int) $_SESSION['2fa_uid']]);
        $u = $q->fetch();
        if (!limite_ok('2fa|' . $_SESSION['2fa_uid'], 5, 900)) { $error = 'Demasiados intentos. Espera 15 minutos.'; }
        elseif ($u && ($paso = totp_valido($u['totp_secreto'], (string) ($_POST['codigo'] ?? ''), (int) $u['totp_ultimo']))) {
            bd()->prepare('UPDATE usuarios SET totp_ultimo = ? WHERE id = ?')->execute([$paso, $u['id']]);
            limite_borrar('2fa|' . $u['id']);
            entrar_como($u, !empty($_SESSION['2fa_recordar']));
            redirigir('./');
        } else { $error = 'Código incorrecto o caducado.'; }
    }
    cabecera_panel('Entrar');
    $aviso = $_SESSION['aviso'] ?? ''; unset($_SESSION['aviso']);
    ?>
    <section class="tarjeta estrecha">
      <?php if ($aviso): ?><p class="flash info"><?= e($aviso) ?></p><?php endif; ?>
      <?php if ($error): ?><p class="flash error" role="alert"><?= e($error) ?></p><?php endif; ?>
      <?php if ($paso2 && $p === 'codigo'): ?>
        <h1>Verificación en dos pasos</h1>
        <form method="post" action="./?p=codigo" class="form">
          <?= csrf_campo() ?>
          <label>Código de 6 cifras de tu aplicación de autenticación
            <input type="text" name="codigo" inputmode="numeric" pattern="[0-9 ]{6,7}" autocomplete="one-time-code" required autofocus></label>
          <button class="boton" type="submit">Entrar</button>
        </form>
      <?php else: ?>
        <h1>Entrar en la gestión</h1>
        <form method="post" action="./?p=entrar" class="form">
          <?= csrf_campo() ?>
          <label>Usuario <input type="text" name="usuario" required autocomplete="username" autocapitalize="none" autofocus></label>
          <label>Contraseña <input type="password" name="clave" required autocomplete="current-password"></label>
          <label class="casilla"><input type="checkbox" name="recordar" value="1" checked> <span>Seguir conectado en este dispositivo (30 días) <span class="ayuda">Desmárcalo en un ordenador compartido.</span></span></label>
          <button class="boton" type="submit">Entrar</button>
        </form>
      <?php endif; ?>
    </section>
    <?php
    pie_panel([]);
    exit;
}

// ======================= Dentro del panel =======================
$U = usuario_actual();
$yo = $U['usuario'] ?? '';
if ($U) enviar_recordatorios();   // de reserva por si el cron del hosting no se ejecuta

function campos_usuario(bool $con_usuario = true): string {
    return ($con_usuario ? '<label>Usuario <input type="text" name="usuario" required pattern="[A-Za-z0-9._\-]{3,40}" autocomplete="username" autocapitalize="none"></label>
        <label>Nombre <input type="text" name="nombre" maxlength="60"></label>' : '')
        . '<label>Contraseña nueva <span class="ayuda">(mínimo 12 caracteres; mejor una frase)</span><input type="password" name="clave" required minlength="12" autocomplete="new-password"></label>
        <label>Repite la contraseña <input type="password" name="clave2" required minlength="12" autocomplete="new-password"></label>';
}
function validar_clave(array $p): string {
    $c = (string) ($p['clave'] ?? '');
    if (mb_strlen($c) < 12) return 'La contraseña debe tener al menos 12 caracteres.';
    if ($c !== (string) ($p['clave2'] ?? '')) return 'Las dos contraseñas no coinciden.';
    if (preg_match('/^(.)\1+$/', $c) || in_array(mb_strtolower($c), ['pepepaya1234', 'contraseña123', '123456789012', 'password1234'], true)) return 'Esa contraseña es demasiado fácil.';
    return '';
}
function validar_nuevo_usuario(array $p): string {
    if (!preg_match('/^[A-Za-z0-9._\-]{3,40}$/', (string) ($p['usuario'] ?? ''))) return 'El usuario debe tener entre 3 y 40 letras, números, puntos o guiones.';
    $q = bd()->prepare('SELECT 1 FROM usuarios WHERE usuario = ?'); $q->execute([$p['usuario']]);
    if ($q->fetch()) return 'Ese usuario ya existe.';
    return validar_clave($p);
}
function crear_usuario(array $p): array {
    bd()->prepare('INSERT INTO usuarios (usuario, nombre, clave_hash, creado) VALUES (?, ?, ?, ?)')
        ->execute([$p['usuario'], linea($p['nombre'] ?? '', 60), password_hash((string) $p['clave'], PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
    $q = bd()->prepare('SELECT * FROM usuarios WHERE id = ?'); $q->execute([(int) bd()->lastInsertId()]);
    return $q->fetch();
}

// Fecha guardada → texto; si el valor no es una fecha (p. ej. «demo» en los datos de ejemplo) no rompe la página
function fecha_txt(string $v, string $formato): string { $t = strtotime($v); return $t === false ? '' : date($formato, $t); }
function chip_estado(string $e): string { return '<span class="chip ' . e($e) . '">' . e(ESTADOS[$e] ?? $e) . '</span>'; }
function tel_enlace(string $t): string { return '<a href="tel:' . e(preg_replace('/[^\d+]/', '', $t)) . '">' . e($t) . '</a>'; }
/** Enlace de WhatsApp (wa.me) con el mensaje ya escrito. Se abre en el WhatsApp del móvil u ordenador de quien lo pulsa; la web no envía nada. */
function wa_enlace(array $r): string {
    $t = trim((string) $r['telefono']);
    $n = preg_replace('/\D/', '', $t);
    if (str_starts_with($n, '00')) $n = substr($n, 2);
    elseif ($t !== '' && $t[0] !== '+' && strlen($n) === 9) $n = '34' . $n;   // número español sin prefijo
    if (strlen($n) < 10 || strlen($n) > 15) return '';
    $nombre = trim(explode(' ', trim((string) $r['nombre']))[0] ?? '');
    $cuando = fecha_larga($r['fecha']);
    $cuando = preg_replace('/ de \d{4}$/', '', $cuando);
    $pers = (int) $r['personas'] . ((int) $r['personas'] === 1 ? ' persona' : ' personas');
    $hola = 'Hola' . ($nombre !== '' ? ' ' . $nombre : '') . ', ';
    switch ($r['estado']) {
        case 'rechazada':
            $txt = $hola . 'te escribimos de Pepe Payá. Lo sentimos mucho, pero no podemos atender tu reserva para el ' . $cuando . ' a las ' . $r['hora'] . '. Si quieres, buscamos otra hora.';
            break;
        case 'cancelada':
            $txt = $hola . 'te escribimos de Pepe Payá. Tu reserva para el ' . $cuando . ' a las ' . $r['hora'] . ' ha quedado anulada. ¡Esperamos verte pronto!';
            break;
        default:
            $txt = $hola . 'te confirmamos tu reserva en Pepe Payá para el ' . $cuando . ' a las ' . $r['hora'] . ', ' . $pers . '. ¡Te esperamos! Si no puedes venir, avísanos por aquí, por favor.';
    }
    return 'https://wa.me/' . $n . '?text=' . rawurlencode($txt);
}
function boton_wa(array $r, string $clase = 'boton wa peq'): string {
    $u = wa_enlace($r);
    if ($u === '') return '';
    return '<a class="' . e($clase) . '" href="' . e($u) . '" target="_blank" rel="noopener noreferrer" title="Abre WhatsApp con el mensaje ya escrito">WhatsApp</a>';
}
/** Ocupación del día por turno (comida / cena) y zona, según las mesas configuradas */
function resumen_ocupacion(string $fecha): string {
    $q = bd()->prepare("SELECT hora, personas, zona FROM reservas WHERE fecha = ? AND estado IN ('pendiente','confirmada')");
    $q->execute([$fecha]);
    $filas = $q->fetchAll();
    $aj = ajustes_reservas();
    $h = '<div class="ocupacion">';
    foreach (['Comida' => [0, 17 * 60], 'Cena' => [17 * 60, 24 * 60]] as $turno => [$a, $b]) {
        $partes = [];
        foreach (zonas_local($aj) as $z) {
            $mesas = mesas_de_zona($z, $aj);
            $usadas = array_filter($filas, fn($r) => $r['zona'] === $z && minutos($r['hora']) >= $a && minutos($r['hora']) < $b);
            $pers = array_sum(array_column($usadas, 'personas'));
            $partes[] = '<span>' . e(ZONAS[$z]) . ': <strong>' . ($z === 'barra' ? $pers . '/' . array_sum($mesas) . '</strong> taburetes' : count($usadas) . '/' . count($mesas) . '</strong> mesas') . '</span>';
        }
        $h .= '<p><b>' . $turno . '</b> ' . implode(' ', $partes) . '</p>';
    }
    return $h . '<p class="nota">Cuenta las reservas pendientes y confirmadas del turno. Una mesa puede usarse dos veces si las horas no se solapan.</p></div>';
}
/** Logo para la hoja impresa: el del apartado Diseño o, si no hay, img/marca/logo.svg (oscuro, se ve en papel). '' = sin logo */
function logo_hoja(): string {
    $l = (string) (leer_contenido('diseno')['logo'] ?? '');
    if ($l !== '' && preg_match('#^/img/[A-Za-z0-9_\-./]+\.(jpe?g|png|webp|svg)$#i', $l) && !str_contains($l, '..') && is_file(PUBLICA . $l)) return '..' . $l;
    return is_file(PUBLICA . '/img/marca/logo.svg') ? '../img/marca/logo.svg' : '';
}
/** Estado de las reservas por la web de un día, por turno: abierto, completo (sin sitio) o cerrado a mano, con el botón para cambiarlo */
function bloque_completo(string $fecha, string $volver): string {
    if ($fecha < date('Y-m-d')) return '';
    $horas = horas_disponibles($fecha, 1);
    $h = '';
    foreach (TURNOS as $t => $nombre) {
        $del = array_filter($horas, fn($x) => turno_de($x['hora']) === $t);
        $cerrado = turno_cerrado($fecha, $t);
        if (!$del && !$cerrado) continue;
        $lleno = !$cerrado && !array_filter($del, fn($x) => $x['libre']);
        $estado = $cerrado ? '<span class="chip completo">Completo</span> cerrado a mano' : ($lleno ? '<span class="chip completo">Completo</span> no queda sitio' : '<span class="chip abierto">Abierto</span>');
        $h .= '<form method="post" action="./?p=completo" class="turno-web">' . csrf_campo()
            . '<input type="hidden" name="fecha" value="' . e($fecha) . '"><input type="hidden" name="turno" value="' . $t . '"><input type="hidden" name="volver" value="' . e($volver) . '">'
            . '<span><b>' . $nombre . '</b> ' . $estado . '</span>'
            . ($cerrado ? '<button class="boton sec peq" name="cerrar" value="0">Volver a abrir</button>'
                        : ($lleno ? '' : '<button class="boton sec peq" name="cerrar" value="1">Marcar completo</button>'))
            . '</form>';
    }
    return $h === '' ? '' : '<div class="reservas-web"><p class="nota">Reservas por la web</p>' . $h . '</div>';
}
function texto_dia_mes(string $ymd): string { $t = strtotime($ymd); return (int) date('j', $t) . ' de ' . MESES[(int) date('n', $t) - 1]; }
function contar_reservas(array $filas): string { $n = count($filas); return $n . ($n === 1 ? ' reserva' : ' reservas'); }

/** ¿El comentario o las notas hablan de alergias o intolerancias? */
function hay_alergia(string $t): bool { return (bool) preg_match('/alerg|cel[ií]ac|intoleran|gluten|lactosa|frutos secos|cacahuet|marisco|anafil/iu', $t); }
function chip_alergia(array $r): string {
    return hay_alergia($r['comentarios'] . ' ' . $r['notas_internas']) ? ' <span class="chip alergia" title="El comentario habla de alergias o intolerancias">' . ico('alerta') . 'Alergia</span>' : '';
}
/** Botón «Ha llegado» (o la hora de llegada, que se puede deshacer). Solo para reservas confirmadas de hoy. */
function boton_llegada(array $r, string $volver): string {
    if ($r['estado'] !== 'confirmada' || $r['fecha'] !== date('Y-m-d')) return '';
    $ya = $r['llegada'] !== '';
    return '<form method="post" action="./?p=llegada" class="llegada">' . csrf_campo() . '<input type="hidden" name="id" value="' . (int) $r['id'] . '">'
        . '<input type="hidden" name="volver" value="' . e($volver) . '">'
        . '<button class="boton peq ' . ($ya ? 'llego' : 'sec') . '" type="submit"' . ($ya ? ' title="Pulsa para deshacer"' : '') . '>'
        . ($ya ? ico('check') . ' Llegó ' . e(fecha_txt($r['llegada'], 'H:i')) : ico('llegada') . ' Ha llegado') . '</button></form>';
}
/** Horas de un día para el panel y si queda sitio. Sin los límites de la web (antelación, días vista): el personal puede apuntar a cualquier hora. */
function horas_panel(string $fecha, int $personas): array {
    $aj = ajustes_reservas();
    if (!fecha_valida($fecha) || isset(fechas_cerradas((string) $aj['cerrado'])[$fecha])) return [];
    $res = [];
    foreach (lista_horas((string) ($aj['horas'][date('N', strtotime($fecha))] ?? '')) as $h) {
        $libre = true;
        if (hay_mesas($aj)) $libre = zona_para($fecha, $h, $personas, '', $aj) !== null;
        elseif ((int) $aj['aforo_hora'] > 0) $libre = ocupacion($fecha, $h) + $personas <= (int) $aj['aforo_hora'];
        $res[] = ['hora' => $h, 'libre' => $libre];
    }
    return $res;
}
/** Otras reservas del mismo cliente, buscadas por los últimos 9 dígitos del teléfono */
function historial_cliente(array $r): array {
    $tel = substr(preg_replace('/\D/', '', (string) $r['telefono']), -9);
    if (strlen($tel) < 6) return [];
    $q = bd()->prepare('SELECT id, fecha, hora, personas, estado, telefono FROM reservas WHERE id <> ? AND telefono LIKE ? ORDER BY fecha DESC');
    $q->execute([$r['id'], '%' . substr($tel, -4) . '%']);
    return array_values(array_filter($q->fetchAll(), fn($x) => substr(preg_replace('/\D/', '', (string) $x['telefono']), -9) === $tel));
}

/** Calendario de un mes (AAAA-MM) con los días que tienen reservas marcados. Cada día lleva a su lista. */
function calendario_mes(string $mes, string $sel): string {
    $primero = new DateTimeImmutable($mes . '-01');
    $ultimo = $primero->modify('last day of this month');
    $q = bd()->prepare("SELECT fecha, COUNT(*) AS n, SUM(personas) AS p, SUM(estado = 'pendiente') AS pend
                        FROM reservas WHERE fecha BETWEEN ? AND ? AND estado IN ('pendiente','confirmada') GROUP BY fecha");
    $q->execute([$primero->format('Y-m-d'), $ultimo->format('Y-m-d')]);
    $datos = [];
    foreach ($q->fetchAll() as $f) $datos[$f['fecha']] = $f;
    $aj = ajustes_reservas();
    $cerradas = fechas_cerradas((string) $aj['cerrado']);
    $hoy = date('Y-m-d');
    $mesAnt = $primero->modify('-1 month')->format('Y-m'); $mesSig = $primero->modify('+1 month')->format('Y-m');
    $enlace = fn(string $m) => './?p=reservas&amp;fecha=' . e($sel) . '&amp;mes=' . $m;
    $h = '<section class="calendario" aria-label="Calendario de reservas">';
    $h .= '<div class="cal-cab"><a class="boton sec peq" href="' . $enlace($mesAnt) . '" aria-label="Mes anterior">‹</a>'
        . '<h2>' . e(ucfirst(MESES[(int) $primero->format('n') - 1])) . ' ' . $primero->format('Y') . '</h2>'
        . '<a class="boton sec peq" href="' . $enlace($mesSig) . '" aria-label="Mes siguiente">›</a></div>';
    $h .= '<div class="cal-rejilla" role="grid">';
    foreach (['L', 'M', 'X', 'J', 'V', 'S', 'D'] as $i => $d) $h .= '<span class="cal-sem" title="' . e(DIAS_SEMANA[$i]) . '">' . $d . '</span>';
    for ($i = 1; $i < (int) $primero->format('N'); $i++) $h .= '<span class="cal-vacio"></span>';
    for ($d = $primero; $d <= $ultimo; $d = $d->modify('+1 day')) {
        $f = $d->format('Y-m-d');
        $x = $datos[$f] ?? null;
        $cerrado = isset($cerradas[$f]) || lista_horas((string) ($aj['horas'][$d->format('N')] ?? '')) === [];
        $cl = 'cal-dia' . ($x ? ' hay' : '') . ($x && $x['pend'] > 0 ? ' con-pend' : '') . ($f === $hoy ? ' hoy' : '')
            . ($f === $sel ? ' sel' : '') . ($f < $hoy ? ' pasado' : '') . ($cerrado && !$x ? ' cerrado' : '');
        $info = $x ? $x['n'] . ($x['n'] == 1 ? ' reserva' : ' reservas') . ', ' . $x['p'] . ' personas' . ($x['pend'] > 0 ? ', ' . $x['pend'] . ' pendiente(s)' : '') : ($cerrado ? 'cerrado' : 'sin reservas');
        $h .= '<a class="' . $cl . '" href="./?p=reservas&amp;fecha=' . $f . '#lista"' . ($f === $sel ? ' aria-current="date"' : '')
            . ' aria-label="' . e(fecha_larga($f) . ': ' . $info) . '">'
            . '<span class="num">' . (int) $d->format('j') . '</span>'
            . ($x ? '<span class="cuenta">' . (int) $x['p'] . 'p</span>' : '') . '</a>';
    }
    $h .= '</div><p class="cal-leyenda"><span class="muestra hay"></span> con reservas <span class="muestra con-pend"></span> alguna pendiente <span class="muestra cerrado"></span> cerrado</p>';
    $h .= '<p class="cal-ayuda">El número pequeño son las personas que vienen ese día.</p></section>';
    return $h;
}

switch ($p) {

// ----------------------- Contador para avisar de reservas nuevas -----------------------
case 'contador':
    json_salida(['pendientes' => pendientes_futuras()]);

// ----------------------- Hoy: lo que hace falta durante el servicio -----------------------
case 'hoy':
    $hoy = date('Y-m-d');
    $q = bd()->prepare("SELECT * FROM reservas WHERE fecha = ? AND estado IN ('pendiente','confirmada','no_vino') ORDER BY hora, creada");
    $q->execute([$hoy]);
    $dia = $q->fetchAll();
    $q = bd()->prepare("SELECT * FROM reservas WHERE estado = 'pendiente' AND fecha >= ? ORDER BY fecha, hora LIMIT 30");
    $q->execute([$hoy]);
    $por_confirmar = $q->fetchAll();
    $activas = array_filter($dia, fn($r) => $r['estado'] !== 'no_vino');
    $confirmadas = array_filter($dia, fn($r) => $r['estado'] === 'confirmada');
    $llegados = array_filter($confirmadas, fn($r) => $r['llegada'] !== '');
    $n_pend = pendientes_futuras();
    cabecera_panel('Hoy', 'hoy');
    ?>
    <div class="cab-hoy">
      <h1>Hoy <small><?= e(ucfirst(fecha_larga($hoy))) ?></small></h1>
      <div class="botones">
        <a class="boton sec peq" href="./?p=imprimir&amp;fecha=<?= e($hoy) ?>"><?= ico('imprimir') ?> Hoja del día</a>
        <button type="button" class="boton sec peq" id="sonido" aria-pressed="false"><?= ico('sonido') ?> <span>Sonido de aviso</span></button>
      </div>
    </div>
    <div class="kpis">
      <a class="kpi" href="./?p=reservas&amp;fecha=<?= e($hoy) ?>"><b><?= count($activas) ?></b><span><?= count($activas) === 1 ? 'reserva' : 'reservas' ?></span></a>
      <a class="kpi" href="./?p=reservas&amp;fecha=<?= e($hoy) ?>"><b><?= array_sum(array_column($activas, 'personas')) ?></b><span>personas</span></a>
      <a class="kpi<?= $n_pend ? ' aviso' : '' ?>" href="./?p=reservas&amp;vista=pendientes"><b><?= $n_pend ?></b><span>por confirmar</span></a>
      <div class="kpi"><b><?= count($llegados) ?>/<?= count($confirmadas) ?></b><span>han llegado</span></div>
    </div>

    <?php if ($avisos = array_filter(avisos_negocio(), fn($a) => $a[0] === 'mal')): ?>
    <ul class="avisos-negocio">
      <?php foreach (array_slice($avisos, 0, 2) as [, $txt]): ?><li class="mal"><?= ico('alerta') ?><span><?= e($txt) ?> <a href="./?p=informes">Ver informes</a></span></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <?php if ($por_confirmar): ?>
    <h2 class="tit-seccion">Por confirmar <span class="globo"><?= count($por_confirmar) ?></span></h2>
    <ul class="lista-pend">
      <?php foreach ($por_confirmar as $r): ?>
      <li class="tarjeta-pend">
        <a class="ver" href="./?p=reserva&amp;id=<?= (int) $r['id'] ?>">
          <strong><?= e($r['nombre']) ?></strong> · <?= $r['fecha'] !== $hoy ? e(texto_dia_mes($r['fecha'])) . ', ' : '' ?><?= e($r['hora']) ?> · <?= (int) $r['personas'] ?> pers.<?= chip_alergia($r) ?>
          <?php if ($r['comentarios'] !== ''): ?><span class="cita">«<?= e(mb_strimwidth($r['comentarios'], 0, 120, '…')) ?>»</span><?php endif; ?>
        </a>
        <form method="post" action="./?p=estado" class="dos-botones">
          <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="avisar" value="1"><input type="hidden" name="volver" value="./?p=hoy">
          <button class="boton ok" name="estado" value="confirmada"><?= ico('check') ?> Confirmar</button>
          <a class="boton sec" href="./?p=reserva&amp;id=<?= (int) $r['id'] ?>#rechazar"><?= ico('x') ?> Rechazar…</a>
        </form>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <?php if (hay_mesas()): echo resumen_ocupacion($hoy); endif; ?>
    <?= bloque_completo($hoy, './?p=hoy') ?>

    <?php if (!$confirmadas && !array_filter($dia, fn($r) => $r['estado'] === 'no_vino')): ?>
      <div class="vacio"><p>Hoy no hay reservas confirmadas.</p><a class="boton sec" href="./?p=nueva"><?= ico('mas') ?> Apuntar una reserva</a></div>
    <?php endif; ?>
    <div class="turnos-hoy">
    <?php foreach (['Comida' => [0, 17 * 60], 'Cena' => [17 * 60, 24 * 60]] as $turno => [$a, $b]):
        $filas_t = array_filter($dia, fn($r) => $r['estado'] !== 'pendiente' && minutos($r['hora']) >= $a && minutos($r['hora']) < $b);
        if (!$filas_t) continue;
        $pers_t = array_sum(array_column(array_filter($filas_t, fn($r) => $r['estado'] === 'confirmada'), 'personas')); ?>
    <section>
    <h2 class="tit-seccion"><?= $turno ?> <small><?= contar_reservas($filas_t) ?> · <?= $pers_t ?> personas</small></h2>
    <ul class="turno">
      <?php foreach ($filas_t as $r): ?>
      <li class="fila-hoy <?= e($r['estado']) ?><?= $r['llegada'] !== '' ? ' llego' : '' ?>">
        <a class="ver" href="./?p=reserva&amp;id=<?= (int) $r['id'] ?>">
          <span class="hora"><?= e($r['hora']) ?></span>
          <span class="quien"><strong><?= e($r['nombre']) ?></strong> · <?= (int) $r['personas'] ?><?= chip_alergia($r) ?>
            <span class="detalle"><?= e(implode(' · ', array_filter([ZONAS[$r['zona']] ?? '', $r['asistencia'] !== '' ? 'Confirmó que viene' : '', mb_strimwidth($r['comentarios'], 0, 80, '…')]))) ?></span></span>
        </a>
        <?= $r['estado'] === 'no_vino' ? chip_estado('no_vino') : boton_llegada($r, './?p=hoy') ?>
      </li>
      <?php endforeach; ?>
    </ul>
    </section>
    <?php endforeach; ?>
    </div>
    <?php
    pie_panel();
    break;

// ----------------------- Marcar que el cliente ha llegado (o deshacerlo) -----------------------
case 'llegada':
    if (!$post || !($r = reserva((int) ($_POST['id'] ?? 0)))) redirigir('./');
    $nueva = $r['llegada'] === '' ? date('Y-m-d H:i:s') : '';
    bd()->prepare('UPDATE reservas SET llegada = ?, actualizada = ?, gestionada_por = ? WHERE id = ?')->execute([$nueva, date('Y-m-d H:i:s'), $yo, $r['id']]);
    anotar($yo, ($nueva ? 'Marcó la llegada de' : 'Quitó la llegada de') . ' la reserva #' . $r['id'], $r['nombre']);
    $volver = (string) ($_POST['volver'] ?? '');
    redirigir(str_starts_with($volver, './?') ? $volver : './?p=hoy');

// ----------------------- Horas de un día con sitio libre (para «Nueva reserva») -----------------------
case 'horas':
    json_salida(['horas' => horas_panel((string) ($_GET['fecha'] ?? ''), max(1, min(200, (int) ($_GET['personas'] ?? 2))))]);

// ----------------------- Cerrar o abrir un turno a mano («Completo») -----------------------
case 'completo':
    $volver = (string) ($_POST['volver'] ?? './?p=hoy');
    if (!str_starts_with($volver, './?')) $volver = './?p=hoy';
    if ($post && fecha_valida((string) ($_POST['fecha'] ?? '')) && isset(TURNOS[$_POST['turno'] ?? ''])) {
        $cerrar = ($_POST['cerrar'] ?? '') === '1';
        cerrar_turno($_POST['fecha'], $_POST['turno'], $cerrar);
        anotar($yo, ($cerrar ? 'Marcó completo: ' : 'Volvió a abrir: ') . TURNOS[$_POST['turno']] . ' del ' . date('d/m/Y', strtotime($_POST['fecha'])));
        aviso_flash($cerrar ? TURNOS[$_POST['turno']] . ' marcada como completa: la web ya no acepta reservas para ese turno.' : TURNOS[$_POST['turno']] . ' abierta otra vez a reservas por la web.');
    }
    redirigir($volver);

// ----------------------- Hoja del día para imprimir -----------------------
case 'imprimir':
    $fecha = fecha_valida((string) ($_GET['fecha'] ?? '')) ? $_GET['fecha'] : date('Y-m-d');
    $q = bd()->prepare("SELECT * FROM reservas WHERE fecha = ? AND estado IN ('pendiente','confirmada') ORDER BY hora, creada");
    $q->execute([$fecha]);
    $filas = $q->fetchAll();
    $x = time() + 3600;
    $enlace = './?p=imprimir&fecha=' . $fecha . '&x=' . $x . '&f=' . firmar('hoja|' . $fecha . '|' . $x);
    $logo = logo_hoja();
    $nombre_local = (string) (leer_contenido('local')['nombre'] ?? '');
    cabecera_panel('Hoja del día', 'reservas');
    ?>
    <div class="no-imprimir botones barra-hoja">
      <?php if ($U): ?>
      <a class="boton sec peq" href="./?p=reservas&amp;fecha=<?= e($fecha) ?>">‹ Volver</a>
      <form method="get" action="./"><input type="hidden" name="p" value="imprimir"><input type="date" name="fecha" value="<?= e($fecha) ?>" data-auto-envio aria-label="Día"></form>
      <?php endif; ?>
      <button type="button" class="boton" data-imprimir data-enlace="<?= e($enlace) ?>"<?= $U ? '' : ' data-auto-imprimir' ?>><?= ico('imprimir') ?> Imprimir</button>
    </div>
    <header class="hoja-cab">
      <?php if ($logo !== ''): ?><img src="<?= e($logo) ?>" alt=""><?php endif; ?>
      <div><?php if ($nombre_local !== ''): ?><p class="hoja-local"><?= e($nombre_local) ?></p><?php endif; ?>
      <h1 class="hoja-tit"><?= e(ucfirst(fecha_larga($fecha))) ?> <small><?= contar_reservas($filas) ?> · <?= array_sum(array_column($filas, 'personas')) ?> personas</small></h1></div>
    </header>
    <?php if (!$filas): ?><p class="vacio">No hay reservas para este día.</p><?php else: ?>
    <table class="tabla hoja">
      <thead><tr><th>Hora</th><th>Nombre</th><th>Pers.</th><th>Zona</th><th>Teléfono</th><th>Notas</th><th>Llegó</th></tr></thead>
      <tbody>
      <?php foreach ($filas as $r): ?>
        <tr<?= $r['estado'] === 'pendiente' ? ' class="pendiente"' : '' ?>>
          <td><strong><?= e($r['hora']) ?></strong></td>
          <td><?= e($r['nombre']) ?><?= $r['estado'] === 'pendiente' ? ' <em>(sin confirmar)</em>' : '' ?></td>
          <td><?= (int) $r['personas'] ?></td>
          <td><?= e(ZONAS[$r['zona']] ?? '') ?></td>
          <td><?= e($r['telefono']) ?></td>
          <td><?= hay_alergia($r['comentarios'] . ' ' . $r['notas_internas']) ? '<strong>ALERGIA</strong> ' : '' ?><?= e(trim($r['comentarios'] . ($r['notas_internas'] !== '' ? ' · ' . $r['notas_internas'] : ''), ' ·')) ?></td>
          <td class="casilla-papel"><?= $r['llegada'] !== '' ? e(fecha_txt($r['llegada'], 'H:i')) : '' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
    <?php
    pie_panel();
    break;

// ----------------------- Informes: reservas, comensales y ocupación por día, semana, mes o año -----------------------
case 'informes':
    $periodo = isset(PERIODOS[$_GET['periodo'] ?? '']) ? $_GET['periodo'] : 'semana';
    $fecha = fecha_valida((string) ($_GET['fecha'] ?? '')) ? $_GET['fecha'] : date('Y-m-d');
    $aj = ajustes_reservas();
    [$desde, $hasta, $ant_desde, $ant_hasta, $titulo, $txt_ant, $f_ant, $f_sig] = rango_informe($periodo, $fecha);
    $filas = filas_informe($desde, $hasta);
    $t = totales_informe($filas, $desde, $hasta, $aj);
    $ta = totales_informe(filas_informe($ant_desde, $ant_hasta), $ant_desde, $ant_hasta, $aj);
    $barras = desglose_informe($filas, $periodo, $desde, $hasta, $aj);
    $max = max([1, ...array_column($barras, 'personas')]);
    $avisos = avisos_negocio($aj);
    $en_curso = $desde <= date('Y-m-d') && date('Y-m-d') <= $hasta;
    $url = fn(string $per, string $f) => './?p=informes&amp;periodo=' . $per . '&amp;fecha=' . $f;
    // Cifra con su comparación: «▲ 12 %» en verde, «▼ 8 %» en rojo
    $comp = function (float $a, float $b, bool $mas_es_malo = false) use ($txt_ant): string {
        $v = variacion($a, $b);
        if ($v === null) return '<small class="comp">' . ($a ? 'sin datos de ' . e($txt_ant) : '') . '</small>';
        $cl = $v === 0 ? 'igual' : (($v > 0) !== $mas_es_malo ? 'sube' : 'baja');
        return '<small class="comp ' . $cl . '" title="' . e($b . ' en ' . $txt_ant) . '">' . ($v > 0 ? '▲ ' : ($v < 0 ? '▼ ' : '= ')) . abs($v) . ' %<span class="vh"> respecto a ' . e($txt_ant) . '</span></small>';
    };
    cabecera_panel('Informes', 'informes');
    ?>
    <div class="pestanas no-imprimir">
      <?php foreach (PERIODOS as $k => $n): ?><a href="<?= $url($k, $fecha) ?>"<?= $periodo === $k ? ' aria-current="page"' : '' ?>><?= $n ?></a><?php endforeach; ?>
      <button type="button" class="boton sec peq" data-imprimir><?= ico('imprimir') ?> Imprimir</button>
    </div>
    <div class="navdia no-imprimir">
      <a class="boton sec" href="<?= $url($periodo, $f_ant) ?>" aria-label="Anterior">‹</a>
      <h1 class="titulo-nav"><?= e($titulo) ?></h1>
      <a class="boton sec" href="<?= $url($periodo, $f_sig) ?>" aria-label="Siguiente">›</a>
      <?php if (!$en_curso): ?><a class="boton sec" href="<?= $url($periodo, date('Y-m-d')) ?>"><?= ['dia' => 'Hoy', 'semana' => 'Esta semana', 'mes' => 'Este mes', 'anio' => 'Este año'][$periodo] ?></a><?php endif; ?>
    </div>
    <h1 class="solo-imprimir">Informe · <?= e($titulo) ?></h1>

    <?php if ($avisos): ?>
    <ul class="avisos-negocio">
      <?php foreach ($avisos as [$tipo, $txt]): ?><li class="<?= e($tipo) ?>"><?= ico($tipo === 'mal' ? 'alerta' : 'grafica') ?><span><?= e($txt) ?></span></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <div class="kpis kpis-informe">
      <div class="kpi"><b><?= $t['reservas'] ?></b><span>reservas (mesas)</span><?= $comp($t['reservas'], $ta['reservas']) ?></div>
      <div class="kpi"><b><?= $t['personas'] ?></b><span>comensales</span><?= $comp($t['personas'], $ta['personas']) ?></div>
      <div class="kpi"><b><?= $t['ocupacion'] !== null ? $t['ocupacion'] . ' %' : number_format($t['media'], 1, ',', '') ?></b><span><?= $t['ocupacion'] !== null ? 'ocupación' : 'personas por mesa' ?></span><?= $t['ocupacion'] !== null ? $comp($t['ocupacion'], (float) $ta['ocupacion']) : $comp($t['media'], $ta['media']) ?></div>
      <div class="kpi"><b><?= $t['canceladas'] + $t['no_vino'] ?></b><span>anuladas o no vinieron</span><?= $comp($t['canceladas'] + $t['no_vino'], $ta['canceladas'] + $ta['no_vino'], true) ?></div>
    </div>
    <p class="resumen">Se comparan con <?= e($txt_ant) ?>. Reservas y comensales cuentan las confirmadas y las pendientes.<?= $en_curso ? ' Este periodo aún no ha terminado: incluye lo ya reservado para los días que faltan.' : '' ?></p>

    <section class="tarjeta">
      <h2 class="tit-seccion">Comensales por <?= ['dia' => 'hora', 'semana' => 'día', 'mes' => 'día', 'anio' => 'mes'][$periodo] ?></h2>
      <?php if (!$t['reservas'] && !$t['canceladas'] && !$t['no_vino']): ?>
        <p class="vacio">No hay reservas en este periodo.</p>
      <?php else: ?>
      <ol class="grafica<?= count($barras) > 16 ? ' densa' : '' ?>" aria-hidden="true">
        <?php foreach ($barras as $b): $alto = (int) round($b['personas'] * 100 / $max); ?>
        <li title="<?= e($b['tit'] . ': ' . $b['personas'] . ' comensales, ' . $b['reservas'] . ' reservas') ?>"<?= !empty($b['marca']) ? ' class="sin-etq"' : '' ?>>
          <span class="valor"><?= $b['personas'] ?: '' ?></span>
          <svg viewBox="0 0 10 100" preserveAspectRatio="none" focusable="false"><rect x="0" y="<?= 100 - $alto ?>" width="10" height="<?= $alto ?>"/></svg>
          <span class="etq"><?= e($b['etq']) ?></span>
        </li>
        <?php endforeach; ?>
      </ol>
      <details class="detalle-tabla">
        <summary>Ver en tabla</summary>
        <table class="tabla">
          <thead><tr><th><?= $periodo === 'dia' ? 'Hora' : ($periodo === 'anio' ? 'Mes' : 'Día') ?></th><th>Reservas</th><th>Comensales</th><th>Anuladas</th><th>No vinieron</th></tr></thead>
          <tbody>
          <?php foreach ($barras as $b): ?>
            <tr><td><?= !empty($b['enlace']) ? '<a href="' . e($b['enlace']) . '">' . e($b['tit']) . '</a>' : e($b['tit']) ?></td><td><?= $b['reservas'] ?></td><td><?= $b['personas'] ?></td><td><?= $b['canceladas'] ?></td><td><?= $b['no_vino'] ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </details>
      <?php endif; ?>
    </section>

    <div class="dos-col">
      <section class="tarjeta">
        <h2 class="tit-seccion">Por turno</h2>
        <table class="tabla">
          <thead><tr><th>Turno</th><th>Reservas</th><th>Comensales</th><?php if ($t['ocupacion'] !== null): ?><th>Ocupación</th><?php endif; ?></tr></thead>
          <tbody>
          <?php foreach (['comida' => 'Comidas', 'cena' => 'Cenas'] as $k => $n): $x = $t['turnos'][$k]; ?>
            <tr><td><?= $n ?> <small class="nota">(<?= $t['servicios'][$k] ?> <?= $t['servicios'][$k] === 1 ? 'servicio' : 'servicios' ?>)</small></td><td><?= $x['reservas'] ?></td><td><?= $x['personas'] ?> <?= $comp($x['personas'], $ta['turnos'][$k]['personas']) ?></td><?php if ($t['ocupacion'] !== null): ?><td><?= $x['ocupacion'] !== null ? $x['ocupacion'] . ' %' : '—' ?></td><?php endif; ?></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php if ($t['zonas']): ?>
        <h2 class="tit-seccion">Por zona</h2>
        <table class="tabla">
          <thead><tr><th>Zona</th><th>Reservas</th><th>Comensales</th></tr></thead>
          <tbody>
          <?php foreach (ZONAS as $k => $n): if (!isset($t['zonas'][$k])) continue; ?>
            <tr><td><?= e($n) ?></td><td><?= $t['zonas'][$k]['reservas'] ?></td><td><?= $t['zonas'][$k]['personas'] ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </section>
      <section class="tarjeta">
        <h2 class="tit-seccion">Cómo fueron</h2>
        <table class="tabla">
          <tbody>
            <tr><td>Confirmadas</td><td><?= $t['confirmadas'] ?></td></tr>
            <tr><td>Pendientes de confirmar</td><td><?= $t['pendientes'] ?></td></tr>
            <tr><td>Marcadas como «Ha llegado»</td><td><?= $t['llegaron'] ?></td></tr>
            <tr><td>Canceladas</td><td><?= $t['canceladas'] ?> <?= $comp($t['canceladas'], $ta['canceladas'], true) ?></td></tr>
            <tr><td>Rechazadas</td><td><?= $t['rechazadas'] ?></td></tr>
            <tr><td>No se presentaron</td><td><?= $t['no_vino'] ?> <?= $comp($t['no_vino'], $ta['no_vino'], true) ?></td></tr>
            <tr><td>Personas por mesa (media)</td><td><?= number_format($t['media'], 1, ',', '') ?></td></tr>
            <tr><td>Hechas en la web</td><td><?= $t['web'] ?></td></tr>
            <tr><td>Apuntadas en el panel (teléfono)</td><td><?= $t['panel'] ?></td></tr>
          </tbody>
        </table>
      </section>
    </div>
    <?php if (!hay_mesas($aj)): ?><p class="nota">Para ver el % de ocupación, indica tus mesas en <a href="./?p=ajustes">Ajustes</a>.</p><?php endif; ?>
    <?php
    pie_panel();
    break;

// ----------------------- Listado de reservas -----------------------
case 'reservas':
    $vista = in_array($_GET['vista'] ?? '', ['dia', 'semana', 'pendientes', 'proximas', 'rechazadas', 'buscar'], true) ? $_GET['vista'] : 'dia';
    $fecha = fecha_valida((string) ($_GET['fecha'] ?? '')) ? $_GET['fecha'] : date('Y-m-d');
    $mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($_GET['mes'] ?? '')) ? $_GET['mes'] : substr($fecha, 0, 7);
    $buscar = linea($_GET['q'] ?? '', 60);
    $lunes = date('Y-m-d', strtotime($fecha . ' -' . ((int) date('N', strtotime($fecha)) - 1) . ' days'));
    $domingo = date('Y-m-d', strtotime($lunes . ' +6 days'));
    if ($vista === 'dia') {
        $q = bd()->prepare("SELECT * FROM reservas WHERE fecha = ? ORDER BY hora, creada"); $q->execute([$fecha]);
        $titulo = ucfirst(fecha_larga($fecha));
    } elseif ($vista === 'semana') {
        $q = bd()->prepare("SELECT * FROM reservas WHERE fecha BETWEEN ? AND ? ORDER BY fecha, hora, creada"); $q->execute([$lunes, $domingo]);
        $titulo = 'Semana del ' . texto_dia_mes($lunes) . ' al ' . texto_dia_mes($domingo);
    } elseif ($vista === 'pendientes') {
        $q = bd()->prepare("SELECT * FROM reservas WHERE estado = 'pendiente' AND fecha >= ? ORDER BY fecha, hora"); $q->execute([date('Y-m-d')]);
        $titulo = 'Pendientes de confirmar';
    } elseif ($vista === 'proximas') {
        $q = bd()->prepare("SELECT * FROM reservas WHERE fecha BETWEEN ? AND ? AND estado IN ('pendiente','confirmada') ORDER BY fecha, hora");
        $q->execute([date('Y-m-d'), date('Y-m-d', strtotime('+14 days'))]);
        $titulo = 'Próximos 14 días';
    } elseif ($vista === 'rechazadas') {
        // Por orden de llegada: si se libera un hueco, la primera de la lista es la que antes lo pidió
        $q = bd()->prepare("SELECT * FROM reservas WHERE estado = 'rechazada' AND fecha >= ? ORDER BY creada, id"); $q->execute([date('Y-m-d')]);
        $titulo = 'Rechazadas';
    } else {
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $buscar) . '%';
        $q = bd()->prepare("SELECT * FROM reservas WHERE nombre LIKE ? ESCAPE '\\' OR telefono LIKE ? ESCAPE '\\' OR email LIKE ? ESCAPE '\\' ORDER BY fecha DESC, hora LIMIT 100");
        $q->execute([$like, $like, $like]);
        $titulo = 'Resultados para «' . $buscar . '»';
    }
    $filas = $q->fetchAll();
    // En el día, las rechazadas no estorban en la lista: se cuentan y se ven en su apartado
    $rech_dia = $vista === 'dia' ? count(array_filter($filas, fn($r) => $r['estado'] === 'rechazada')) : 0;
    if ($rech_dia) $filas = array_values(array_filter($filas, fn($r) => $r['estado'] !== 'rechazada'));
    $n_rech = (int) bd()->query("SELECT COUNT(*) FROM reservas WHERE estado = 'rechazada' AND fecha >= '" . date('Y-m-d') . "'")->fetchColumn();
    $conf = 0; $pend = 0;
    foreach ($filas as $r) { if ($r['estado'] === 'confirmada') $conf += $r['personas']; if ($r['estado'] === 'pendiente') $pend += $r['personas']; }
    cabecera_panel('Reservas', 'reservas');
    $ant = date('Y-m-d', strtotime($fecha . ' -1 day')); $sig = date('Y-m-d', strtotime($fecha . ' +1 day'));
    ?>
    <div class="pestanas">
      <a href="./?p=reservas&amp;fecha=<?= e($fecha) ?>"<?= $vista === 'dia' ? ' aria-current="page"' : '' ?>>Calendario</a>
      <a href="./?p=reservas&amp;vista=semana&amp;fecha=<?= e($fecha) ?>"<?= $vista === 'semana' ? ' aria-current="page"' : '' ?>>Semana</a>
      <a href="./?p=reservas&amp;vista=pendientes"<?= $vista === 'pendientes' ? ' aria-current="page"' : '' ?>>Pendientes<?php if ($n = pendientes_futuras()): ?> <span class="globo"><?= $n ?></span><?php endif; ?></a>
      <a href="./?p=reservas&amp;vista=proximas"<?= $vista === 'proximas' ? ' aria-current="page"' : '' ?>>Próximos días</a>
      <a href="./?p=reservas&amp;vista=rechazadas"<?= $vista === 'rechazadas' ? ' aria-current="page"' : '' ?>>Rechazadas<?php if ($n_rech): ?> <span class="chip"><?= $n_rech ?></span><?php endif; ?></a>
      <form method="get" action="./" class="buscador"><input type="hidden" name="p" value="reservas"><input type="hidden" name="vista" value="buscar">
        <input type="search" name="q" value="<?= e($buscar) ?>" placeholder="Buscar nombre o teléfono" aria-label="Buscar"></form>
    </div>

    <?php if ($vista === 'semana'):
        $porDia = [];
        foreach ($filas as $r) $porDia[$r['fecha']][] = $r;
        $aj = ajustes_reservas(); $cerradas = fechas_cerradas((string) $aj['cerrado']);
        $lunesAnt = date('Y-m-d', strtotime($lunes . ' -7 days')); $lunesSig = date('Y-m-d', strtotime($lunes . ' +7 days'));
        $estaSemana = $lunes <= date('Y-m-d') && date('Y-m-d') <= $domingo;
    ?>
    <div class="navdia">
      <a class="boton sec" href="./?p=reservas&amp;vista=semana&amp;fecha=<?= $lunesAnt ?>" aria-label="Semana anterior">‹</a>
      <h1 class="titulo-nav"><?= e($titulo) ?></h1>
      <a class="boton sec" href="./?p=reservas&amp;vista=semana&amp;fecha=<?= $lunesSig ?>" aria-label="Semana siguiente">›</a>
      <?php if (!$estaSemana): ?><a class="boton sec" href="./?p=reservas&amp;vista=semana">Esta semana</a><?php endif; ?>
    </div>
    <p class="resumen"><?= contar_reservas($filas) ?> · <strong><?= $conf ?></strong> personas confirmadas<?= $pend ? " · <strong>$pend</strong> pendientes" : '' ?></p>
    <div class="semana">
    <?php for ($i = 0; $i < 7; $i++):
        $f = date('Y-m-d', strtotime($lunes . " +$i days"));
        $lista = $porDia[$f] ?? [];
        $activas = array_filter($lista, fn($r) => in_array($r['estado'], ['pendiente', 'confirmada'], true));
        $pers = array_sum(array_column($activas, 'personas'));
        $cerrado = isset($cerradas[$f]) || lista_horas((string) ($aj['horas'][(string) date('N', strtotime($f))] ?? '')) === [];
        $clases = 'dia-semana' . ($f === date('Y-m-d') ? ' hoy' : '') . ($cerrado ? ' cerrado' : '');
    ?>
      <section class="<?= $clases ?>">
        <a class="cab-dia" href="./?p=reservas&amp;fecha=<?= $f ?>">
          <span class="nombre-dia"><?= e(ucfirst(DIAS_SEMANA[$i])) ?> <?= (int) date('j', strtotime($f)) ?></span>
          <span class="total-dia"><?= $activas ? count($activas) . ' res. · ' . $pers . ' pers.' : ($cerrado ? 'Cerrado' : 'Sin reservas') ?></span>
        </a>
        <?php if ($lista): ?>
        <ul>
          <?php foreach ($lista as $r): ?>
          <li class="mini-reserva <?= e($r['estado']) ?>"><a href="./?p=reserva&amp;id=<?= (int) $r['id'] ?>">
            <strong><?= e($r['hora']) ?></strong> <?= e($r['nombre']) ?> · <?= (int) $r['personas'] ?>p<?= isset(ZONAS[$r['zona']]) ? ' · ' . e(mb_strtolower(ZONAS[$r['zona']])) : '' ?><?= $r['asistencia'] !== '' ? ' ✓' : '' ?><?= $r['estado'] === 'pendiente' ? ' <span class="chip pendiente">Pendiente</span>' : '' ?><?= in_array($r['estado'], ['rechazada', 'cancelada', 'no_vino'], true) ? ' <span class="chip ' . e($r['estado']) . '">' . e(ESTADOS[$r['estado']]) . '</span>' : '' ?>
          </a></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </section>
    <?php endfor; ?>
    </div>
    <?php pie_panel(); break; endif; ?>

    <?php if ($vista === 'dia'): ?>
    <div class="agenda">
      <?= calendario_mes($mes, $fecha) ?>
      <div class="agenda-dia">
    <div class="navdia">
      <a class="boton sec" href="./?p=reservas&amp;fecha=<?= $ant ?>" aria-label="Día anterior">‹</a>
      <form method="get" action="./"><input type="hidden" name="p" value="reservas"><input type="date" name="fecha" value="<?= e($fecha) ?>" data-auto-envio aria-label="Elegir día"></form>
      <a class="boton sec" href="./?p=reservas&amp;fecha=<?= $sig ?>" aria-label="Día siguiente">›</a>
      <?php if ($fecha !== date('Y-m-d')): ?><a class="boton sec" href="./?p=reservas">Hoy</a><?php endif; ?>
    </div>
    <?php endif; ?>
    <h1 id="lista"><?= e($titulo) ?></h1>
    <?php if ($vista === 'dia' && hay_mesas()): echo resumen_ocupacion($fecha); endif; ?>
    <?php if ($vista === 'dia'): echo bloque_completo($fecha, './?p=reservas&fecha=' . $fecha); endif; ?>
    <?php if ($vista === 'rechazadas'): ?>
    <p class="resumen">Por orden de llegada. Si se libera un hueco, la primera es la que antes lo pidió: pulsa «Recuperar» y se le confirma (con correo si dejó el suyo).</p>
    <?php else: ?>
    <p class="resumen"><?= contar_reservas($filas) ?> · <strong><?= $conf ?></strong> personas confirmadas<?= $pend ? " · <strong>$pend</strong> pendientes" : '' ?><?php if ($rech_dia): ?> · <a href="./?p=reservas&amp;vista=rechazadas"><?= $rech_dia ?> rechazada<?= $rech_dia > 1 ? 's' : '' ?></a><?php endif; ?></p>
    <?php endif; ?>
    <?php if (!$filas): ?>
      <?php if ($vista === 'dia'): ?>
        <div class="vacio"><p><?= $fecha < date('Y-m-d') ? 'Ese día no hubo reservas.' : 'Nadie ha reservado aún para este día.' ?></p>
          <?php if ($fecha >= date('Y-m-d')): ?><a class="boton sec" href="./?p=nueva&amp;fecha=<?= e($fecha) ?>"><?= ico('mas') ?> Apuntar una reserva para este día</a><?php endif; ?></div>
      <?php else: ?><p class="vacio">No hay reservas aquí.</p><?php endif; ?>
    <?php endif; ?>
    <ul class="lista-reservas<?= $vista === 'rechazadas' ? ' en-espera' : '' ?>">
    <?php foreach ($filas as $r): ?>
      <li class="reserva <?= e($r['estado']) ?>">
        <a class="ver" href="./?p=reserva&amp;id=<?= (int) $r['id'] ?>">
          <span class="hora"><?= $vista === 'rechazadas' ? '<span class="orden">' . ($i_fila = ($i_fila ?? 0) + 1) . '.</span> ' : '' ?><?= $vista !== 'dia' ? e(date('d/m', strtotime($r['fecha']))) . ' · ' : '' ?><?= e($r['hora']) ?></span>
          <span class="quien"><strong><?= e($r['nombre']) ?></strong> · <?= (int) $r['personas'] ?> pers.<?= isset(ZONAS[$r['zona']]) ? ' · ' . e(ZONAS[$r['zona']]) : '' ?><?= $r['comentarios'] !== '' ? ' · <span class="ico-txt" title="Tiene comentarios">' . ico('comentario') . '<span class="vh">con comentarios</span></span>' : '' ?><?= $r['origen'] === 'panel' ? ' · <span class="ico-txt" title="Apuntada en el panel">' . ico('telefono') . '<span class="vh">apuntada en el panel</span></span>' : '' ?><?= $r['asistencia'] !== '' ? ' · <span class="viene" title="Ha confirmado que viene">✓ viene</span>' : '' ?><?= chip_alergia($r) ?><?php if ($vista === 'rechazadas'): ?><span class="detalle">Pedida el <?= e(fecha_txt($r['creada'], 'd/m \a \l\a\s H:i')) ?><?= $r['motivo'] !== '' ? ' · Motivo: ' . e(mb_strimwidth($r['motivo'], 0, 80, '…')) : '' ?></span><?php endif; ?></span>
          <?= chip_estado($r['estado']) ?>
        </a>
        <?php if ($r['estado'] === 'confirmada'): ?><?= boton_llegada($r, './?' . ($_SERVER['QUERY_STRING'] ?? '')) ?><?= boton_wa($r, 'boton wa peq solo-wa') ?><?php endif; ?>
        <?php if ($r['estado'] === 'pendiente'): ?>
        <form method="post" action="./?p=estado" class="acciones-rapidas">
          <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="avisar" value="1">
          <input type="hidden" name="volver" value="<?= e($_SERVER['REQUEST_URI'] ?? './') ?>">
          <button class="boton ok" name="estado" value="confirmada">Confirmar</button>
          <a class="boton sec" href="./?p=reserva&amp;id=<?= (int) $r['id'] ?>#rechazar">Rechazar…</a>
        </form>
        <?php endif; ?>
        <?php if ($r['estado'] === 'rechazada' && $vista === 'rechazadas'): ?>
        <form method="post" action="./?p=estado" class="acciones-rapidas" data-confirmar="¿Recuperar y confirmar la reserva de <?= e($r['nombre']) ?>? Se le avisará por correo si lo dejó.">
          <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="avisar" value="1">
          <input type="hidden" name="volver" value="<?= e($_SERVER['REQUEST_URI'] ?? './') ?>">
          <button class="boton ok" name="estado" value="confirmada"><?= ico('check') ?> Recuperar</button>
        </form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
    </ul>
    <?php if ($vista === 'dia'): ?></div></div><?php endif; ?>
    <?php
    pie_panel();
    break;

// ----------------------- Ficha de una reserva -----------------------
case 'reserva':
    $r = reserva((int) ($_GET['id'] ?? 0));
    if (!$r) { aviso_flash('Esa reserva no existe (puede que se haya borrado).', 'error'); redirigir('./'); }
    if ($post) {
        [$d, $err] = validar_reserva($_POST, true, (int) $r['id']);
        if ($err) { aviso_flash(implode(' ', $err), 'error'); }
        else {
            // Otro día u hora: el recordatorio y la confirmación del cliente eran de la fecha anterior
            $otra_fecha = $d['fecha'] !== $r['fecha'] || $d['hora'] !== $r['hora'];
            bd()->prepare('UPDATE reservas SET fecha=?, hora=?, personas=?, nombre=?, telefono=?, email=?, comentarios=?, notas_internas=?, zona=?, actualizada=?, gestionada_por=?'
                        . ($otra_fecha ? ", recordatorio='', asistencia=''" : '') . ' WHERE id=?')
                ->execute([$d['fecha'], $d['hora'], $d['personas'], $d['nombre'], $d['telefono'], $d['email'], $d['comentarios'], texto($_POST['notas_internas'] ?? '', 1000), $d['zona'], date('Y-m-d H:i:s'), $yo, $r['id']]);
            anotar($yo, 'Modificó la reserva #' . $r['id']);
            $r2 = reserva((int) $r['id']);
            if (!empty($_POST['avisar']) && $r2['estado'] === 'confirmada' && ($r2['fecha'] !== $r['fecha'] || $r2['hora'] !== $r['hora'] || $r2['personas'] !== $r['personas'])) {
                aviso_flash(correo_cliente($r2, 'confirmada') ? 'Cambios guardados y enviado el correo con los nuevos datos.' : 'Cambios guardados, pero el correo no se pudo enviar.');
            } else aviso_flash('Cambios guardados.');
        }
        redirigir('./?p=reserva&id=' . $r['id']);
    }
    cabecera_panel('Reserva', 'reservas');
    ?>
    <p><a href="./?p=reservas&amp;fecha=<?= e($r['fecha']) ?>">‹ Volver al <?= e(fecha_larga($r['fecha'])) ?></a></p>
    <div class="ficha">
      <section class="tarjeta">
        <h1><?= e($r['nombre']) ?> <?= chip_estado($r['estado']) ?></h1>
        <p class="grande"><?= e(ucfirst(fecha_larga($r['fecha']))) ?> · <strong><?= e($r['hora']) ?></strong> · <strong><?= (int) $r['personas'] ?></strong> personas<?= isset(ZONAS[$r['zona']]) ? ' · ' . e(ZONAS[$r['zona']]) : '' ?></p>
        <?php if ($r['asistencia'] !== ''): ?><p class="flash ok">✓ El cliente ha confirmado que viene (<?= e(fecha_txt($r['asistencia'], 'd/m H:i')) ?>).</p>
        <?php elseif ($r['recordatorio'] !== ''): ?><p class="nota">Recordatorio enviado<?= fecha_txt($r['recordatorio'], 'd/m H:i') !== '' ? ' el ' . e(fecha_txt($r['recordatorio'], 'd/m H:i')) : '' ?>; aún no ha confirmado.</p><?php endif; ?>
        <p class="contacto"><?= ico('telefono') ?> <?= tel_enlace($r['telefono']) ?> <?= boton_wa($r) ?><?php if ($r['email']): ?> · <?= ico('correo') ?> <a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a><?php endif; ?></p>
        <?php if ($r['comentarios'] !== ''): ?><p class="comentario"><?= ico('comentario') ?> <?= nl2br(e($r['comentarios'])) ?><?= chip_alergia($r) ?></p><?php endif; ?>
        <?= boton_llegada($r, './?p=reserva&id=' . (int) $r['id']) ?>
        <?php $hist = historial_cliente($r); if ($hist):
            $vino = count(array_filter($hist, fn($x) => $x['estado'] === 'confirmada' && $x['fecha'] < date('Y-m-d')));
            $falto = count(array_filter($hist, fn($x) => $x['estado'] === 'no_vino')); ?>
        <details class="historial"><summary>Cliente conocido: <?= $vino ?> <?= $vino === 1 ? 'visita' : 'visitas' ?><?= $falto ? ' · <strong class="aviso-txt">' . $falto . ' sin presentarse</strong>' : '' ?> <span class="ayuda">(mismo teléfono)</span></summary>
          <ul><?php foreach (array_slice($hist, 0, 10) as $x): ?><li><a href="./?p=reserva&amp;id=<?= (int) $x['id'] ?>"><?= e(date('d/m/Y', strtotime($x['fecha']))) ?> · <?= e($x['hora']) ?> · <?= (int) $x['personas'] ?> pers.</a> <?= chip_estado($x['estado']) ?></li><?php endforeach; ?></ul>
        </details>
        <?php endif; ?>
        <?php if ($r['motivo'] !== ''): ?><p class="nota">Mensaje enviado: <?= e($r['motivo']) ?></p><?php endif; ?>
        <p class="nota">Recibida el <?= e(fecha_txt($r['creada'], 'd/m/Y H:i')) ?> (<?= $r['origen'] === 'web' ? 'web' : 'creada en el panel' ?>)<?= $r['gestionada_por'] ? ' · última gestión: ' . e($r['gestionada_por']) . ', ' . e(fecha_txt($r['actualizada'], 'd/m H:i')) : '' ?></p>

        <form method="post" action="./?p=estado" class="form acciones">
          <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <label id="rechazar">Mensaje para el cliente <span class="ayuda">(opcional; va en el correo. Ej.: «Os ponemos en la terraza», «Ese día estamos completos»)</span>
            <textarea name="motivo" rows="2" maxlength="500" id="motivo"></textarea></label>
          <div class="respuestas" role="group" aria-label="Respuestas rápidas">
            <?php foreach (['Ese día estamos completos, lo sentimos mucho.', 'A esa hora no queda sitio; si te va bien otra hora, llámanos y la buscamos.', 'Solo nos queda sitio en la barra.', '¡Gracias por reservar, te esperamos!'] as $t): ?>
              <button type="button" class="chipcheck" data-respuesta="<?= e($t) ?>"><?= e($t) ?></button>
            <?php endforeach; ?>
          </div>
          <label class="casilla"><input type="checkbox" name="avisar" value="1"<?= $r['email'] ? ' checked' : ' disabled' ?>> Avisar al cliente por correo<?= $r['email'] ? '' : ' (no dejó correo: llámale)' ?></label>
          <p class="nota">Para avisar también por WhatsApp, pulsa el botón verde «WhatsApp» de arriba después de confirmar: se abre tu WhatsApp con el mensaje escrito y solo tienes que enviarlo.</p>
          <div class="botones">
            <?php if ($r['estado'] !== 'confirmada'): ?><button class="boton ok" name="estado" value="confirmada">✓ Confirmar</button><?php endif; ?>
            <?php if ($r['estado'] === 'pendiente'): ?><button class="boton peligro" name="estado" value="rechazada">✕ Rechazar</button><?php endif; ?>
            <?php if ($r['estado'] === 'confirmada'): ?><button class="boton peligro" name="estado" value="cancelada">Anular reserva</button>
              <button class="boton sec" name="estado" value="no_vino">No se presentó</button><?php endif; ?>
            <?php if (in_array($r['estado'], ['rechazada', 'cancelada', 'no_vino'], true)): ?><button class="boton sec" name="estado" value="pendiente">Volver a pendiente</button><?php endif; ?>
          </div>
        </form>
      </section>

      <section class="tarjeta">
        <h2>Modificar datos</h2>
        <form method="post" action="./?p=reserva&amp;id=<?= (int) $r['id'] ?>" class="form">
          <?= csrf_campo() ?>
          <?= campos_reserva($r) ?>
          <label>Notas internas <span class="ayuda">(solo las ve el personal)</span><textarea name="notas_internas" rows="2" maxlength="1000"><?= e($r['notas_internas']) ?></textarea></label>
          <label class="casilla"><input type="checkbox" name="avisar" value="1" checked> Si está confirmada y cambia día, hora o personas, enviar correo al cliente</label>
          <button class="boton" type="submit">Guardar cambios</button>
        </form>
        <form method="post" action="./?p=borrar" class="form borrar" data-confirmar="¿Borrar definitivamente esta reserva y los datos del cliente?">
          <?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <button class="boton enlace-peligro" type="submit">Borrar reserva (derecho de supresión)</button>
        </form>
      </section>
    </div>
    <?php
    pie_panel();
    break;

case 'estado':
    if (!$post) redirigir('./');
    $r = reserva((int) ($_POST['id'] ?? 0));
    $estado = (string) ($_POST['estado'] ?? '');
    if (!$r || !isset(ESTADOS[$estado])) { aviso_flash('Acción no válida.', 'error'); redirigir('./'); }
    $r = cambiar_estado((int) $r['id'], $estado, (string) ($_POST['motivo'] ?? ''), $yo);
    anotar($yo, 'Reserva #' . $r['id'] . ' → ' . ESTADOS[$estado], $r['nombre'] . ' ' . $r['fecha'] . ' ' . $r['hora']);
    $msg = 'Reserva de ' . $r['nombre'] . ': ' . mb_strtolower(ESTADOS[$estado]) . '.';
    if (!empty($_POST['avisar']) && in_array($estado, ['confirmada', 'rechazada', 'cancelada'], true) && $r['email'] !== '') {
        $msg .= correo_cliente($r, $estado) ? ' Correo enviado al cliente.' : ' ⚠️ El correo NO se pudo enviar: avisa al cliente por teléfono.';
    }
    aviso_flash($msg, str_contains($msg, '⚠️') ? 'error' : 'ok');
    $volver = (string) ($_POST['volver'] ?? '');
    redirigir(preg_match('#^/[^/\\\\]#', $volver) || str_starts_with($volver, './?') ? $volver : './?p=reserva&id=' . $r['id']);

case 'borrar':
    if ($post && ($r = reserva((int) ($_POST['id'] ?? 0)))) {
        bd()->prepare('DELETE FROM reservas WHERE id = ?')->execute([$r['id']]);
        anotar($yo, 'Borró la reserva #' . $r['id'], $r['fecha'] . ' ' . $r['hora']);
        aviso_flash('Reserva borrada.');
        redirigir('./?p=reservas&fecha=' . $r['fecha']);
    }
    redirigir('./');

// ----------------------- Nueva reserva (por teléfono o en persona) -----------------------
case 'nueva':
    $f0 = (string) ($_GET['fecha'] ?? '');
    $d = ['fecha' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $f0) && $f0 >= date('Y-m-d') ? $f0 : date('Y-m-d'), 'hora' => '', 'personas' => 2, 'nombre' => '', 'telefono' => '', 'email' => '', 'comentarios' => '', 'zona' => ''];
    $errores = [];
    if ($post) {
        [$d, $errores] = validar_reserva($_POST, true);
        if (!$errores) {
            $r = crear_reserva($d, 'panel', 'confirmada', $yo);
            if ($n = texto($_POST['notas_internas'] ?? '', 1000)) bd()->prepare('UPDATE reservas SET notas_internas = ? WHERE id = ?')->execute([$n, $r['id']]);
            anotar($yo, 'Creó la reserva #' . $r['id']);
            $msg = 'Reserva guardada y confirmada.';
            if (hay_mesas() && zona_para($r['fecha'], $r['hora'], (int) $r['personas'], (string) $r['zona'], null, (int) $r['id']) === null) $msg .= ' Ojo: según las mesas configuradas, a esa hora ya estabais completos.';
            if (!empty($_POST['avisar']) && $r['email'] !== '') $msg .= correo_cliente($r, 'confirmada') ? ' Correo de confirmación enviado.' : ' ⚠️ El correo no se pudo enviar.';
            aviso_flash($msg);
            redirigir('./?p=reservas&fecha=' . $r['fecha']);
        }
    }
    cabecera_panel('Nueva reserva', 'nueva');
    ?>
    <section class="tarjeta estrecha">
      <h1>Nueva reserva</h1>
      <p class="nota">Para apuntar reservas que llegan por teléfono o en persona. Se guardan ya confirmadas.</p>
      <?php if ($errores): ?><p class="flash error"><?= e(implode(' ', $errores)) ?></p><?php endif; ?>
      <form method="post" action="./?p=nueva" class="form">
        <?= csrf_campo() ?>
        <?= campos_reserva($d) ?>
        <div class="horas-dia" data-horas-dia aria-live="polite"></div>
        <label>Notas internas <textarea name="notas_internas" rows="2" maxlength="1000"></textarea></label>
        <label class="casilla"><input type="checkbox" name="avisar" value="1" checked> Si hay correo, enviar confirmación al cliente</label>
        <button class="boton" type="submit">Guardar reserva</button>
      </form>
    </section>
    <?php
    pie_panel();
    break;

// ----------------------- Ajustes de reservas -----------------------
case 'ajustes':
    $aj = ajustes_reservas();
    if ($post) {
        $nuevo = [
            'activas' => !empty($_POST['activas']),
            'horas' => [],
            'aforo_hora' => max(0, min(500, (int) ($_POST['aforo_hora'] ?? 0))),
            'max_personas' => max(1, min(50, (int) ($_POST['max_personas'] ?? 8))),
            'antelacion_horas' => max(0, min(168, (int) ($_POST['antelacion_horas'] ?? 2))),
            'dias_max' => max(1, min(365, (int) ($_POST['dias_max'] ?? 60))),
            'cerrado' => linea($_POST['cerrado'] ?? '', 2000),
            'aviso' => texto($_POST['aviso'] ?? '', 500),
            'mesas' => [],
            'duracion' => max(30, min(360, (int) ($_POST['duracion'] ?? 120))),
            'zona_cliente' => !empty($_POST['zona_cliente']),
            'recordatorio' => !empty($_POST['recordatorio']),
            'hora_recordatorio' => max(6, min(22, (int) ($_POST['hora_recordatorio'] ?? 11))),
            'cambios_horas' => max(0, min(72, (int) ($_POST['cambios_horas'] ?? 3))),
        ];
        foreach ((array) ($_POST['mesas'] ?? []) as $m) {
            $z = (string) ($m['zona'] ?? ''); $n = (int) ($m['mesas'] ?? 0); $pl = (int) ($m['plazas'] ?? 0);
            if (isset(ZONAS[$z]) && $n > 0 && $pl > 0) $nuevo['mesas'][] = ['zona' => $z, 'mesas' => min($n, 200), 'plazas' => min($pl, 100)];
        }
        for ($i = 1; $i <= 7; $i++) $nuevo['horas'][(string) $i] = implode(', ', lista_horas((string) ($_POST['horas'][$i] ?? '')));
        guardar_ajuste('reservas', $nuevo);
        anotar($yo, 'Cambió los ajustes de reservas');
        // Las reservas futuras que aún no tienen zona se colocan ahora, para que cuenten en el aforo
        if (hay_mesas($nuevo)) {
            $q = bd()->prepare("SELECT * FROM reservas WHERE fecha >= ? AND zona = '' AND estado IN ('pendiente','confirmada') ORDER BY creada");
            $q->execute([date('Y-m-d')]);
            foreach ($q->fetchAll() as $r) {
                $z = zona_para($r['fecha'], $r['hora'], (int) $r['personas'], '', $nuevo, (int) $r['id']) ?? zonas_local($nuevo)[0];
                bd()->prepare('UPDATE reservas SET zona = ? WHERE id = ?')->execute([$z, $r['id']]);
            }
        }
        aviso_flash('Ajustes guardados.');
        redirigir('./?p=ajustes');
    }
    cabecera_panel('Ajustes de reservas', 'ajustes');
    ?>
    <h1>Ajustes de reservas</h1>
    <nav class="pestanas" aria-label="Apartados de los ajustes">
      <a href="#horario">Horario</a><a href="#mesas">Mesas</a><a href="#avisos">Avisos al cliente</a><a href="#limites">Límites</a><a href="#calendario">Calendario</a>
    </nav>
    <form method="post" action="./?p=ajustes" class="form ajustes" data-avisar-cambios>
      <?= csrf_campo() ?>
      <section class="tarjeta" id="horario">
        <h2>Horario de reservas</h2>
        <label class="casilla grande"><input type="checkbox" name="activas" value="1"<?= $aj['activas'] ? ' checked' : '' ?>> Aceptar reservas por la web</label>
        <div class="editor-horario" data-editor-horario hidden></div>
        <div data-horas-texto>
          <p class="ayuda">Horas de llegada que se pueden reservar, separadas por comas. Deja vacío el día que no se reserva (cerrado).</p>
          <?php foreach (DIAS_SEMANA as $i => $dia): ?>
            <label class="fila-dia"><span><?= e(ucfirst($dia)) ?></span><input type="text" name="horas[<?= $i + 1 ?>]" value="<?= e($aj['horas'][(string) ($i + 1)] ?? '') ?>" placeholder="Cerrado" data-dia="<?= $i + 1 ?>"></label>
          <?php endforeach; ?>
        </div>
        <label>Días cerrados o sin reservas online <span class="ayuda">(festivos, vacaciones, eventos privados. Ej.: 24/12/2026, 25/12/2026)</span>
          <input type="text" name="cerrado" value="<?= e($aj['cerrado']) ?>"></label>
      </section>

      <section class="tarjeta" id="mesas">
        <h2>Mesas del local</h2>
        <p class="ayuda">Cuántas mesas tienes de cada tipo y para cuántas personas es cada una. La web asigna sola una mesa a cada reserva y deja de aceptar reservas cuando no queda sitio. Para la barra central pon 1 mesa y el número de taburetes. Sin mesas, no hay control por mesas.</p>
        <div class="tabla-mesas">
          <span class="cab">Tipo</span><span class="cab">Nº de mesas</span><span class="cab">Personas por mesa</span>
          <?php $filas_m = mesas_local($aj); for ($i = 0; $i < max(6, count($filas_m) + 2); $i++): $m = $filas_m[$i] ?? ['zona' => '', 'mesas' => '', 'plazas' => '']; ?>
          <div class="fila-mesa" data-fila-mesa>
            <select name="mesas[<?= $i ?>][zona]" aria-label="Tipo de mesa, fila <?= $i + 1 ?>"><option value="">—</option>
              <?php foreach (ZONAS as $k => $t): ?><option value="<?= $k ?>"<?= $m['zona'] === $k ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
            </select>
            <input type="number" name="mesas[<?= $i ?>][mesas]" min="0" max="200" value="<?= e((string) $m['mesas']) ?>" aria-label="Número de mesas, fila <?= $i + 1 ?>">
            <input type="number" name="mesas[<?= $i ?>][plazas]" min="0" max="100" value="<?= e((string) $m['plazas']) ?>" aria-label="Personas por mesa, fila <?= $i + 1 ?>">
          </div>
          <?php endfor; ?>
        </div>
        <p class="nota" data-total-plazas><?php if (hay_mesas($aj)): ?><strong>Ahora mismo:</strong> <?= e(resumen_mesas($aj)) ?>.<?php endif; ?></p>
        <div class="rejilla-form">
          <label>Tiempo que se ocupa una mesa <span class="ayuda">(minutos)</span><input type="number" name="duracion" min="30" max="360" step="15" value="<?= (int) $aj['duracion'] ?>"></label>
        </div>
        <label class="casilla"><input type="checkbox" name="zona_cliente" value="1"<?= $aj['zona_cliente'] ? ' checked' : '' ?>> Dejar que el cliente elija dónde sentarse (mesa baja, alta o barra)</label>
      </section>

      <section class="tarjeta" id="avisos">
        <h2>Avisos al cliente</h2>
        <label class="casilla"><input type="checkbox" name="recordatorio" value="1"<?= $aj['recordatorio'] ? ' checked' : '' ?>> Enviar un correo de recordatorio el día antes, con botón para confirmar que viene</label>
        <div class="rejilla-form">
          <label>Hora de envío del recordatorio <select name="hora_recordatorio">
            <?php for ($h = 6; $h <= 22; $h++): ?><option value="<?= $h ?>"<?= (int) $aj['hora_recordatorio'] === $h ? ' selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?>
          </select></label>
          <label>El cliente puede cambiar o anular hasta <span class="ayuda">(horas antes)</span><input type="number" name="cambios_horas" min="0" max="72" value="<?= (int) $aj['cambios_horas'] ?>"></label>
        </div>
        <label>Aviso encima del formulario de reservas <span class="ayuda">(opcional)</span><textarea name="aviso" rows="2" maxlength="500"><?= e($aj['aviso']) ?></textarea></label>
      </section>

      <section class="tarjeta" id="limites">
        <h2>Límites de las reservas por la web</h2>
        <div class="rejilla-form">
          <label>Máximo de personas por reserva <input type="number" name="max_personas" min="1" max="50" value="<?= (int) $aj['max_personas'] ?>"></label>
          <label>Aforo por hora de llegada <span class="ayuda">(personas; 0 = sin límite. No se usa si has puesto mesas)</span><input type="number" name="aforo_hora" min="0" max="500" value="<?= (int) $aj['aforo_hora'] ?>"></label>
          <label>Antelación mínima <span class="ayuda">(horas)</span><input type="number" name="antelacion_horas" min="0" max="168" value="<?= (int) $aj['antelacion_horas'] ?>"></label>
          <label>Reservar hasta <span class="ayuda">(días vista)</span><input type="number" name="dias_max" min="1" max="365" value="<?= (int) $aj['dias_max'] ?>"></label>
        </div>
      </section>
      <div class="barra-guardar"><span class="estado-cambios" data-estado-cambios aria-live="polite"></span><button class="boton" type="submit">Guardar ajustes</button></div>
    </form>
    <section class="tarjeta" id="calendario">
      <h2>Ver las reservas en Google Calendar</h2>
      <?php $tok = (string) ajuste('ical_token', ''); if ($tok === ''): ?>
        <p class="ayuda">Crea un enlace privado y pégalo en Google Calendar (en el ordenador: «Otros calendarios» › «+» › «Desde URL»). Verás ahí las reservas confirmadas; se actualiza solo, cada pocas horas. Solo lectura: las reservas se siguen gestionando aquí.</p>
        <form method="post" action="./?p=calendario" class="form"><?= csrf_campo() ?><input type="hidden" name="accion" value="crear"><button class="boton" type="submit">Crear enlace del calendario</button></form>
      <?php else: $url_cal = rtrim((string) cfg('url'), '/') . '/gestion/calendario.php?t=' . $tok; ?>
        <p class="ayuda">Pega este enlace en Google Calendar: en el ordenador, «Otros calendarios» › «+» › «Desde URL». Verás las reservas confirmadas con nombre, personas y teléfono; Google lo actualiza solo cada pocas horas. Quien tenga el enlace puede ver las reservas: no lo compartas.</p>
        <div class="copiar-enlace"><input type="text" readonly value="<?= e($url_cal) ?>" id="url-calendario" aria-label="Enlace del calendario"><button class="boton sec" type="button" data-copiar="url-calendario">Copiar</button></div>
        <div class="acciones">
          <form method="post" action="./?p=calendario" data-confirmar="El enlace actual dejará de funcionar y tendrás que pegar el nuevo en Google Calendar. ¿Seguir?"><?= csrf_campo() ?><input type="hidden" name="accion" value="crear"><button class="boton sec" type="submit">Cambiar el enlace</button></form>
          <form method="post" action="./?p=calendario" data-confirmar="El calendario dejará de verse en Google Calendar. ¿Seguir?"><?= csrf_campo() ?><input type="hidden" name="accion" value="quitar"><button class="boton enlace-peligro" type="submit">Desactivar</button></form>
        </div>
      <?php endif; ?>
    </section>
    <section class="tarjeta">
      <p class="nota">Los avisos de reservas nuevas llegan a <strong><?= e((string) cfg('email_reservas')) ?></strong> (se cambia en privado/config.php).</p>
      <form method="post" action="./?p=prueba_correo" class="form"><?= csrf_campo() ?><button class="boton sec" type="submit">Enviar un correo de prueba a esa dirección</button></form>
    </section>
    <?php
    pie_panel();
    break;

case 'calendario':
    if ($post) {
        $crear = ($_POST['accion'] ?? '') === 'crear';
        guardar_ajuste('ical_token', $crear ? bin2hex(random_bytes(24)) : '');
        anotar($yo, $crear ? 'Creó un enlace nuevo del calendario' : 'Desactivó el enlace del calendario');
        aviso_flash($crear ? 'Enlace del calendario listo. Cópialo y pégalo en Google Calendar.' : 'Enlace del calendario desactivado.');
    }
    redirigir('./?p=ajustes#calendario');

case 'prueba_correo':
    if ($post) {
        $ok = enviar_correo((string) cfg('email_reservas'), 'Prueba del panel de Pepe Payá', "Si lees esto, el envío de correos de la web funciona.\n\nEnviado por $yo el " . date('d/m/Y H:i') . ".\n");
        aviso_flash($ok ? 'Correo de prueba enviado. Revisa la bandeja (y la carpeta de spam).' : 'No se pudo enviar. Revisa los datos SMTP de privado/config.php. El detalle está en privado/datos/errores.log.', $ok ? 'ok' : 'error');
    }
    redirigir('./?p=ajustes');

// ----------------------- Editar la carta y la web -----------------------
case 'contenido':
    $esq = esquemas();
    $f = (string) ($_GET['f'] ?? '');
    cabecera_panel('Carta y web', 'contenido');
    if (!isset($esq[$f])) {
        echo '<h1>Carta y contenidos de la web</h1><p class="nota">Lo que guardes aquí aparece en la web y en los QR al momento.</p><div class="mosaico">';
        foreach ($esq as $k => $s) echo '<a class="tarjeta enlace" href="./?p=contenido&amp;f=' . e($k) . '"><span class="icono">' . ico($s['icono']) . '</span><strong>' . e($s['titulo']) . '</strong><span class="nota">' . e($s['desc']) . '</span></a>';
        echo '</div>';
        pie_panel();
        break;
    }
    $datos = leer_contenido($f);
    ?>
    <p><a href="./?p=contenido">‹ Todos los apartados</a></p>
    <h1 class="con-icono"><?= ico($esq[$f]['icono']) ?> <?= e($esq[$f]['titulo']) ?></h1>
    <p class="nota"><?= e($esq[$f]['desc']) ?></p>
    <script type="application/json" id="esquema"><?= json_encode($esq[$f]['campos'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
    <script type="application/json" id="datos"><?= json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
    <form id="editor" class="form editor" data-archivo="<?= e($f) ?>" data-csrf="<?= e($_SESSION['csrf']) ?>"></form>
    <div class="barra-guardar"><span id="estado-guardado" aria-live="polite"></span><button class="boton" type="button" id="guardar">Guardar cambios</button></div>
    <?php if ($f === 'vinos'): ?>
    <details class="tarjeta copias"><summary>Agrupar por D.O. automáticamente</summary>
      <p class="nota">Pasa cada vino a una subsección con el nombre de su «Denominación / zona» (por ejemplo, todos los tintos de «D.O. Ribeiro» juntos). Los vinos sin denominación se quedan como están. Se guarda una copia antes, así que se puede deshacer en «Versiones anteriores». Guarda antes los cambios pendientes.</p>
      <form method="post" action="./?p=agrupar_vinos" class="form" data-confirmar="¿Agrupar los vinos por denominación? Se guarda una copia de la carta actual.">
        <?= csrf_campo() ?><button class="boton sec" type="submit">Agrupar por D.O.</button>
      </form>
    </details>
    <?php endif; ?>
    <?php if ($copias = copias_de($f)): ?>
    <details class="tarjeta copias"><summary>Versiones anteriores (para deshacer)</summary>
      <form method="post" action="./?p=restaurar" class="form" data-confirmar="¿Volver a esta versión? Lo actual se guarda también como copia.">
        <?= csrf_campo() ?><input type="hidden" name="f" value="<?= e($f) ?>">
        <select name="copia"><?php foreach ($copias as $c): preg_match('/-(\d{8})-(\d{6})\.json$/', $c, $m); ?>
          <option value="<?= e($c) ?>"><?= e(DateTime::createFromFormat('Ymd His', $m[1] . ' ' . $m[2])->format('d/m/Y H:i:s')) ?></option><?php endforeach; ?></select>
        <button class="boton sec" type="submit">Restaurar esta versión</button>
      </form>
    </details>
    <?php endif;
    pie_panel(['editor.js', 'panel.js']);
    break;

case 'guardar':
    if (!$post) json_salida(['error' => 'Método no permitido'], 405);
    $f = (string) ($_GET['f'] ?? '');
    $cuerpo = json_decode((string) file_get_contents('php://input', false, null, 0, 2_000_000), true);
    try {
        if (!is_array($cuerpo)) throw new InvalidArgumentException('Datos no válidos.');
        $tr = guardar_contenido($f, $cuerpo, $yo);
        json_salida(['ok' => true, 'traduccion' => $tr]);
    } catch (InvalidArgumentException $ex) {
        json_salida(['error' => $ex->getMessage()], 422);
    }

case 'restaurar':
    $f = (string) ($_POST['f'] ?? '');
    $c = basename((string) ($_POST['copia'] ?? ''));
    if ($post && isset(esquemas()[$f]) && preg_match('/^' . preg_quote($f, '/') . '-\d{8}-\d{6}\.json$/', $c) && is_file(DATOS . '/copias/' . $c)) {
        $d = json_decode((string) file_get_contents(DATOS . '/copias/' . $c), true);
        try { guardar_contenido($f, is_array($d) ? $d : [], $yo); aviso_flash('Versión restaurada.'); }
        catch (Throwable $ex) { aviso_flash('No se pudo restaurar: ' . $ex->getMessage(), 'error'); }
    }
    redirigir('./?p=contenido&f=' . rawurlencode($f));

case 'agrupar_vinos':
    if ($post) {
        try { guardar_contenido('vinos', agrupar_vinos_por_zona(leer_contenido('vinos')), $yo); aviso_flash('Vinos agrupados por denominación. Revisa el orden de las subsecciones.'); }
        catch (Throwable $ex) { aviso_flash('No se pudo agrupar: ' . $ex->getMessage(), 'error'); }
    }
    redirigir('./?p=contenido&f=vinos');

case 'subir':
    if (!$post) json_salida(['error' => 'Método no permitido'], 405);
    if (!limite_ok('subir|' . $U['id'], 60, 3600)) json_salida(['error' => 'Demasiadas subidas seguidas. Espera un poco.'], 429);
    try {
        $ruta = subir_imagen($_FILES['imagen'] ?? []);
        anotar($yo, 'Subió una imagen', $ruta);
        json_salida(['ruta' => $ruta]);
    } catch (InvalidArgumentException $ex) {
        json_salida(['error' => $ex->getMessage()], 422);
    }

// ----------------------- Idiomas: traducción automática -----------------------
case 'idiomas':
    $nombres_ap = ['carta' => 'Carta de comida', 'vinos' => 'Vinos', 'sugerencias' => 'Sugerencias', 'promociones' => 'Promociones', 'galeria' => 'Fotos', 'local' => 'Datos del local'];
    $ap = (string) ($_GET['ap'] ?? 'carta');
    if (!isset($nombres_ap[$ap])) $ap = 'carta';
    if ($post) {
        $accion = (string) ($_POST['accion'] ?? '');
        if ($accion === 'clave') {
            $c = trim((string) ($_POST['deepl_clave'] ?? ''));
            if ($c !== '' && !preg_match('/^[A-Za-z0-9:\-]{20,120}$/', $c)) { aviso_flash('Esa clave no parece de DeepL. Cópiala entera desde tu cuenta de DeepL.', 'error'); redirigir('./?p=idiomas'); }
            guardar_ajuste('deepl_clave', $c);
            anotar($yo, $c === '' ? 'Quitó la clave de DeepL' : 'Guardó la clave de DeepL');
            if ($c !== '') {
                $r = traducir_pendientes();
                aviso_flash($r['error'] ? 'Clave guardada, pero la traducción ha fallado: ' . $r['error'] : 'Clave guardada. Textos traducidos ahora: ' . $r['nuevas'] . '.', $r['error'] ? 'error' : 'ok');
            } else aviso_flash('Clave quitada. Lo nuevo se verá en castellano hasta que pongas otra.');
        } elseif ($accion === 'traducir') {
            $r = traducir_pendientes(!empty($_POST['todo']));
            anotar($yo, 'Tradujo los textos pendientes', (string) $r['nuevas']);
            aviso_flash($r['error'] ? 'No se pudo traducir: ' . $r['error'] : ($r['nuevas'] ? 'Textos traducidos: ' . $r['nuevas'] . '.' : 'Todo estaba ya traducido.'), $r['error'] ? 'error' : 'ok');
        } elseif ($accion === 'corregir') {
            $cambios = [];
            foreach ((array) ($_POST['k'] ?? []) as $i => $t) {
                if (!is_string($t)) continue;
                foreach (IDIOMAS_WEB as $l => $_) if (isset($_POST[$l][$i])) $cambios[$t][$l] = (string) $_POST[$l][$i];
            }
            $iguales = [];
            foreach ((array) ($_POST['igual'] ?? []) as $i) if (isset($_POST['k'][$i]) && is_string($_POST['k'][$i])) $iguales[] = $_POST['k'][$i];
            $n = guardar_correcciones($cambios, $iguales);
            anotar($yo, 'Corrigió traducciones', (string) $n);
            aviso_flash($n ? 'Traducciones guardadas (' . $n . ' cambios).' : 'No había cambios.');
        }
        redirigir('./?p=idiomas&ap=' . rawurlencode($ap));
    }
    $clave = clave_deepl();
    $est = ajuste('traduccion_estado', null);
    $mem = leer_traducciones();
    $todos = textos_traducibles();
    $faltan = 0;
    $falta_ap = array_fill_keys(array_keys($nombres_ap), 0);
    $sin_traducir = fn(string $t) => (bool) array_filter(array_keys(IDIOMAS_WEB), fn($l) => trim((string) ($mem[$t][$l] ?? '')) === '');
    foreach ($todos as $t => $a) if ($sin_traducir((string) $t)) { $faltan++; if (isset($falta_ap[$a])) $falta_ap[$a]++; }
    $solo_falta = ($_GET['ver'] ?? '') !== 'todo' && $falta_ap[$ap] > 0;
    cabecera_panel('Idiomas', 'idiomas');
    ?>
    <h1>Idiomas de la web</h1>
    <p class="nota">La web está en castellano y también en <strong>galego</strong>, <strong>English</strong>, <strong>français</strong>, <strong>Deutsch</strong> e <strong>italiano</strong>. Tú escribes la carta en castellano: al guardar, lo nuevo se traduce solo. Aquí puedes revisar y corregir cualquier traducción.</p>

    <section class="tarjeta">
      <h2>Traducción automática (DeepL)</h2>
      <?php if ($clave): ?>
        <p>✓ Clave guardada (termina en <code><?= e(substr($clave, -6)) ?></code>).</p>
      <?php else: ?>
        <p><strong>Falta la clave de DeepL.</strong> Sin ella, los platos nuevos se ven en castellano en las otras versiones.</p>
        <ol class="ayuda">
          <li>Entra en <a href="https://www.deepl.com/es/developers" target="_blank" rel="noopener noreferrer">deepl.com/es/developers</a> y crea una cuenta con el plan gratuito <strong>Developer</strong> (no pide tarjeta; incluye 1.000.000 de caracteres. Un plato nuevo traducido a los cinco idiomas gasta unos 350, así que da para años).</li>
          <li>En tu cuenta de DeepL, ve a «Claves API» y copia la clave.</li>
          <li>Pégala aquí abajo y pulsa Guardar.</li>
        </ol>
      <?php endif; ?>
      <form method="post" action="./?p=idiomas" class="form">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="clave">
        <label><?= $clave ? 'Cambiar la clave' : 'Clave de DeepL' ?> <input type="password" name="deepl_clave" autocomplete="off" spellcheck="false" placeholder="Pega aquí la clave de DeepL"></label>
        <button class="boton" type="submit">Guardar clave</button>
        <?php if ($clave): ?><span class="ayuda">Si la dejas vacía y guardas, se quita.</span><?php endif; ?>
      </form>
      <?php if ($est): ?>
        <p class="nota">Última traducción: <?= e(DateTime::createFromFormat('Y-m-d H:i:s', (string) $est['momento'])?->format('d/m/Y H:i') ?? '') ?> · <?= (int) $est['nuevas'] ?> textos nuevos<?= $est['error'] ? ' · <strong>' . e($est['error']) . '</strong>' : '' ?></p>
      <?php endif; ?>
      <p><?= $faltan ? '<strong>' . $faltan . ' textos</strong> sin traducir del todo.' : 'Todos los textos están traducidos.' ?></p>
      <form method="post" action="./?p=idiomas&amp;ap=<?= e($ap) ?>" class="form fila">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="traducir">
        <button class="boton sec" type="submit"<?= $clave ? '' : ' disabled' ?>>Traducir ahora lo que falte</button>
      </form>
    </section>

    <nav class="pestanas" aria-label="Apartados">
      <?php foreach ($nombres_ap as $k => $n): ?><a href="./?p=idiomas&amp;ap=<?= e($k) ?>"<?= $k === $ap ? ' aria-current="page"' : '' ?>><?= e($n) ?><?php if ($falta_ap[$k]): ?> <span class="globo" title="Textos sin traducir"><?= $falta_ap[$k] ?></span><?php endif; ?></a><?php endforeach; ?>
    </nav>
    <section class="tarjeta">
      <h2>Revisar traducciones · <?= e($nombres_ap[$ap]) ?></h2>
      <p class="ayuda">Corrige lo que quieras y pulsa Guardar. Lo que corrijas tú se queda así y DeepL no lo vuelve a cambiar. Si borras una traducción, se vuelve a traducir sola. Marca «No traducir» en nombres propios (por ejemplo «Pulpo á feira» o «Croca»): saldrán igual en todos los idiomas.</p>
      <?php $lista = array_keys(array_filter($todos, fn($a) => $a === $ap));
            if ($solo_falta) $lista = array_values(array_filter($lista, fn($t) => $sin_traducir((string) $t))); ?>
      <p class="filtro-idiomas"><?php if ($solo_falta): ?>Se ven solo los <strong><?= count($lista) ?></strong> textos que faltan por traducir. <a href="./?p=idiomas&amp;ap=<?= e($ap) ?>&amp;ver=todo">Ver todos</a>
        <?php elseif ($falta_ap[$ap]): ?>Se ven todos los textos. <a href="./?p=idiomas&amp;ap=<?= e($ap) ?>">Ver solo los que faltan (<?= $falta_ap[$ap] ?>)</a>
        <?php else: ?>Todo este apartado está traducido.<?php endif; ?></p>
      <?php if (!$lista): ?><p class="nota">No hay textos en este apartado.</p><?php else: ?>
      <form method="post" action="./?p=idiomas&amp;ap=<?= e($ap) ?>" class="form traducciones">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="corregir">
        <?php foreach ($lista as $i => $t): $e = $mem[$t] ?? []; $man = (array) ($e['manual'] ?? []); ?>
        <fieldset class="traduccion">
          <legend><?= e($t) ?></legend>
          <input type="hidden" name="k[<?= $i ?>]" value="<?= e($t) ?>">
          <?php foreach (IDIOMAS_WEB as $l => $nom): $largo = mb_strlen($t) > 70; ?>
            <label><span><?= strtoupper($l) ?><?= in_array($l, $man, true) ? ' <small title="Corregido a mano">✎</small>' : '' ?></span>
              <?php if ($largo): ?><textarea name="<?= $l ?>[<?= $i ?>]" rows="2" lang="<?= $l ?>"><?= e($e[$l] ?? '') ?></textarea>
              <?php else: ?><input type="text" name="<?= $l ?>[<?= $i ?>]" value="<?= e($e[$l] ?? '') ?>" lang="<?= $l ?>" placeholder="(sin traducir: se ve en castellano)"><?php endif; ?>
            </label>
          <?php endforeach; ?>
          <label class="casilla"><input type="checkbox" name="igual[]" value="<?= $i ?>"> No traducir (igual en todos los idiomas)</label>
        </fieldset>
        <?php endforeach; ?>
        <div class="barra-guardar"><button class="boton" type="submit">Guardar traducciones</button></div>
      </form>
      <?php endif; ?>
    </section>
    <?php
    pie_panel();
    break;

// ----------------------- Mi cuenta: contraseña y 2FA -----------------------
case 'cuenta':
    if ($post) {
        $acc = $_POST['accion'] ?? '';
        if (!password_verify((string) ($_POST['actual'] ?? ''), $U['clave_hash'])) {
            aviso_flash('La contraseña actual no es correcta.', 'error');
        } elseif ($acc === 'clave') {
            if ($err = validar_clave($_POST)) aviso_flash($err, 'error');
            else {
                bd()->prepare('UPDATE usuarios SET clave_hash = ? WHERE id = ?')->execute([password_hash((string) $_POST['clave'], PASSWORD_DEFAULT), $U['id']]);
                anotar($yo, 'Cambió su contraseña');
                session_regenerate_id(true);
                aviso_flash('Contraseña cambiada.');
            }
        } elseif ($acc === 'activar2fa' && !empty($_SESSION['totp_nuevo'])) {
            if ($paso = totp_valido($_SESSION['totp_nuevo'], (string) ($_POST['codigo'] ?? ''))) {
                bd()->prepare('UPDATE usuarios SET totp_secreto = ?, totp_ultimo = ? WHERE id = ?')->execute([$_SESSION['totp_nuevo'], $paso, $U['id']]);
                unset($_SESSION['totp_nuevo']);
                anotar($yo, 'Activó la verificación en dos pasos');
                aviso_flash('Verificación en dos pasos activada. A partir de ahora te pediremos el código al entrar.');
            } else aviso_flash('El código no es correcto. Comprueba que la hora del móvil es automática y prueba otra vez.', 'error');
        } elseif ($acc === 'quitar2fa') {
            bd()->prepare('UPDATE usuarios SET totp_secreto = NULL, totp_ultimo = 0 WHERE id = ?')->execute([$U['id']]);
            anotar($yo, 'Desactivó la verificación en dos pasos');
            aviso_flash('Verificación en dos pasos desactivada.', 'error');
        }
        redirigir('./?p=cuenta');
    }
    if (!$U['totp_secreto'] && empty($_SESSION['totp_nuevo'])) $_SESSION['totp_nuevo'] = base32_cod(random_bytes(20));
    $host = parse_url((string) cfg('url'), PHP_URL_HOST) ?: 'pepepaya';
    $uri = 'otpauth://totp/' . rawurlencode('Pepe Payá (' . $host . '):' . $yo) . '?secret=' . ($_SESSION['totp_nuevo'] ?? '') . '&issuer=' . rawurlencode('Pepe Payá');
    cabecera_panel('Mi cuenta', 'cuenta');
    ?>
    <h1>Mi cuenta · <?= e($yo) ?></h1>
    <div class="ficha">
      <section class="tarjeta">
        <h2>Verificación en dos pasos</h2>
        <?php if ($U['totp_secreto']): ?>
          <p class="flash ok">✓ Activada. Al entrar se pide el código de tu aplicación.</p>
          <form method="post" action="./?p=cuenta" class="form" data-confirmar="¿Seguro? Tu cuenta quedará menos protegida.">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="quitar2fa">
            <label>Contraseña actual <input type="password" name="actual" required autocomplete="current-password"></label>
            <button class="boton peligro" type="submit">Desactivar</button>
          </form>
        <?php else: ?>
          <p><strong>Muy recomendable.</strong> Aunque alguien averigüe tu contraseña, no podrá entrar sin tu móvil.</p>
          <ol>
            <li>Instala en el móvil <em>Google Authenticator</em>, <em>Microsoft Authenticator</em> o <em>2FAS</em>.</li>
            <li>Pulsa «+» y escanea este código:</li>
          </ol>
          <div class="qr-2fa" data-otpauth="<?= e($uri) ?>"></div>
          <p class="nota">¿No puedes escanear? Escribe esta clave a mano: <code><?= e(trim(chunk_split($_SESSION['totp_nuevo'], 4, ' '))) ?></code></p>
          <form method="post" action="./?p=cuenta" class="form">
            <?= csrf_campo() ?><input type="hidden" name="accion" value="activar2fa">
            <label>3. Escribe el código de 6 cifras que muestra la aplicación <input type="text" name="codigo" inputmode="numeric" autocomplete="one-time-code" required></label>
            <label>Contraseña actual <input type="password" name="actual" required autocomplete="current-password"></label>
            <button class="boton" type="submit">Activar</button>
          </form>
        <?php endif; ?>
      </section>
      <section class="tarjeta">
        <h2>Cambiar contraseña</h2>
        <form method="post" action="./?p=cuenta" class="form">
          <?= csrf_campo() ?><input type="hidden" name="accion" value="clave">
          <label>Contraseña actual <input type="password" name="actual" required autocomplete="current-password"></label>
          <?= campos_usuario(false) ?>
          <button class="boton" type="submit">Cambiar contraseña</button>
        </form>
      </section>
    </div>
    <?php
    pie_panel(['../assets/vendor/qrcode.js', 'panel.js']);
    break;

// ----------------------- Usuarios -----------------------
case 'usuarios':
    if ($post) {
        if (!password_verify((string) ($_POST['actual'] ?? ''), $U['clave_hash'])) aviso_flash('Tu contraseña actual no es correcta.', 'error');
        elseif (($_POST['accion'] ?? '') === 'crear') {
            if ($err = validar_nuevo_usuario($_POST)) aviso_flash($err, 'error');
            else { $n = crear_usuario($_POST); anotar($yo, 'Creó el usuario ' . $n['usuario']); aviso_flash('Usuario ' . $n['usuario'] . ' creado. Pídele que active la verificación en dos pasos.'); }
        } elseif (($_POST['accion'] ?? '') === 'borrar') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id === (int) $U['id']) aviso_flash('No puedes borrarte a ti mismo.', 'error');
            else {
                $q = bd()->prepare('SELECT usuario FROM usuarios WHERE id = ?'); $q->execute([$id]);
                if ($nom = $q->fetchColumn()) { bd()->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$id]); anotar($yo, 'Borró el usuario ' . $nom); aviso_flash('Usuario borrado.'); }
            }
        }
        redirigir('./?p=usuarios');
    }
    $lista = bd()->query('SELECT id, usuario, nombre, totp_secreto IS NOT NULL AS dos, ultimo_acceso FROM usuarios ORDER BY usuario')->fetchAll();
    cabecera_panel('Usuarios', '');
    ?>
    <h1>Usuarios del panel</h1>
    <p class="nota">Cada persona con su propio usuario (no compartáis contraseñas). Así queda registrado quién confirma cada reserva.</p>
    <table class="tabla"><thead><tr><th>Usuario</th><th>Nombre</th><th>2 pasos</th><th>Último acceso</th><th></th></tr></thead><tbody>
    <?php foreach ($lista as $l): ?>
      <tr><td><?= e($l['usuario']) ?></td><td><?= e($l['nombre']) ?></td><td><?= $l['dos'] ? '✓' : '<span class="aviso-txt">No</span>' ?></td>
      <td><?= $l['ultimo_acceso'] ? e(date('d/m/Y H:i', strtotime($l['ultimo_acceso']))) : '—' ?></td>
      <td><?php if ((int) $l['id'] !== (int) $U['id']): ?>
        <form method="post" action="./?p=usuarios" class="en-linea" data-confirmar="¿Borrar el usuario <?= e($l['usuario']) ?>?"><?= csrf_campo() ?>
          <input type="hidden" name="accion" value="borrar"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
          <input type="password" name="actual" required placeholder="Tu contraseña" aria-label="Tu contraseña" autocomplete="current-password">
          <button class="boton peligro peq" type="submit">Borrar</button></form>
      <?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <section class="tarjeta estrecha">
      <h2>Añadir usuario</h2>
      <form method="post" action="./?p=usuarios" class="form"><?= csrf_campo() ?><input type="hidden" name="accion" value="crear">
        <?= campos_usuario() ?>
        <label>Tu contraseña actual (para confirmar) <input type="password" name="actual" required autocomplete="current-password"></label>
        <button class="boton" type="submit">Crear usuario</button>
      </form>
    </section>
    <?php
    pie_panel();
    break;

case 'registro':
    $lista = bd()->query('SELECT * FROM registro ORDER BY id DESC LIMIT 300')->fetchAll();
    cabecera_panel('Actividad', '');
    echo '<h1>Actividad del panel</h1><p class="nota">Últimos 300 movimientos (se borran solos al cabo de un año).</p><table class="tabla"><thead><tr><th>Cuándo</th><th>Quién</th><th>Qué</th><th>Detalle</th></tr></thead><tbody>';
    foreach ($lista as $l) echo '<tr><td>' . e(date('d/m/Y H:i', strtotime($l['momento']))) . '</td><td>' . e($l['usuario']) . '</td><td>' . e($l['accion']) . '</td><td>' . e($l['detalle']) . '</td></tr>';
    echo '</tbody></table>';
    pie_panel();
    break;

default:
    redirigir('./');
}

function campos_reserva(array $r): string {
    ob_start(); ?>
    <div class="rejilla-form">
      <label>Día <input type="date" name="fecha" required value="<?= e($r['fecha']) ?>"></label>
      <label>Hora <input type="time" name="hora" required step="300" value="<?= e($r['hora']) ?>"></label>
      <label>Personas <input type="number" name="personas" min="1" max="200" required value="<?= (int) $r['personas'] ?>"></label>
      <?php if (hay_mesas()): ?>
      <label>Zona <select name="zona"><option value="">Automática</option>
        <?php foreach (zonas_local() as $z): ?><option value="<?= $z ?>"<?= ($r['zona'] ?? '') === $z ? ' selected' : '' ?>><?= e(ZONAS[$z]) ?></option><?php endforeach; ?>
      </select></label>
      <?php endif; ?>
    </div>
    <label>Nombre <input type="text" name="nombre" required maxlength="80" value="<?= e($r['nombre']) ?>"></label>
    <div class="rejilla-form">
      <label>Teléfono <input type="tel" name="telefono" required maxlength="25" value="<?= e($r['telefono']) ?>"></label>
      <label>Correo <span class="ayuda">(opcional)</span><input type="email" name="email" maxlength="254" value="<?= e($r['email']) ?>"></label>
    </div>
    <label>Comentarios del cliente <textarea name="comentarios" rows="2" maxlength="500"><?= e($r['comentarios']) ?></textarea></label>
    <?php return (string) ob_get_clean();
}
