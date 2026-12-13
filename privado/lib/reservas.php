<?php
/* Lógica de reservas: horarios, disponibilidad, alta, cambios de estado y avisos por correo. */
declare(strict_types=1);

const ESTADOS = [
    'pendiente'  => 'Pendiente',
    'confirmada' => 'Confirmada',
    'rechazada'  => 'Rechazada',
    'cancelada'  => 'Cancelada',
    'no_vino'    => 'No se presentó',
];

const ZONAS = [
    'baja'  => 'Mesa baja',
    'alta'  => 'Mesa alta',
    'barra' => 'Barra central',
];

function ajustes_reservas(): array {
    $comidas = '13:30, 14:00, 14:30, 15:00';
    $cenas = '20:30, 21:00, 21:30, 22:00';
    $def = [
        'activas' => true,
        // Clave = día de la semana ISO (1 = lunes … 7 = domingo). Vacío = no se aceptan reservas ese día.
        'horas' => ['1' => '', '2' => "$comidas, $cenas", '3' => "$comidas, $cenas", '4' => "$comidas, $cenas",
                    '5' => "$comidas, $cenas", '6' => "$comidas, $cenas", '7' => ''],
        'aforo_hora' => 0,        // personas máximas por hora de llegada (0 = sin límite; todo queda pendiente igualmente)
        'max_personas' => 8,      // más personas → "llámanos"
        'antelacion_horas' => 2,  // no se puede reservar con menos antelación
        'dias_max' => 60,         // hasta cuántos días vista
        'cerrado' => '',          // fechas sin reservas: "24/12/2026, 25/12/2026, 2027-01-01"
        'aviso' => '',            // texto que se muestra encima del formulario
        // Mesas del local: [['zona' => 'baja', 'mesas' => 6, 'plazas' => 4], …]. Vacío = sin control por mesas.
        'mesas' => [],
        'duracion' => 120,        // minutos que se ocupa una mesa (para saber si una hora se solapa con otra)
        'zona_cliente' => true,   // el cliente puede elegir dónde sentarse
        'recordatorio' => true,   // correo automático el día antes
        'hora_recordatorio' => 11,
        'cambios_horas' => 3,     // hasta cuántas horas antes puede el cliente cambiar o anular por la web
    ];
    $a = ajuste('reservas', []);
    return array_replace($def, is_array($a) ? $a : []);
}

/** Convierte "13:30, 14:00 21:00" en ['13:30','14:00','21:00'] (válidas, ordenadas, sin repetir) */
function lista_horas(string $t): array {
    preg_match_all('/\b([01]?\d|2[0-3])[:.h]([0-5]\d)\b/', $t, $m, PREG_SET_ORDER);
    $h = [];
    foreach ($m as $x) $h[] = sprintf('%02d:%02d', (int) $x[1], (int) $x[2]);
    $h = array_values(array_unique($h));
    sort($h);
    return $h;
}

function fechas_cerradas(string $t): array {
    $res = [];
    foreach (preg_split('/[\s,;]+/', $t) as $f) {
        if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/', $f, $m)) $f = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        if (fecha_valida($f)) $res[$f] = true;
    }
    return $res;
}

function ocupacion(string $fecha, string $hora): int {
    $q = bd()->prepare("SELECT COALESCE(SUM(personas),0) FROM reservas WHERE fecha = ? AND hora = ? AND estado IN ('pendiente','confirmada')");
    $q->execute([$fecha, $hora]);
    return (int) $q->fetchColumn();
}

// ---------------- Mesas y aforo ----------------

/** Mesas configuradas, limpias: [['zona'=>'baja','mesas'=>6,'plazas'=>4], …] */
function mesas_local(?array $aj = null): array {
    $aj = $aj ?? ajustes_reservas();
    $res = [];
    foreach ((array) ($aj['mesas'] ?? []) as $m) {
        $z = (string) ($m['zona'] ?? ''); $n = (int) ($m['mesas'] ?? 0); $p = (int) ($m['plazas'] ?? 0);
        if (isset(ZONAS[$z]) && $n > 0 && $p > 0) $res[] = ['zona' => $z, 'mesas' => min($n, 200), 'plazas' => min($p, 100)];
    }
    return $res;
}
function hay_mesas(?array $aj = null): bool { return mesas_local($aj) !== []; }

/** Zonas que existen en el local, en orden de preferencia (baja, alta, barra) */
function zonas_local(?array $aj = null): array {
    $z = array_unique(array_column(mesas_local($aj), 'zona'));
    return array_values(array_filter(array_keys(ZONAS), fn($k) => in_array($k, $z, true)));
}

/** Plazas totales de una zona y lista de mesas (tamaños) */
function mesas_de_zona(string $zona, array $aj): array {
    $t = [];
    foreach (mesas_local($aj) as $m) if ($m['zona'] === $zona) for ($i = 0; $i < $m['mesas']; $i++) $t[] = $m['plazas'];
    sort($t);
    return $t;
}

function minutos(string $hhmm): int { [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]); return $h * 60 + $m; }

/** Reservas activas que coinciden en el tiempo con $hora ese día (según la duración de la mesa) */
function reservas_solapadas(string $fecha, string $hora, array $aj, int $excluir = 0): array {
    $q = bd()->prepare("SELECT id, hora, personas, zona FROM reservas WHERE fecha = ? AND estado IN ('pendiente','confirmada') AND id <> ?");
    $q->execute([$fecha, $excluir]);
    $dur = max(30, (int) $aj['duracion']);
    $t0 = minutos($hora);
    return array_values(array_filter($q->fetchAll(), fn($r) => abs(minutos($r['hora']) - $t0) < $dur));
}

/** Quita de $libres la mesa (o mesas juntas) para $p personas. Devuelve false si no caben. */
function asignar_mesa(array &$libres, int $p): bool {
    foreach ($libres as $i => $t) if ($t >= $p) { unset($libres[$i]); $libres = array_values($libres); return true; }
    // Juntar mesas: las más grandes primero
    rsort($libres);
    $suma = 0; $usar = 0;
    foreach ($libres as $t) { $suma += $t; $usar++; if ($suma >= $p) break; }
    if ($suma < $p) { sort($libres); return false; }
    $libres = array_slice($libres, $usar);
    sort($libres);
    return true;
}

/** ¿Caben $personas en $zona a esa hora? */
function cabe_en_zona(string $zona, string $fecha, string $hora, int $personas, array $aj, int $excluir = 0): bool {
    $mesas = mesas_de_zona($zona, $aj);
    if (!$mesas) return false;
    $ocupadas = array_filter(reservas_solapadas($fecha, $hora, $aj, $excluir), fn($r) => $r['zona'] === $zona);
    if ($zona === 'barra') {
        // La barra se cuenta por taburetes
        return array_sum(array_column($ocupadas, 'personas')) + $personas <= array_sum($mesas);
    }
    $grupos = array_map('intval', array_column($ocupadas, 'personas'));
    rsort($grupos);
    foreach ($grupos as $g) asignar_mesa($mesas, $g);   // si una ya no cabía (apuntada a mano), se ignora
    return asignar_mesa($mesas, $personas);
}

/** Zona donde se sienta la reserva: la pedida si cabe; si da igual, la primera con sitio. null = completo. '' = sin control de mesas. */
function zona_para(string $fecha, string $hora, int $personas, string $pref, ?array $aj = null, int $excluir = 0): ?string {
    $aj = $aj ?? ajustes_reservas();
    if (!hay_mesas($aj)) return '';
    $zonas = zonas_local($aj);
    if ($pref !== '' && in_array($pref, $zonas, true)) $zonas = [$pref];
    foreach ($zonas as $z) if (cabe_en_zona($z, $fecha, $hora, $personas, $aj, $excluir)) return $z;
    return null;
}

/** Resumen de la capacidad para el panel: "8 mesas bajas (28 plazas) · barra (10 taburetes)" */
function resumen_mesas(?array $aj = null): string {
    $t = [];
    foreach (zonas_local($aj) as $z) {
        $m = mesas_de_zona($z, $aj ?? ajustes_reservas());
        $t[] = $z === 'barra' ? 'Barra central: ' . array_sum($m) . ' taburetes' : ZONAS[$z] . ': ' . count($m) . ' mesas, ' . array_sum($m) . ' plazas';
    }
    return implode(' · ', $t);
}

// ---------------- Turnos y «Completo» a mano ----------------

const TURNOS = ['comida' => 'Comida', 'cena' => 'Cena'];
/** Antes de las 17:00 es comida; después, cena (igual que en Hoy y en los informes) */
function turno_de(string $hora): string { return minutos($hora) < 17 * 60 ? 'comida' : 'cena'; }

/** Turnos cerrados a mano en el panel aunque quede sitio: ['2026-12-24' => ['cena'], …] (solo de hoy en adelante) */
function turnos_cerrados(): array {
    $hoy = date('Y-m-d');
    return array_filter((array) ajuste('turnos_cerrados', []), fn($t, $f) => is_string($f) && $f >= $hoy && is_array($t), ARRAY_FILTER_USE_BOTH);
}
function turno_cerrado(string $fecha, string $turno): bool { return in_array($turno, turnos_cerrados()[$fecha] ?? [], true); }
function cerrar_turno(string $fecha, string $turno, bool $cerrar): void {
    $c = turnos_cerrados();
    $t = array_values(array_diff($c[$fecha] ?? [], [$turno]));
    if ($cerrar) $t[] = $turno;
    if ($t) $c[$fecha] = $t; else unset($c[$fecha]);
    ksort($c);
    guardar_ajuste('turnos_cerrados', $c);
}

/** Horas que se pueden pedir para una fecha y nº de personas. Devuelve [['hora'=>'13:30','libre'=>true], …] */
function horas_disponibles(string $fecha, int $personas = 1, ?array $aj = null, string $zona = '', int $excluir = 0): array {
    $aj = $aj ?? ajustes_reservas();
    if (!$aj['activas'] || !fecha_valida($fecha)) return [];
    $hoy = new DateTimeImmutable('today');
    $d = new DateTimeImmutable($fecha);
    if ($d < $hoy || $d > $hoy->modify('+' . (int) $aj['dias_max'] . ' days')) return [];
    if (isset(fechas_cerradas((string) $aj['cerrado'])[$fecha])) return [];
    $limite = new DateTimeImmutable('+' . (int) $aj['antelacion_horas'] . ' hours');
    $res = [];
    $cerrados = turnos_cerrados()[$fecha] ?? [];
    foreach (lista_horas((string) ($aj['horas'][(string) $d->format('N')] ?? '')) as $h) {
        if (new DateTimeImmutable("$fecha $h") < $limite) continue;
        if (in_array(turno_de($h), $cerrados, true)) { $res[] = ['hora' => $h, 'libre' => false, 'cerrado' => true]; continue; }
        $libre = true;
        if (hay_mesas($aj)) $libre = zona_para($fecha, $h, $personas, $zona, $aj, $excluir) !== null;
        elseif ((int) $aj['aforo_hora'] > 0) $libre = ocupacion($fecha, $h) + $personas <= (int) $aj['aforo_hora'];
        $res[] = ['hora' => $h, 'libre' => $libre];
    }
    return $res;
}

/** Valida los datos de una solicitud. Devuelve [datos_limpios, errores] */
function validar_reserva(array $p, bool $desde_panel = false, int $excluir = 0): array {
    $aj = ajustes_reservas();
    $d = [
        'fecha' => linea($p['fecha'] ?? '', 10),
        'hora' => linea($p['hora'] ?? '', 5),
        'personas' => (int) ($p['personas'] ?? 0),
        'nombre' => linea($p['nombre'] ?? '', 80),
        'telefono' => linea($p['telefono'] ?? '', 25),
        'email' => mb_strtolower(linea($p['email'] ?? '', 254)),
        'comentarios' => texto($p['comentarios'] ?? '', 500),
        'zona' => isset(ZONAS[(string) ($p['zona'] ?? '')]) ? (string) $p['zona'] : '',
    ];
    $err = [];
    if (!fecha_valida($d['fecha'])) $err['fecha'] = 'Elige una fecha.';
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $d['hora'])) $err['hora'] = 'Elige una hora.';
    $maxp = $desde_panel ? 200 : (int) $aj['max_personas'];
    if ($d['personas'] < 1) $err['personas'] = 'Indica cuántas personas sois.';
    elseif ($d['personas'] > $maxp) $err['personas'] = "Para más de $maxp personas, llámanos por teléfono y lo organizamos.";
    if (mb_strlen($d['nombre']) < 2) $err['nombre'] = 'Escribe tu nombre.';
    $digitos = preg_replace('/\D/', '', $d['telefono']);
    if (strlen($digitos) < 9 || strlen($digitos) > 15 || !preg_match('/^[+\d][\d\s().-]*$/', $d['telefono'])) $err['telefono'] = 'Escribe un teléfono válido: lo necesitamos para confirmar tu reserva.';
    if ($desde_panel) {
        if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $err['email'] = 'El correo no es válido.';
    } elseif (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $err['email'] = 'Escribe un correo válido: te enviaremos ahí la confirmación.';
    }
    if (!$desde_panel && !isset($err['fecha']) && !isset($err['hora'])) {
        $ok = false;
        foreach (horas_disponibles($d['fecha'], max(1, $d['personas']), $aj, $d['zona'], $excluir) as $h) {
            if ($h['hora'] === $d['hora']) { $ok = $h['libre']; if (!$ok) $err['hora'] = $d['zona'] !== '' ? 'No queda sitio en ' . mb_strtolower(ZONAS[$d['zona']]) . ' a esa hora. Elige otra hora u otra zona, por favor.' : 'Esa hora ya está completa. Elige otra, por favor.'; break; }
        }
        if (!$ok && !isset($err['hora'])) $err['hora'] = 'No hay reservas online para ese día u hora. Elige otra o llámanos.';
    }
    // Zona definitiva: la que tenga sitio (desde el panel, si está lleno se respeta lo elegido)
    if (!isset($err['fecha']) && !isset($err['hora']) && $d['personas'] > 0 && hay_mesas($aj)) {
        $z = zona_para($d['fecha'], $d['hora'], $d['personas'], $d['zona'], $aj, $excluir);
        if ($z !== null) $d['zona'] = $z;
    }
    return [$d, $err];
}

/** Guarda la reserva. Devuelve la fila creada. */
function crear_reserva(array $d, string $origen = 'web', string $estado = 'pendiente', string $usuario = ''): array {
    $bd = bd();
    $ahora = date('Y-m-d H:i:s');
    $ficha = ficha_aleatoria();
    $bd->prepare('INSERT INTO reservas (fecha, hora, personas, nombre, telefono, email, comentarios, estado, origen, ficha, huella_ip, creada, actualizada, gestionada_por, zona)
                  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
       ->execute([$d['fecha'], $d['hora'], $d['personas'], $d['nombre'], $d['telefono'], $d['email'], $d['comentarios'], $estado, $origen,
                  $ficha, $origen === 'web' ? huella_ip() : '', $ahora, $ahora, $usuario, $d['zona'] ?? '']);
    return reserva((int) $bd->lastInsertId());
}

function reserva(int $id): ?array {
    $q = bd()->prepare('SELECT * FROM reservas WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}
function reserva_por_ficha(string $ficha): ?array {
    if (!preg_match('/^[A-Za-z0-9_-]{20,64}$/', $ficha)) return null;
    $q = bd()->prepare('SELECT * FROM reservas WHERE ficha = ?');
    $q->execute([$ficha]);
    return $q->fetch() ?: null;
}

function cambiar_estado(int $id, string $estado, string $motivo, string $usuario): ?array {
    if (!isset(ESTADOS[$estado])) return null;
    bd()->prepare('UPDATE reservas SET estado = ?, motivo = ?, actualizada = ?, gestionada_por = ? WHERE id = ?')
        ->execute([$estado, texto($motivo, 500), date('Y-m-d H:i:s'), $usuario, $id]);
    return reserva($id);
}

/** ¿Puede el cliente cambiar o anular todavía por la web? */
function cliente_puede_cambiar(array $r, ?array $aj = null): bool {
    $aj = $aj ?? ajustes_reservas();
    if (!in_array($r['estado'], ['pendiente', 'confirmada'], true)) return false;
    $limite = new DateTimeImmutable('+' . max(0, (int) $aj['cambios_horas']) . ' hours');
    return new DateTimeImmutable($r['fecha'] . ' ' . $r['hora']) > $limite;
}

/** El cliente cambia día, hora, personas o zona. Vuelve a quedar pendiente y se avisa al restaurante. */
function modificar_por_cliente(array $r, array $d): array {
    bd()->prepare("UPDATE reservas SET fecha = ?, hora = ?, personas = ?, zona = ?, comentarios = ?, estado = 'pendiente', recordatorio = '', asistencia = '', actualizada = ?, gestionada_por = 'cliente' WHERE id = ?")
        ->execute([$d['fecha'], $d['hora'], $d['personas'], $d['zona'], $d['comentarios'], date('Y-m-d H:i:s'), $r['id']]);
    return reserva((int) $r['id']);
}

/** Recordatorios del día siguiente (los lanza el cron de Hostinger cada hora y, de reserva, cualquier visita al panel).
    Cada pasada mira todas las confirmadas de mañana aún sin aviso: así también llegan las que se confirman por la tarde. */
function enviar_recordatorios(bool $forzar = false): int {
    $aj = ajustes_reservas();
    if (!$aj['recordatorio']) return 0;
    $hora = (int) date('G');
    if (!$forzar && ($hora < (int) $aj['hora_recordatorio'] || $hora >= 22)) return 0;   // no escribir de madrugada
    $q = bd()->prepare("SELECT * FROM reservas WHERE fecha = ? AND estado = 'confirmada' AND email <> '' AND recordatorio = ''");
    $q->execute([date('Y-m-d', strtotime('+1 day'))]);
    $marcar = bd()->prepare("UPDATE reservas SET recordatorio = ? WHERE id = ? AND recordatorio = ''");
    $n = 0;
    foreach ($q->fetchAll() as $r) {
        // Se marca antes de enviar: si el cron y el panel coinciden, solo uno de los dos lo envía
        $marcar->execute([date('Y-m-d H:i:s'), $r['id']]);
        if ($marcar->rowCount() !== 1) continue;
        if (correo_cliente($r, 'recordatorio')) $n++;
        else bd()->prepare('UPDATE reservas SET recordatorio = \'\' WHERE id = ?')->execute([$r['id']]);   // falló: se reintenta en la próxima pasada
    }
    return $n;
}

/** Tabla de reservas antiguas sin datos personales (solo cifras para los informes) */
function asegurar_historico(): void {
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    bd()->exec("CREATE TABLE IF NOT EXISTS reservas_historico (id INTEGER PRIMARY KEY, fecha TEXT NOT NULL, hora TEXT NOT NULL, personas INTEGER NOT NULL,
        estado TEXT NOT NULL, origen TEXT NOT NULL, zona TEXT NOT NULL DEFAULT '', llego INTEGER NOT NULL DEFAULT 0, creada TEXT NOT NULL);
        CREATE INDEX IF NOT EXISTS reservas_historico_fecha ON reservas_historico (fecha)");
}

/** Borra reservas antiguas (RGPD: no guardar datos más tiempo del necesario) */
function purgar_antiguas(): void {
    $meses = max(1, (int) cfg('meses_conservacion', 6));
    $limite = (new DateTimeImmutable('today'))->modify("-$meses months")->format('Y-m-d');
    // Antes de borrar se guarda una copia sin nombre, teléfono, correo ni comentarios para que los informes de meses y años sigan saliendo
    asegurar_historico();
    bd()->beginTransaction();
    bd()->prepare("INSERT OR IGNORE INTO reservas_historico SELECT id, fecha, hora, personas, estado, origen, zona, llegada <> '', creada FROM reservas WHERE fecha < ?")->execute([$limite]);
    bd()->prepare('DELETE FROM reservas WHERE fecha < ?')->execute([$limite]);
    bd()->commit();
    bd()->prepare('DELETE FROM registro WHERE momento < ?')->execute([(new DateTimeImmutable('-12 months'))->format('Y-m-d H:i:s')]);
}

// ---------------- Correos ----------------

function datos_local(): array {
    $f = PUBLICA . '/data/local.json';
    $l = is_file($f) ? json_decode((string) file_get_contents($f), true) : [];
    return is_array($l) ? $l : [];
}

function resumen_reserva(array $r): string {
    return "  Día:      " . fecha_larga($r['fecha']) . "\n"
         . "  Hora:     {$r['hora']}\n"
         . "  Personas: {$r['personas']}\n"
         . (!empty($r['zona']) && isset(ZONAS[$r['zona']]) ? "  Zona:     " . ZONAS[$r['zona']] . "\n" : '')
         . "  Nombre:   {$r['nombre']}\n"
         . "  Teléfono: {$r['telefono']}\n"
         . ($r['comentarios'] !== '' ? "  Comentarios: {$r['comentarios']}\n" : '');
}

function pie_correo(): string {
    $l = datos_local();
    return "\n--\n" . ($l['nombre'] ?? 'Pepe Payá') . ' · ' . ($l['subtitulo'] ?? 'Vinoteca Restaurante') . "\n"
         . trim(($l['direccion'] ?? '') . ', ' . ($l['cp_ciudad'] ?? ''), ', ') . "\n"
         . (!empty($l['telefono']) ? 'Tel. ' . $l['telefono'] . "\n" : '')
         . rtrim((string) cfg('url'), '/') . "\n";
}

function enlace_mi_reserva(array $r): string { return rtrim((string) cfg('url'), '/') . '/reservas/mi-reserva.php?r=' . rawurlencode($r['ficha']); }

function correo_cliente(array $r, string $tipo): bool {
    if ($r['email'] === '') return false;
    $tel = datos_local()['telefono'] ?? '';
    $hola = "Hola, {$r['nombre']}:\n\n";
    switch ($tipo) {
        case 'recibida':
            $asunto = 'Hemos recibido tu solicitud de reserva';
            $txt = $hola . "Gracias por reservar en Pepe Payá. Hemos recibido tu solicitud:\n\n" . resumen_reserva($r)
                 . "\nOjo: todavía no está confirmada. Te escribiremos en cuanto la revisemos" . ($tel ? " (si es para hoy, puedes llamarnos al $tel)" : '') . ".\n\n"
                 . "Si necesitas cambiarla o anularla: " . enlace_mi_reserva($r) . "\n";
            break;
        case 'confirmada':
            $asunto = 'Reserva confirmada · ' . fecha_larga($r['fecha']) . ' a las ' . $r['hora'];
            $txt = $hola . "¡Tu reserva está confirmada! Te esperamos:\n\n" . resumen_reserva($r)
                 . ($r['motivo'] !== '' ? "\nNota del restaurante: {$r['motivo']}\n" : '')
                 . "\nSi necesitas cambiar algo o no puedes venir, hazlo aquí, por favor, para que otra persona pueda ocupar la mesa:\n" . enlace_mi_reserva($r) . "\n";
            break;
        case 'rechazada':
            $asunto = 'No podemos confirmar tu reserva';
            $txt = $hola . "Lo sentimos mucho, pero no podemos atender tu solicitud de reserva para el " . fecha_larga($r['fecha']) . " a las {$r['hora']}.\n"
                 . ($r['motivo'] !== '' ? "\nMotivo: {$r['motivo']}\n" : '')
                 . "\nSi quieres, llámanos" . ($tel ? " al $tel" : '') . " y buscamos otra hora.\n";
            break;
        case 'cancelada':
            $asunto = 'Reserva anulada';
            $txt = $hola . "Tu reserva para el " . fecha_larga($r['fecha']) . " a las {$r['hora']} ha quedado anulada.\n"
                 . ($r['motivo'] !== '' ? "\nMotivo: {$r['motivo']}\n" : '')
                 . "\nEsperamos verte pronto.\n";
            break;
        case 'recordatorio':
            $asunto = 'Te esperamos mañana a las ' . $r['hora'] . ' · Pepe Payá';
            $txt = $hola . "Te recordamos tu reserva para mañana:\n\n" . resumen_reserva($r)
                 . "\n¿Vienes? Confírmalo con un clic, o cámbiala o anúlala si te ha surgido algo:\n" . enlace_mi_reserva($r) . "\n"
                 . ($tel ? "\nTambién puedes llamarnos al $tel.\n" : '');
            break;
        case 'modificada':
            $asunto = 'Hemos recibido el cambio de tu reserva';
            $txt = $hola . "Hemos recibido el cambio de tu reserva. Estos son los datos nuevos:\n\n" . resumen_reserva($r)
                 . "\nLa revisamos y te confirmamos enseguida" . ($tel ? " (si es para hoy, llámanos al $tel)" : '') . ".\n\n"
                 . "Para cambiarla otra vez o anularla: " . enlace_mi_reserva($r) . "\n";
            break;
        default:
            return false;
    }
    $txt .= "\nEste correo se ha enviado porque se hizo una reserva con esta dirección en nuestra web. Tus datos solo se usan para gestionar la reserva "
          . "y se borran automáticamente " . (int) cfg('meses_conservacion', 6) . " meses después de la fecha de la reserva. Más información: " . rtrim((string) cfg('url'), '/') . "/privacidad/\n";
    return enviar_correo($r['email'], $asunto, $txt . pie_correo());
}

function correo_aviso_interno(array $r, string $tipo): bool {
    $panel = rtrim((string) cfg('url'), '/') . '/gestion/?p=reserva&id=' . $r['id'];
    if ($tipo === 'nueva') {
        $asunto = "Nueva reserva: {$r['personas']} pers. · " . date('d/m', strtotime($r['fecha'])) . " {$r['hora']} · {$r['nombre']}";
        $txt = "Ha entrado una solicitud de reserva por la web. Está PENDIENTE de confirmar.\n\n" . resumen_reserva($r)
             . ($r['email'] ? "  Correo:   {$r['email']}\n" : '') . "\nConfírmala o recházala en el panel:\n$panel\n";
    } elseif ($tipo === 'modificada') {
        $asunto = "Reserva CAMBIADA por el cliente: {$r['personas']} pers. · " . date('d/m', strtotime($r['fecha'])) . " {$r['hora']} · {$r['nombre']}";
        $txt = "El cliente ha cambiado su reserva desde el enlace del correo. Vuelve a estar PENDIENTE de confirmar.\n\nDatos nuevos:\n" . resumen_reserva($r)
             . "\nConfírmala o recházala en el panel:\n$panel\n";
    } else {
        $asunto = "Reserva anulada por el cliente: " . date('d/m', strtotime($r['fecha'])) . " {$r['hora']} · {$r['nombre']}";
        $txt = "El cliente ha anulado su reserva desde el enlace del correo.\n\n" . resumen_reserva($r) . "\nVer en el panel:\n$panel\n";
    }
    return enviar_correo((string) cfg('email_reservas'), $asunto, $txt, $r['email']);
}
